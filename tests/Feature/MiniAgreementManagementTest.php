<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniAgreements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MiniAgreementManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_drafts_publish_as_pair_and_are_audited_without_body_or_web_changes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MiniAgreements::class);
        $ids = $this->drafts($admin);
        $this->rejects(fn () => $service->current(), 503);
        $service->publishPair($admin, $this->pair($ids), true);
        $this->assertCount(2, $service->current());
        $this->assertDatabaseCount('mini_agreement_versions', 2);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'mini.agreements.published']);
        $audit = DB::table('admin_audit_logs')->where('action', 'mini.agreements.published')->first();
        $this->assertStringNotContainsString('仅隔离测试正文', $audit->after_state);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
        $this->assertDatabaseCount('mini_config_states', 0);
    }

    public function test_published_versions_cannot_change_and_historical_consent_survives_new_version(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MiniAgreements::class);
        $old = $this->drafts($admin);
        $service->publishPair($admin, $this->pair($old), true);
        DB::table('mini_agreement_consents')->insert(['user_id' => $admin->id, 'agreement_version_id' => $old[0], 'accepted_at' => now(), 'source' => 'mini']);
        $before = DB::table('mini_agreement_versions')->where('id', $old[0])->first();
        $this->rejects(fn () => $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v1', 'content' => '覆盖历史'], $old[0], $before->content_sha256), 409);
        $new = $this->drafts($admin, 'v2');
        $service->publishPair($admin, $this->pair($new), true);
        $this->assertEqualsCanonicalizing($new, array_column($service->current(), 'id'));
        $this->assertDatabaseHas('mini_agreement_versions', ['id' => $old[0], 'content' => $before->content]);
        $this->assertDatabaseHas('mini_agreement_consents', ['agreement_version_id' => $old[0]]);
        $this->rejects(fn () => $service->publishPair($admin, $this->pair($old), true), 409);
    }

    public function test_stale_draft_save_and_stale_review_cannot_overwrite_or_publish(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MiniAgreements::class);
        $ids = $this->drafts($admin);
        $review = $this->pair($ids);
        $oldHash = $review[0]['sha256'];
        $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v1', 'content' => '修改后的隔离测试正文'], $ids[0], $oldHash);
        $this->rejects(fn () => $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v1', 'content' => '旧编辑覆盖'], $ids[0], $oldHash), 409);
        $this->rejects(fn () => $service->publishPair($admin, $review, true), 409);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
    }

    public function test_editor_and_revoked_admin_cannot_write(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);
        $admin = User::factory()->create(['role' => 'admin']);
        $input = ['type' => 'terms', 'version' => 'v1', 'content' => '仅隔离测试正文'];
        $this->rejects(fn () => app(MiniAgreements::class)->saveDraft($editor, $input), 403);
        DB::table('users')->where('id', $admin->id)->update(['role' => 'user']);
        $this->rejects(fn () => app(MiniAgreements::class)->saveDraft($admin, $input), 403);
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }

    public function test_corrupt_body_or_wrong_pair_is_rejected_atomically(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = $this->drafts($admin);
        $service = app(MiniAgreements::class);
        DB::table('mini_agreement_versions')->where('id', $ids[1])->update(['content' => '数据库内正文被改变']);
        $this->rejects(fn () => $service->publishPair($admin, $this->pair($ids), true), 503);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
        $other = $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v2', 'content' => '另一个协议']);
        $this->rejects(fn () => $service->publishPair($admin, $this->pair([$ids[0], $other]), true), 409);
    }

    public function test_duplicate_version_or_invalid_content_cannot_create_partial_draft(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->drafts($admin);
        $service = app(MiniAgreements::class);
        foreach ([['type' => 'terms', 'version' => 'v1', 'content' => '重复版本'], ['type' => 'web', 'version' => 'v2', 'content' => '错类型'],
            ['type' => 'terms', 'version' => 'v2', 'content' => "\0"]] as $input) {
            try {
                $service->saveDraft($admin, $input);
                $this->fail('应拒绝无效草稿');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertDatabaseCount('mini_agreement_versions', 2);
    }

    public function test_manual_review_effective_date_and_metadata_revision_are_enforced(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MiniAgreements::class);
        $ids = $this->drafts($admin);
        $this->rejects(fn () => $service->publishPair($admin, $this->pair($ids)), 422);
        $oldReview = $this->pair($ids);
        $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v1', 'content' => '仅隔离测试正文 terms v1',
            'effective_on' => now('Asia/Shanghai')->addDay()->toDateString()], $ids[0], $oldReview[0]['sha256'], 0);
        $this->rejects(fn () => $service->publishPair($admin, $oldReview, true), 409);
        $this->rejects(fn () => $service->publishPair($admin, $this->pair($ids), true), 409);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
    }

    public function test_single_document_update_keeps_other_published_version_and_requires_current_consent(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reader = User::factory()->create();
        $service = app(MiniAgreements::class);
        $old = $this->drafts($admin);
        $service->publishPair($admin, $this->pair($old), true);
        $service->recordConsent($reader, ['accepted' => true, 'agreement_ids' => $old]);
        $this->assertTrue($service->hasCurrentConsent($reader));
        $next = $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v2', 'content' => '仅隔离测试新条款',
            'effective_on' => now('Asia/Shanghai')->toDateString()]);
        $service->publishVersion($admin, 'terms', $this->pair([$next])[0], true);
        $current = array_column($service->current(), 'id');
        $this->assertEqualsCanonicalizing([$next, $old[1]], $current);
        $this->assertFalse($service->hasCurrentConsent($reader));
        $service->recordConsent($reader, ['accepted' => true, 'agreement_ids' => $current]);
        $this->assertTrue($service->hasCurrentConsent($reader));
        $this->assertDatabaseHas('mini_agreement_consents', ['user_id' => $reader->id, 'agreement_version_id' => $old[0]]);
        $this->assertDatabaseCount('mini_agreement_versions', 3);
    }

    public function test_single_publish_rejects_wrong_type_stale_review_and_unreviewed_body(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MiniAgreements::class);
        $ids = $this->drafts($admin);
        $review = $this->pair($ids)[0];
        $this->rejects(fn () => $service->publishVersion($admin, 'privacy', $review, true), 409);
        $this->rejects(fn () => $service->publishVersion($admin, 'terms', $review), 422);
        $service->saveDraft($admin, ['type' => 'terms', 'version' => 'v1', 'content' => '新改动的隔离正文',
            'effective_on' => now('Asia/Shanghai')->toDateString()], $review['id'], $review['sha256'], $review['revision']);
        $this->rejects(fn () => $service->publishVersion($admin, 'terms', $review, true), 409);
        $latest = $this->pair([$ids[0]])[0];
        DB::table('mini_agreement_versions')->where('id', $ids[0])->update(['content' => '损坏的正文']);
        $this->rejects(fn () => $service->publishVersion($admin, 'terms', $latest, true), 503);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
    }

    public function test_single_publish_rechecks_administrator_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = $this->drafts($admin);
        DB::table('users')->where('id', $admin->id)->update(['role' => 'user']);
        $this->rejects(fn () => app(MiniAgreements::class)->publishVersion($admin, 'terms', $this->pair([$ids[0]])[0], true), 403);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
    }

    private function drafts(User $actor, string $version = 'v1'): array
    {
        return array_map(fn ($type) => app(MiniAgreements::class)->saveDraft($actor, ['type' => $type, 'version' => $version,
            'content' => '仅隔离测试正文 '.$type.' '.$version, 'effective_on' => now('Asia/Shanghai')->toDateString()]), ['terms', 'privacy']);
    }

    private function pair(array $ids): array
    {
        return DB::table('mini_agreement_versions')->whereIn('id', $ids)->orderBy('id')->get()->map(fn ($row) => ['id' => $row->id, 'sha256' => $row->content_sha256, 'revision' => $row->draft_revision])->all();
    }

    private function rejects(callable $work, int $status): void
    {
        try {
            $work();
            $this->fail('应拒绝本次操作');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }
}
