<?php

namespace Tests\Feature;

use App\Models\ContributorProfile;
use App\Models\SupporterProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniSupportersTest extends TestCase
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

    private function supporter(array $userData = [], array $profileData = []): User
    {
        $user = User::factory()->create(array_merge(['supporter_until' => now()->addDay()], $userData));
        SupporterProfile::create(array_merge(['user_id' => $user->id, 'display_name' => '公开支持昵称', 'show_publicly' => true,
            'total_amount_cents' => 900, 'badge_level' => 'supporter', 'last_supported_at' => now()], $profileData));
        return $user;
    }

    public function test_guest_only_receives_public_names_roles_and_dates_without_private_fields(): void
    {
        $this->supporter(['name' => '不输出账号名', 'email' => 'private@example.invalid', 'phone' => '13900000001']);
        $this->supporter([], ['show_publicly' => false, 'display_name' => '隐藏支持者']);
        $this->supporter([], ['total_amount_cents' => 0, 'display_name' => '零记录']);
        $this->supporter(['status' => 'disabled'], ['display_name' => '停用用户']);
        $this->supporter(['status' => 'banned', 'banned_until' => now()->addDay()], ['display_name' => '受限用户']);
        $response = $this->getJson('/api/mini/v1/supporters')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.total', 1)->assertJsonPath('data.items.0.display_name', '公开支持昵称')
            ->assertJsonPath('data.items.0.roles.0', '月度守护者');
        $this->assertSame(['id', 'display_name', 'avatar_url', 'roles', 'date'], array_keys($response->json('data.items.0')));
        foreach (['private@example.invalid', '13900000001', '隐藏支持者', '零记录', '停用用户', '受限用户', 'amount', 'order', 'payment', 'user_id'] as $private) $this->assertStringNotContainsString($private, $response->getContent());
    }

    public function test_multiple_public_identities_are_merged_and_each_visibility_preference_is_independent(): void
    {
        $user = $this->supporter(['avatar_url' => 'avatars/contributor.webp'], ['badge_level' => 'gold']);
        $contributor = ContributorProfile::create(['user_id' => $user->id, 'display_name' => '共建公开昵称', 'is_public' => true, 'granted_at' => now(), 'bio' => '不下发额外介绍', 'role_before_grant' => 'user']);
        $this->getJson('/api/mini/v1/supporters')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.display_name', '共建公开昵称')
            ->assertJsonPath('data.items.0.roles', ['档案共建者', '年度守护者'])->assertJsonPath('data.items.0.avatar_url', url($user->avatar))->assertDontSee('不下发额外介绍');
        $user->supporterProfile()->update(['show_publicly' => false]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.roles', ['档案共建者']);
        $contributor->update(['is_public' => false]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonCount(0, 'data.items')->assertJsonPath('data.total', 0);
        $user->supporterProfile()->update(['show_publicly' => true]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.display_name', '公开支持昵称')->assertJsonPath('data.items.0.roles', ['年度守护者']);
        $contributor->update(['is_public' => true, 'revoked_at' => now()]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.roles', ['年度守护者']);
    }

    public function test_wall_returns_current_account_avatar_and_refresh_reflects_changes_without_exposing_hidden_users(): void
    {
        $user = $this->supporter(['avatar_url' => 'avatars/current.webp']);
        $this->getJson('/api/mini/v1/supporters')->assertOk()
            ->assertJsonPath('data.items.0.avatar_url', url($user->fresh()->avatar));
        $user->update(['avatar_url' => 'avatars/updated.webp']);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.avatar_url', url($user->fresh()->avatar));
        $user->update(['avatar_url' => null]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.avatar_url', null);
        $user->update(['avatar_url' => 'avatars/private.webp']);
        $user->supporterProfile()->update(['show_publicly' => false]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonCount(0, 'data.items')->assertDontSee('private.webp');
    }

    public function test_expired_and_permanent_support_follow_existing_rules_without_changing_website_labels(): void
    {
        $user = $this->supporter([], ['badge_level' => 'silver']);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.roles.0', '赛季守护者');
        $user->update(['supporter_until' => now()->subSecond()]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.roles.0', '历史支持者');
        $this->assertDatabaseHas('supporter_profiles', ['user_id' => $user->id, 'badge_level' => 'silver']);
        $this->assertSame('银色守护者', $user->supporterProfile->badgeLabel());
        \Illuminate\Support\Facades\DB::table('sponsorship_accounts')->insert(['user_id' => $user->id, 'legacy_permanent' => true, 'legacy_profile' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $user->update(['supporter_until' => null]);
        $user->supporterProfile()->update(['badge_level' => 'legend']);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.items.0.roles.0', '本站支持者');
        $this->assertDatabaseCount('sponsorship_orders', 0);
    }

    public function test_ten_per_page_stable_deduplication_and_visibility_changes_take_effect_on_refresh(): void
    {
        for ($i = 0; $i < 12; $i++) $this->supporter([], ['last_supported_at' => now()->subDays($i)]);
        $one = $this->getJson('/api/mini/v1/supporters')->assertJsonCount(10, 'data.items')->assertJsonPath('data.has_more', true);
        $two = $this->getJson('/api/mini/v1/supporters?page=2')->assertJsonCount(2, 'data.items')->assertJsonPath('data.has_more', false);
        $this->assertSame([], array_intersect(array_column($one->json('data.items'), 'id'), array_column($two->json('data.items'), 'id')));
        SupporterProfile::firstOrFail()->update(['show_publicly' => false]);
        $this->getJson('/api/mini/v1/supporters')->assertJsonPath('data.total', 11);
        $this->getJson('/api/mini/v1/supporters?page=0')->assertUnprocessable();
    }
    public function test_only_authenticated_owner_can_read_hidden_preferences_without_exposing_other_users(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $this->getJson('/api/mini/v1/auth/support-status')->assertUnauthorized();
        $user = $this->supporter([], ['show_publicly' => false]);
        $other = $this->supporter();
        ContributorProfile::create(['user_id' => $user->id, 'is_public' => false, 'granted_at' => now()]);
        $this->loginMini($user);
        $response = $this->getJson('/api/mini/v1/auth/support-status?user_id='.$other->id)->assertOk()
            ->assertJsonPath('data.is_supporter', true)->assertJsonPath('data.supporter_hidden', true)->assertJsonPath('data.contributor_hidden', true);
        $this->assertSame(['is_supporter','supporter_hidden','contributor_hidden'],array_keys($response->json('data')));
        $user->supporterProfile()->update(['show_publicly'=>true]);
        $user->contributorProfile()->update(['revoked_at'=>now()]);
        $this->getJson('/api/mini/v1/auth/support-status')->assertJsonPath('data.supporter_hidden',false)->assertJsonPath('data.contributor_hidden',false);
        \Illuminate\Support\Facades\DB::table('mini_agreement_consents')->where('user_id',$user->id)->delete();
        $this->getJson('/api/mini/v1/auth/support-status')->assertConflict();
    }
}
