<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniContributionsTest extends TestCase
{
    use RefreshDatabase;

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


    public function test_correction_stays_pending_and_replay_is_idempotent(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $photo = Photo::create(['title' => '公开图片', 'status' => 'published']);
        $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/corrections';
        $data = ['request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '希望补充准确年份', 'correction_field' => 'event_date', 'suggested_value' => '2022-12-18'];
        $this->postJson($url, $data)->assertUnauthorized();
        $user = User::factory()->create(); $this->loginMini($user);
        $id = $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson($url, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($url, [...$data, 'content' => '不同内容'])->assertConflict();
        $this->assertDatabaseCount('comments', 1);
        $this->assertSame('mini', Comment::find($id)->meta['submission_channel']);
        $this->getJson('/api/mini/v1/photos/'.$photo->uuid.'/comments')->assertJsonCount(0, 'data.data');
        $this->getJson('/api/mini/v1/auth/contributions?type=correction')->assertOk()->assertJsonPath('data.items.0.id', $id);
        $this->postJson($url, [...$data, 'request_id' => (string) \Illuminate\Support\Str::uuid(), 'correction_field' => 'invalid'])->assertUnprocessable();
        $photo->update(['status' => 'draft']);
        $this->postJson($url, [...$data, 'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertNotFound();
    }

    public function test_records_are_owner_only_and_do_not_reveal_hidden_photo_or_moderation_notes(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create();
        $photo = Photo::create(['title' => '隐藏图片标题', 'status' => 'draft']);
        foreach ([$user, $other] as $owner) Comment::create(['user_id' => $owner->id, 'photo_id' => $photo->id, 'type' => 'correction',
            'content' => $owner->is($user) ? '本人纠错' : '其他人的私密纠错', 'moderation_note' => '内部审核备注']);
        $this->loginMini($user);
        $response = $this->getJson('/api/mini/v1/auth/contributions?user_id='.$other->id)->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.photo_id', null)->assertJsonPath('data.items.0.photo_title', '内容暂不可用');
        foreach (['隐藏图片标题', '其他人的私密纠错', '内部审核备注', 'sensitive_word_hits'] as $secret) $this->assertStringNotContainsString($secret, $response->getContent());
        Comment::where('user_id', $user->id)->update(['status' => 'published']);
        $this->getJson('/api/mini/v1/auth/contributions?status=published')->assertJsonPath('data.items.0.status_label', '已发布');
        $this->getJson('/api/mini/v1/auth/contributions?status=invalid')->assertUnprocessable();
    }

    public function test_private_records_paginate_without_missing_rows_and_filter_from_first_page(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create();
        $photo = Photo::create(['title' => '分页图片', 'status' => 'published']);
        $ids = [];
        for ($i = 0; $i < 23; $i++) {
            $ids[] = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'type' => 'correction', 'content' => '分页验证', 'status' => 'pending'])->id;
        }
        Comment::create(['user_id' => $other->id, 'photo_id' => $photo->id, 'type' => 'correction', 'content' => '分页验证', 'status' => 'pending']);
        $this->loginMini($user);
        $seen = [];
        foreach ([1 => 10, 2 => 10, 3 => 3] as $page => $size) {
            $response = $this->getJson('/api/mini/v1/auth/contributions?type=correction&page='.$page)->assertOk()
                ->assertJsonCount($size, 'data.items')->assertJsonPath('data.total', 23)
                ->assertJsonPath('data.page', $page)->assertJsonPath('data.has_more', $page < 3);
            $seen = array_merge($seen, array_column($response->json('data.items'), 'id'));
        }
        rsort($ids);
        $this->assertSame($ids, $seen);
        $this->getJson('/api/mini/v1/auth/contributions?type=correction&status=published')->assertOk()->assertJsonCount(0, 'data.items');
        $this->getJson('/api/mini/v1/auth/contributions?type=correction&page=4')->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.has_more', false);
        $this->getJson('/api/mini/v1/auth/contributions?type=correction&page=0')->assertUnprocessable();
    }
    public function test_admin_correction_actions_write_back_to_owner_without_exposing_notes_or_publishing_discussion(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $photo = Photo::create(['title' => '纠错后台闭环', 'status' => 'published']);
        $this->loginMini($owner);
        $id = $this->postJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/corrections', [
            'request_id' => (string) \Illuminate\Support\Str::uuid(), 'content' => '补充来源信息',
            'correction_field' => 'source', 'suggested_value' => '仅供核对的来源',
        ])->assertCreated()->json('data.id');

        foreach (['publish' => 'published', 'hide' => 'hidden', 'reject' => 'rejected', 'mark_deleted' => 'deleted', 'reset_pending' => 'pending'] as $action => $status) {
            $this->actingAs($admin);
            \Livewire\Livewire::test(\App\Filament\Resources\Comments\Pages\ManageComments::class)
                ->callAction(\Filament\Actions\Testing\TestAction::make($action)->table(Comment::findOrFail($id)), ['moderation_note' => '仅管理员可见的处理说明'])
                ->assertHasNoActionErrors();
            $this->assertDatabaseHas('comments', ['id' => $id, 'status' => $status, 'reviewed_by' => $admin->id]);
            $this->app['auth']->forgetGuards();
            $response = $this->getJson('/api/mini/v1/auth/contributions?type=correction&status='.$status)
                ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $id)
                ->assertJsonPath('data.items.0.status_label', Comment::STATUSES[$status]);
            $this->assertStringNotContainsString('仅管理员可见的处理说明', $response->getContent());
            $this->getJson('/api/mini/v1/photos/'.$photo->uuid.'/comments')->assertOk()->assertJsonCount(0, 'data.data');
        }
    }

}
