<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Models\PhotoFavorite;
use App\Models\User;
use App\Services\MiniAccountTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MiniInteractionsTest extends TestCase
{
    use RefreshDatabase;

    private function loginMini(User $user): void
    {
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'test-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1',
                'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(MiniAccountTokens::class)->issue($user->fresh(), $binding, 1)['token']);
    }

    private function photo(): Photo
    {
        return Photo::create(['title' => '公开影像', 'status' => 'published', 'published_at' => now(),
            'original_key' => 'private/never-expose.jpg', 'display_key' => 'photos/derived/test/display.webp', 'width' => 600, 'height' => 400]);
    }

    public function test_target_state_is_idempotent_and_web_reads_same_rows(): void
    {
        $user = User::factory()->create(); $photo = $this->photo(); $this->loginMini($user);
        foreach (['favorite' => 'photo_favorites', 'like' => 'photo_likes'] as $kind => $table) {
            for ($i = 0; $i < 2; $i++) $this->putJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/'.$kind, ['active' => true])->assertOk()->assertJsonPath('data.active', true);
            $this->assertDatabaseCount($table, 1);
            $this->assertDatabaseHas($table, ['user_id' => $user->id, 'photo_id' => $photo->id]);
        }
        $this->getJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/interaction')->assertOk()->assertJsonPath('data.favorite', true)->assertJsonPath('data.like', true);
        $this->actingAs($user)->deleteJson('/photos/'.$photo->uuid.'/favorite')->assertOk();
        $this->getJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/interaction')->assertJsonPath('data.favorite', false);
        $this->actingAs($user)->postJson('/photos/'.$photo->uuid.'/favorite')->assertOk();
        $this->getJson('/api/mini/v1/auth/favorites')->assertOk()->assertJsonPath('data.items.0.id', $photo->uuid);
    }

    public function test_hidden_favorite_is_safe_and_can_be_removed_without_touching_another_user(): void
    {
        $user = User::factory()->create(); $other = User::factory()->create(); $photo = $this->photo();
        foreach ([$user, $other] as $owner) PhotoFavorite::create(['user_id' => $owner->id, 'photo_id' => $photo->id]);
        $this->loginMini($user); $photo->update(['status' => 'draft', 'title' => '不可泄露的隐藏标题']);
        $response = $this->getJson('/api/mini/v1/auth/favorites?user_id='.$other->id)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.available', false)->assertJsonPath('data.items.0.image_url', null);
        $this->assertStringNotContainsString('不可泄露的隐藏标题', $response->getContent());
        $this->assertStringNotContainsString('never-expose', $response->getContent());
        $this->putJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/favorite', ['active' => true])->assertNotFound();
        for ($i = 0; $i < 2; $i++) $this->putJson('/api/mini/v1/auth/photos/'.$photo->uuid.'/favorite', ['active' => false])->assertOk();
        $this->assertDatabaseCount('photo_favorites', 1);
        $this->assertDatabaseHas('photo_favorites', ['user_id' => $other->id]);
    }

    public function test_guest_validation_and_new_agreement_do_not_write_interactions(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $photo = $this->photo(); $url = '/api/mini/v1/auth/photos/'.$photo->uuid.'/like';
        $this->putJson($url, ['active' => true])->assertUnauthorized();
        $this->loginMini(User::factory()->create());
        $this->putJson($url, ['active' => 'toggle'])->assertUnprocessable();
        DB::table('mini_agreement_consents')->delete();
        $this->putJson($url, ['active' => true])->assertConflict();
        $this->assertDatabaseCount('photo_likes', 0);
    }

    public function test_cursor_does_not_skip_after_removing_from_first_batch(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        for ($i = 0; $i < 14; $i++) PhotoFavorite::create(['user_id' => $user->id, 'photo_id' => $this->photo()->id]);
        $first = $this->getJson('/api/mini/v1/auth/favorites')->assertOk()->assertJsonCount(12, 'data.items')->assertJsonPath('data.total', 14);
        $cursor = $first->json('data.next_cursor'); $id = $first->json('data.items.0.id');
        $this->putJson('/api/mini/v1/auth/photos/'.$id.'/favorite', ['active' => false])->assertOk();
        $next = $this->getJson('/api/mini/v1/auth/favorites?before='.$cursor)->assertOk()->assertJsonCount(2, 'data.items')->assertJsonPath('data.has_more', false);
        $this->assertSame([], array_intersect(array_column($first->json('data.items'), 'id'), array_column($next->json('data.items'), 'id')));
        $this->getJson('/api/mini/v1/auth/favorites?before=-1')->assertUnprocessable();
    }

    public function test_center_reports_website_role_and_refreshes_it_without_rebinding(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->loginMini($user);
        $this->getJson('/api/mini/v1/auth/center')->assertOk()->assertJsonPath('data.user.role', 'admin')->assertJsonPath('data.user.identity', '管理员');
        foreach (['editor' => '编辑员', 'submitter' => '投稿者', 'user' => '普通用户'] as $role => $label) {
            DB::table('users')->where('id', $user->id)->update(['role' => $role]);
            $this->getJson('/api/mini/v1/auth/center')->assertOk()->assertJsonPath('data.user.role', $role)->assertJsonPath('data.user.identity', $label);
        }
    }

    public function test_center_returns_only_current_user_and_safe_summary(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->getJson('/api/mini/v1/auth/center')->assertUnauthorized();
        $user = User::factory()->create(['supporter_until' => now()->addMonth(), 'phone' => '13800138000']);
        $other = User::factory()->create(); $photo = $this->photo();
        foreach ([$user, $other] as $owner) PhotoFavorite::create(['user_id' => $owner->id, 'photo_id' => $photo->id]);
        $this->loginMini($user);
        $response = $this->getJson('/api/mini/v1/auth/center?user_id='.$other->id)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.summary.favorites_count', 1)->assertJsonPath('data.user.identity', '本站支持者');
        foreach (['email', 'phone', 'openid', 'password', 'ban_reason'] as $key) $this->assertArrayNotHasKey($key, $response->json('data.user'));
        $user->update(['supporter_until' => now()->subDay()]);
        $this->getJson('/api/mini/v1/auth/center')->assertJsonPath('data.user.identity', '普通用户');
    }
}
