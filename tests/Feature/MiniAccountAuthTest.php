<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniAccountTokens;
use App\Services\MiniLoginChallenges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MiniAccountAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.auth_enabled' => true,
            'services.wechat_mini.app_id' => 'wx-test', 'services.wechat_mini.app_secret' => 'test-secret']);
        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_disabled_account_routes_never_call_wechat_or_write_users(): void
    {
        config(['services.wechat_mini.auth_enabled' => false]);
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'code'])->assertServiceUnavailable();
        $this->postJson('/api/mini/v1/auth/register', [])->assertServiceUnavailable();
        Http::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_unbound_wechat_returns_only_completion_challenge(): void
    {
        $this->wechat('new-open');
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'fresh'])->assertOk()->assertJsonPath('data.state', 'complete_profile')
            ->assertJsonPath('data.expires_in', 300)->assertJsonMissingPath('data.token')->assertJsonMissingPath('data.openid')
            ->assertJsonMissingPath('data.session_key')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_existing_binding_logs_into_original_account_and_preserves_web_two_factor(): void
    {
        $user = User::factory()->create(['phone' => '13800138000']);
        $secret = $user->two_factor_secret;
        $hash = $user->password;
        $this->binding($user);
        $this->wechat('open');
        $response = $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'fresh'] + $this->consent())->assertOk()->assertJsonPath('data.state', 'authenticated')
            ->assertJsonPath('data.user.id', $user->id);
        $this->withToken($response->json('data.token'))->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertSame($secret, $user->fresh()->two_factor_secret);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_email_password_binding_preserves_account_attributes_and_does_not_create_user(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'status' => 'active', 'phone' => '13800138000', 'supporter_until' => now()->addMonth()]);
        $before = $user->fresh()->getAttributes();
        $result = $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge(), 'identifier' => strtoupper($user->email), 'password' => 'password'] + $this->consent())
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
        $this->assertSame(\Illuminate\Support\Arr::except($before, ['last_login_at']), \Illuminate\Support\Arr::except($user->fresh()->getAttributes(), ['last_login_at']));
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->withToken($result->json('data.token'))->getJson('/api/mini/v1/auth/me')->assertOk();
        $this->getJson('/api/mini/v1/auth/center')->assertOk()->assertJsonPath('data.user.role', 'admin')->assertJsonPath('data.user.identity', '管理员');
    }

    public function test_phone_password_binding_and_conflicts_never_transfer_other_accounts(): void
    {
        $user = User::factory()->create(['phone' => '13800138000']);
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge(), 'identifier' => $user->phone, 'password' => 'wrong'])->assertUnauthorized();
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge(), 'identifier' => $user->phone, 'password' => 'password'] + $this->consent())->assertOk();
        $other = User::factory()->create(['phone' => '13900139000']);
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge(), 'identifier' => $other->phone, 'password' => 'password'])->assertConflict();
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge('other-open'), 'identifier' => $user->phone, 'password' => 'password'])->assertConflict();
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_web_session_or_unscoped_token_cannot_authenticate_to_mini(): void
    {
        $user = User::factory()->create()->fresh();
        $binding = $this->binding($user);
        $this->actingAs($user)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $otherToken = $user->createToken('other', ['*'], now()->addDay());
        $otherToken->accessToken->forceFill(['mini_binding_id' => $binding, 'user_session_version' => $user->session_version])->save();
        $this->withToken($otherToken->plainTextToken)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $noExpiry = $user->createToken('other', ['mini:account']);
        $noExpiry->accessToken->forceFill(['mini_binding_id' => $binding, 'user_session_version' => $user->session_version])->save();
        $this->withToken($noExpiry->plainTextToken)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_token_expiry_account_revocation_binding_app_and_disabled_user_are_enforced(): void
    {
        $user = User::factory()->create()->fresh();
        $binding = $this->binding($user);
        $issue = fn () => app(MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token'];
        $token = $issue();
        $this->travel(8)->days();
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $this->travelBack();
        $token = $issue();
        $user->increment('session_version');
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $token = $issue();
        config(['services.wechat_mini.app_id' => 'wrong-app']);
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        config(['services.wechat_mini.app_id' => 'wx-test']);
        $user->forceFill(['status' => 'disabled'])->save();
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_current_device(): void
    {
        $user = User::factory()->create()->fresh();
        $binding = $this->binding($user);
        $service = app(MiniAccountTokens::class);
        $one = $service->issue($user, $binding, $user->session_version)['token'];
        $two = $service->issue($user, $binding, $user->session_version)['token'];
        $this->withToken($one)->postJson('/api/mini/v1/auth/logout')->assertNoContent();
        $this->withToken($one)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $this->withToken($two)->getJson('/api/mini/v1/auth/me')->assertOk();
    }

    public function test_registration_http_flow_and_token_access_share_the_same_new_user(): void
    {
        foreach (['terms', 'privacy'] as $type) {
            DB::table('mini_agreement_versions')->insert(['channel' => 'mini', 'type' => $type, 'version' => 'test-v1',
                'content' => '仅用于隔离测试', 'content_sha256' => hash('sha256', '仅用于隔离测试'), 'published_at' => now()]);
        }
        $this->wechat('new-open');
        $challenge = $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'new-code'])->assertOk()->json('data.challenge');
        $result = $this->postJson('/api/mini/v1/auth/register', ['challenge' => $challenge, 'name' => '  我的微信昵称  ', 'phone' => '13800138000',
            'password' => 'new-password', 'password_confirmation' => 'new-password', 'accepted' => true,
            'agreement_ids' => DB::table('mini_agreement_versions')->pluck('id')->all()])->assertOk()->assertJsonPath('data.state', 'authenticated');
        $this->withToken($result->json('data.token'))->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.user.id', $result->json('data.user.id'));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('mini_agreement_consents', 2);
        $this->assertSame('我的微信昵称', User::firstOrFail()->name);
    }

    public function test_binding_change_and_stale_issue_version_are_rejected(): void
    {
        $user = User::factory()->create()->fresh();
        $binding = $this->binding($user);
        $token = app(MiniAccountTokens::class)->issue($user, $binding, $user->session_version)['token'];
        $other = User::factory()->create();
        DB::table('wechat_mini_bindings')->where('id', $binding)->update(['user_id' => $other->id]);
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        DB::table('wechat_mini_bindings')->where('id', $binding)->update(['user_id' => $user->id]);
        $oldVersion = $user->session_version;
        User::whereKey($user->id)->increment('session_version');
        try {
            app(MiniAccountTokens::class)->issue($user, $binding, $oldVersion);
            $this->fail('旧签发版本不能续新登录');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(401, $error->getStatusCode());
        }
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_disabled_account_and_repeated_challenge_do_not_gain_binding(): void
    {
        $user = User::factory()->create(['status' => 'disabled', 'phone' => '13800138000']);
        $challenge = $this->challenge();
        $data = ['challenge' => $challenge, 'identifier' => $user->phone, 'password' => 'password'];
        $this->postJson('/api/mini/v1/auth/bind', $data)->assertForbidden();
        $user->forceFill(['status' => 'active'])->save();
        $this->postJson('/api/mini/v1/auth/bind', $data)->assertUnauthorized();
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
    }

    public function test_auth_mutations_are_rate_limited_before_platform_requests(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/mini/v1/auth/wechat', [])->assertUnprocessable();
        }
        $this->postJson('/api/mini/v1/auth/wechat', [])->assertTooManyRequests();
        Http::assertNothingSent();
    }

    private function binding(User $user): int
    {
        return DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function challenge(string $openid = 'open'): string
    {
        return app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => $openid], 'login')['challenge'];
    }

    private function consent(): array
    {
        if (! DB::table('mini_agreement_versions')->exists()) {
            foreach (['terms', 'privacy'] as $type) {
                DB::table('mini_agreement_versions')->insert(['channel' => 'mini', 'type' => $type, 'version' => 'test-v1',
                    'content' => '仅隔离测试', 'content_sha256' => hash('sha256', '仅隔离测试'), 'published_at' => now()]);
            }
        }

        return ['accepted' => true, 'agreement_ids' => DB::table('mini_agreement_versions')->pluck('id')->all()];
    }

    private function wechat(string $openid): void
    {
        Http::fake(['*' => Http::response(['openid' => $openid, 'session_key' => 'server-only'])]);
    }
}
