<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\User;
use App\Services\BadgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniBadgesTest extends TestCase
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


    public function test_badges_distinguish_account_role_from_support_status(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->loginMini($admin);
        $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.identity', '管理员')->assertJsonPath('data.support.active', false);
    }

    public function test_mini_equipment_is_shared_and_cannot_restore_revoked_badges(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->getJson('/api/mini/v1/auth/badges')->assertUnauthorized();
        $user = User::factory()->create(); $this->loginMini($user);
        $one = Badge::create(['name' => '第一枚', 'slug' => 'one', 'internal_note' => '内部发放说明']);
        $two = Badge::create(['name' => '第二枚', 'slug' => 'two']);
        $service = app(BadgeService::class);
        $entry = $service->award($user, $one); $service->award($user, $two);
        $url = '/api/mini/v1/auth/badges/';
        $this->getJson($url)->assertOk()->assertJsonPath('data.badges.0.is_equipped', false)->assertDontSee('内部发放说明');
        foreach ([$one, $two] as $badge) $this->putJson($url.$badge->id.'/equip', ['equipped' => true])->assertOk()->assertJsonPath('data.equipped', true);
        $this->assertCount(2, $service->userCenterPage($user, [])['equipped_badges']);
        $service->equip($user, $one, false);
        $this->getJson($url)->assertOk()->assertJsonPath('data.badges.0.is_equipped', false)->assertJsonPath('data.badges.1.is_equipped', true);
        $service->revoke($entry);
        $this->putJson($url.$one->id.'/equip', ['equipped' => true])->assertNotFound();
        $this->getJson($url)->assertOk()->assertJsonPath('data.badges.0.is_earned', false);
        $this->assertDatabaseHas('user_badges', ['id' => $entry->id, 'status' => 'revoked']);
        $this->putJson($url.$two->id.'/equip', [])->assertUnprocessable();
    }

    public function test_automatic_awards_are_idempotent_and_revocation_survives_read(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        $badge = Badge::create(['name' => '注册勋章', 'slug' => 'registered-mini', 'rule_type' => 'registered']);
        for ($i = 0; $i < 2; $i++) $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.badges.0.is_earned', true)->assertJsonPath('data.badges.0.is_equipped', false);
        $entry = $user->userBadges()->firstOrFail();
        app(BadgeService::class)->revoke($entry);
        $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.badges.0.is_earned', false);
        $this->assertDatabaseCount('user_badges', 1);
    }

    public function test_support_identity_follows_shared_expiry_and_permanent_rules_without_payment_data(): void
    {
        $user = User::factory()->create(['supporter_until' => now()->addDay()]); $this->loginMini($user);
        $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.support.active', true);
        $user->update(['supporter_until' => now()->subSecond()]);
        $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.support.active', false)->assertJsonPath('data.support.until', null);
        \Illuminate\Support\Facades\DB::table('sponsorship_accounts')->insert(['user_id' => $user->id, 'legacy_permanent' => true, 'legacy_profile' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $user->update(['supporter_until' => null]);
        $response = $this->getJson('/api/mini/v1/auth/badges')->assertOk()->assertJsonPath('data.support.active', true);
        foreach (['amount_cents', 'order_id', 'payment_url', 'internal_note'] as $private) $this->assertStringNotContainsString($private, $response->getContent());
    }
}
