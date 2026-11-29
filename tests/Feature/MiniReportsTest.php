<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Photo;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_schema_keeps_web_reporting_and_admin_available_but_mini_returns_clear_503(): void
    {
        $migration = require database_path('migrations/2026_11_20_000001_add_mini_report_tracking.php');
        $migration->down();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $photo = Photo::create(['title' => '公开图片', 'status' => 'published']);
        $comment = Comment::create(['user_id' => $admin->id, 'photo_id' => $photo->id, 'content' => '公开内容', 'status' => 'published']);
        $this->actingAs($admin)->postJson('/comments/'.$comment->id.'/reports', ['reason' => 'other'])->assertCreated();
        $this->get(\App\Filament\Resources\Reports\ReportResource::getUrl())->assertOk();
        $this->loginMini($admin);
        $this->postJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/comments/'.$comment->id.'/reports', ['reason' => 'other'])
            ->assertStatus(503);
        $this->getJson('/api/mini/v1/auth/reports')->assertOk()->assertJsonPath('data.total', 1);
        $legacyId = Report::first()->id;
        $migration->up();
        $this->assertDatabaseHas('reports', ['id' => $legacyId, 'submission_channel' => null, 'mini_request_id' => null]);
    }

    public function test_tracking_history_blocks_lossy_rollback_and_preserves_rows(): void
    {
        $user = User::factory()->create();
        $entry = Report::create(['user_id' => $user->id, 'target_type' => 'comment', 'target_id' => 999, 'reason' => 'other',
            'submission_channel' => 'mini', 'mini_request_id' => (string) \Illuminate\Support\Str::uuid()]);
        $migration = require database_path('migrations/2026_11_20_000001_add_mini_report_tracking.php');
        try { $migration->down(); $this->fail('有追踪历史时不能回退'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('禁止回退', $error->getMessage()); }
        $this->assertDatabaseHas('reports', ['id' => $entry->id, 'submission_channel' => 'mini']);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumns('reports', ['submission_channel', 'mini_request_id']));
    }

    public function test_admin_channel_filter_separates_mini_web_and_unmarked_history(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']); $this->actingAs($user);
        $base = ['user_id' => $user->id, 'target_type' => 'comment', 'target_id' => 999, 'reason' => 'other'];
        $mini = Report::create([...$base, 'submission_channel' => 'mini']);
        $web = Report::create([...$base, 'submission_channel' => 'web']);
        $unknown = Report::create($base);
        \Livewire\Livewire::test(\App\Filament\Resources\Reports\Pages\ManageReports::class)
            ->filterTable('submission_channel', 'mini')->assertCanSeeTableRecords([$mini])->assertCanNotSeeTableRecords([$web, $unknown])
            ->filterTable('submission_channel', 'web')->assertCanSeeTableRecords([$web])->assertCanNotSeeTableRecords([$mini, $unknown])
            ->filterTable('submission_channel', 'unknown')->assertCanSeeTableRecords([$unknown])->assertCanNotSeeTableRecords([$mini, $web]);
    }

    public function test_tracking_survives_resolution_and_rejects_changed_payload_and_spoofed_channel(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        $photo = Photo::create(['title' => '公开图片', 'status' => 'published']);
        $comment = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '公开内容', 'status' => 'published']);
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/comments/'.$comment->id.'/reports';
        $body = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'reason' => 'spam', 'details' => '说明', 'submission_channel' => 'web'];
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('reports', ['id' => $id, 'submission_channel' => 'mini']);
        Report::find($id)->resolve();
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.status', 'resolved');
        $this->postJson($url, [...$body, 'details' => '换说明'])->assertConflict();
        $this->assertDatabaseCount('reports', 1);
    }

    private function loginMini(User $user): void
    {
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = \Illuminate\Support\Facades\DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'comment-test-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = \Illuminate\Support\Facades\DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1', 'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            \Illuminate\Support\Facades\DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(\App\Services\MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token']);
    }


    public function test_only_visible_comment_on_current_photo_can_be_reported_and_pending_duplicates_reuse_record(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $photo = Photo::create(['title' => '公开图片', 'status' => 'published']);
        $user = User::factory()->create(); $comment = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '公开评论', 'status' => 'published']);
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/comments/'.$comment->id.'/reports';
        $body = ['reason' => 'spam', 'details' => '广告举报说明'];
        $this->postJson($url, $body)->assertUnauthorized(); $this->loginMini($user);
        $id = $this->postJson($url, $body)->assertCreated()->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.duplicate', true);
        $this->assertDatabaseCount('reports', 1);
        $other = Photo::create(['title' => '另一图片', 'status' => 'published']);
        $this->postJson('/api/mini/v1/auth/photos/'.$other->uuid.'/comments/'.$comment->id.'/reports', $body)->assertNotFound();
        $this->postJson($url, ['reason' => 'invalid'])->assertUnprocessable();
        $comment->update(['status' => 'hidden']); $this->postJson($url, $body)->assertNotFound();
    }

    public function test_own_records_follow_admin_result_without_revealing_other_users_or_internal_notes(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create();
        $base = ['target_type' => 'comment', 'target_id' => 999, 'reason' => 'other'];
        $report = Report::create([...$base, 'user_id' => $user->id, 'details' => '本人举报说明']);
        Report::create([...$base, 'user_id' => $other->id, 'details' => '其他用户私密说明']);
        $this->loginMini($user);$report->resolve(null, '内部审核细节');
        $response = $this->getJson('/api/mini/v1/auth/reports?user_id='.$other->id)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.status', 'resolved');
        foreach (['其他用户私密说明', '内部审核细节', 'internal_note', 'risk_level', 'target_id'] as $secret) $this->assertStringNotContainsString($secret, $response->getContent());
        $this->getJson('/api/mini/v1/auth/reports?status=pending')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/mini/v1/auth/reports?status=invalid')->assertUnprocessable();
    }

    public function test_private_records_paginate_without_missing_rows_and_filter_from_first_page(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create();
        $photo = Photo::create(['title' => '分页图片', 'status' => 'published']);
        $ids = [];
        for ($i = 0; $i < 23; $i++) {
            $ids[] = Report::create(['user_id' => $user->id, 'target_type' => 'comment', 'target_id' => 999, 'reason' => 'other', 'details' => '分页验证', 'status' => 'pending'])->id;
        }
        Report::create(['user_id' => $other->id, 'target_type' => 'comment', 'target_id' => 999, 'reason' => 'other', 'details' => '分页验证', 'status' => 'pending']);
        $this->loginMini($user);
        $seen = [];
        foreach ([1 => 10, 2 => 10, 3 => 3] as $page => $size) {
            $response = $this->getJson('/api/mini/v1/auth/reports?page='.$page)->assertOk()
                ->assertJsonCount($size, 'data.items')->assertJsonPath('data.total', 23)
                ->assertJsonPath('data.page', $page)->assertJsonPath('data.has_more', $page < 3);
            $seen = array_merge($seen, array_column($response->json('data.items'), 'id'));
        }
        rsort($ids);
        $this->assertSame($ids, $seen);
        $this->getJson('/api/mini/v1/auth/reports?status=resolved')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/mini/v1/auth/reports?page=4')->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.has_more', false);
        $this->getJson('/api/mini/v1/auth/reports?page=0')->assertUnprocessable();
    }

    public function test_admin_action_updates_mini_record_without_leaking_internal_notes(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $photo = Photo::create(['title' => '后台闭环图片', 'status' => 'published']);
        $comment = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '公开测试评论', 'status' => 'published']);
        $this->loginMini($user);
        $id = $this->postJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/comments/'.$comment->id.'/reports',
            ['reason' => 'other', 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertCreated()->json('data.id');
        $this->actingAs($admin);
        \Livewire\Livewire::test(\App\Filament\Resources\Reports\Pages\ManageReports::class)
            ->callAction(\Filament\Actions\Testing\TestAction::make('resolve_and_hide')->table(Report::findOrFail($id)), ['internal_note' => '仅管理员可见说明'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('reports', ['id' => $id, 'status' => 'resolved', 'handled_by' => $admin->id]);
        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'status' => 'hidden']);
        $this->app['auth']->forgetGuards();
        $response = $this->getJson('/api/mini/v1/auth/reports?status=resolved')->assertOk()->assertJsonPath('data.items.0.id', $id);
        $this->assertStringNotContainsString('仅管理员可见说明', $response->getContent());
    }
}
