<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Comment;
use App\Models\Photo;
use App\Models\Report;
use App\Models\User;
use App\Notifications\UserCenterNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MiniNotificationsTest extends TestCase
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

    private function notice(User $user, array $data = [])
    {
        $notification = new UserCenterNotification('system', '本人通知', '正文');
        $notification->id = (string) Str::uuid();
        $user->notify($notification);
        $row = $user->notifications()->whereKey($notification->id)->firstOrFail();
        if ($data !== []) $row->update(['data' => array_merge($row->data, $data)]);
        return $row;
    }

    public function test_list_filters_pagination_and_white_list_do_not_mark_read(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->getJson('/api/mini/v1/auth/notifications')->assertUnauthorized();
        $user = User::factory()->create(); $other = User::factory()->create(); $this->loginMini($user);
        for ($i = 0; $i < 7; $i++) {
            $user->notify(new UserCenterNotification($i < 4 ? 'badge' : 'comment_review', '通知'.$i, '共享正文', '/me/badges'));
        }
        $other->notify(new UserCenterNotification('system', '其他用户的秘密', '不应泄漏'));
        $first = $this->getJson('/api/mini/v1/auth/notifications')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(3, 'data.items')->assertJsonPath('data.total', 7)->assertJsonPath('data.unread_count', 7)->assertJsonPath('data.has_more', true);
        $second = $this->getJson('/api/mini/v1/auth/notifications?page=2')->assertOk()->assertJsonCount(3, 'data.items');
        $this->assertSame([], array_intersect(array_column($first->json('data.items'), 'id'), array_column($second->json('data.items'), 'id')));
        $this->getJson('/api/mini/v1/auth/notifications?page=3')->assertJsonCount(1, 'data.items')->assertJsonPath('data.has_more', false);
        $system = $this->getJson('/api/mini/v1/auth/notifications?type=system')->assertJsonPath('data.total', 4)->assertJsonPath('data.items.0.category', 'system');
        foreach (['url', 'target_type', 'target_id', 'notifiable_id', 'internal_note'] as $key) $this->assertArrayNotHasKey($key, $system->json('data.items.0'));
        $this->assertStringNotContainsString('其他用户的秘密', $first->getContent());
        $this->assertSame(7, $user->unreadNotifications()->count());
        $this->getJson('/api/mini/v1/auth/notifications?status=read')->assertJsonPath('data.total', 0)->assertJsonPath('data.unread_count', 7);
        foreach (['page=0', 'type=unknown', 'status=other'] as $query) $this->getJson('/api/mini/v1/auth/notifications?'.$query)->assertUnprocessable();
    }

    public function test_read_is_shared_idempotent_and_all_ignores_filters_but_never_touches_other_users(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create(); $this->loginMini($user);
        $one = $this->notice($user); $foreign = $this->notice($other);
        for ($i = 0; $i < 5; $i++) $user->notify(new UserCenterNotification('comment_review', '其他页通知', '正文'));
        $base = '/api/mini/v1/auth/notifications';
        $this->putJson($base.'/'.$foreign->id.'/read')->assertNotFound();
        $this->getJson($base.'/'.$foreign->id.'/target')->assertNotFound();
        $this->putJson($base.'/'.$one->id.'/read')->assertOk()->assertJsonPath('data.unread_count', 5);
        $readAt = $one->fresh()->read_at;
        $this->travel(1)->minutes();
        $this->putJson($base.'/'.$one->id.'/read')->assertOk();
        $this->assertEquals($readAt, $one->fresh()->read_at);
        $this->actingAs($user)->get('/me/notifications?status=read')->assertOk();
        $webNotice = $user->unreadNotifications()->firstOrFail();
        $this->patchJson('/me/notifications/'.$webNotice->id.'/read')->assertOk();
        $this->getJson($base)->assertJsonPath('data.unread_count', 4);
        $this->putJson($base.'/read-all?type=system&status=read')->assertOk()->assertJsonPath('data.unread_count', 0);
        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
        $this->assertEquals($readAt, $one->fresh()->read_at);
    }

    public function test_target_resolution_is_read_only_and_rechecks_live_photo_and_comment_visibility(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        $photo = Photo::create(['uuid' => (string) Str::uuid(), 'title' => '公开图', 'status' => 'published']);
        $comment = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '公开评论', 'type' => 'discussion', 'status' => 'published']);
        $row = $this->notice($user, ['category' => 'comment_reply', 'target_type' => 'comment', 'target_id' => $comment->id]);
        $url = '/api/mini/v1/auth/notifications/'.$row->id.'/target';
        $this->getJson($url)->assertOk()->assertJsonPath('data.path', '/pages/photo/index?id='.$photo->uuid);
        $this->assertNull($row->fresh()->read_at);
        $comment->update(['status' => 'hidden']);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable')->assertJsonPath('data.path', null);
        $row->update(['data' => ['target_type' => 'photo', 'target_id' => $photo->id]]);
        $this->getJson($url)->assertJsonPath('data.status', 'available');
        $photo->update(['copyright_status' => 'restricted']);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        $photo->update(['copyright_status' => 'unknown', 'status' => 'draft']);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
    }

    public function test_private_business_targets_are_own_only_and_legacy_links_are_exact_whitelisted(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create(); $this->loginMini($user);
        $photo = Photo::create(['uuid' => (string) Str::uuid(), 'title' => '图', 'status' => 'published']);
        $comment = Comment::create(['user_id' => $user->id, 'photo_id' => $photo->id, 'content' => '待审纠错', 'type' => 'correction', 'status' => 'pending']);
        $row = $this->notice($user); $url = '/api/mini/v1/auth/notifications/'.$row->id.'/target';
        $row->update(['data' => ['category' => 'comment_review', 'target_type' => 'comment', 'target_id' => $comment->id]]);
        $this->getJson($url)->assertJsonPath('data.path', '/pages/contributions/index');
        $comment->update(['user_id' => $other->id]);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        $report = Report::create(['user_id' => $other->id, 'target_type' => 'comment', 'target_id' => $comment->id, 'reason' => 'other']);
        $row->update(['data' => ['target_type' => 'report', 'target_id' => $report->id]]);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        $report->update(['user_id' => $user->id]);
        $this->getJson($url)->assertJsonPath('data.path', '/pages/reports/index');
        $badge = Badge::create(['slug' => 'target', 'name' => '勋章']);
        $row->update(['data' => ['target_type' => 'badge', 'target_id' => $badge->id]]);
        $this->getJson($url)->assertJsonPath('data.path', '/pages/badges/index');
        $badge->update(['is_active' => false]);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        foreach (['/me/comments' => 'contributions', '/me/reports' => 'reports', '/me/badges' => 'badges', '/me' => 'security'] as $legacy => $page) {
            $row->update(['data' => ['url' => $legacy]]);
            $this->getJson($url)->assertJsonPath('data.path', '/pages/'.$page.'/index');
        }
        foreach (['https://example.com', '//example.com', '/me/badges?redirect=https://example.com', '/me/../admin', '/%2fexample.com', '/me/submissions', '/me/badges#x', "/me/\\evil", "/me/\n"] as $unsafe) {
            $row->update(['data' => ['url' => $unsafe]]);
            $this->getJson($url)->assertJsonPath('data.status', 'unmapped')->assertJsonPath('data.path', null);
        }
        $row->update(['data' => ['url' => '/photos/'.$photo->uuid]]);
        $this->getJson($url)->assertJsonPath('data.path', '/pages/photo/index?id='.$photo->uuid);
        $row->update(['data' => ['message' => '仅正文']]);
        $this->getJson($url)->assertJsonPath('data.status', 'none');
        $row->update(['data' => ['target_type' => 'user', 'target_id' => $other->id, 'url' => '/me']]);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        $row->update(['data' => ['target_type' => 'user', 'target_id' => $user->id]]);
        $this->getJson($url)->assertJsonPath('data.path', '/pages/security/index');
        // 已有业务目标不因同时提供旧URL而绕过目标归属检查。
        $row->update(['data' => ['target_type' => 'comment', 'target_id' => 999999, 'url' => '/me/badges']]);
        $this->getJson($url)->assertJsonPath('data.status', 'unavailable');
        $this->assertNull($row->fresh()->read_at);
    }

    public function test_changed_agreements_and_session_block_notification_reads_and_writes(): void
    {
        $user = User::factory()->create(); $this->loginMini($user); $row = $this->notice($user);
        DB::table('mini_agreement_consents')->where('user_id', $user->id)->delete();
        $this->getJson('/api/mini/v1/auth/notifications')->assertConflict();
        $this->getJson('/api/mini/v1/auth/notifications/'.$row->id.'/target')->assertConflict();
        $this->putJson('/api/mini/v1/auth/notifications/'.$row->id.'/read')->assertConflict();
        $this->putJson('/api/mini/v1/auth/notifications/read-all')->assertConflict();
        $this->assertNull($row->fresh()->read_at);
        $user->increment('session_version');
        $this->putJson('/api/mini/v1/auth/notifications/read-all')->assertUnauthorized();
    }
}
