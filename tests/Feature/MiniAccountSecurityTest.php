<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountCredentials;
use App\Services\MiniAccountTokens;
use App\Services\MiniLoginChallenges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MiniAccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $account;
    private string $token;
    private int $binding;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.auth_enabled' => true,
            'services.wechat_mini.app_id' => 'wx-test', 'services.wechat_mini.app_secret' => 'test-only']);
        Cache::flush(); Http::preventStrayRequests();
        $this->account = User::factory()->create(['phone' => '13800138000', 'status' => 'active',
            'two_factor_secret' => encrypt('preserved-secret'), 'two_factor_recovery_codes' => encrypt('["preserved-code"]')])->fresh();
        $this->binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $this->account->id, 'appid' => 'wx-test', 'openid' => 'open']);
        $this->token = app(MiniAccountTokens::class)->issue($this->account, $this->binding, 1)['token'];
        foreach (['terms', 'privacy'] as $type) {
            $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type,
                'version' => 'test-v1', 'content' => '仅隔离测试', 'content_sha256' => hash('sha256', '仅隔离测试'), 'published_at' => now()]);
            DB::table('mini_agreement_consents')->insert(['user_id' => $this->account->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
    }

    public function test_security_summary_is_private_and_masked(): void
    {
        $this->getJson('/api/mini/v1/auth/security')->assertUnauthorized();
        $response = $this->withToken($this->token)->getJson('/api/mini/v1/auth/security')->assertOk()
            ->assertJsonPath('data.phone', '138****8000')->assertJsonPath('data.phone_verified', false)
            ->assertJsonPath('data.can_unlink', true);
        $text = $response->getContent();
        foreach ([$this->account->email, '13800138000', 'preserved-secret', 'preserved-code', 'openid'] as $secret) $this->assertStringNotContainsString($secret, $text);
    }

    public function test_recent_wechat_verification_rejects_other_identity_and_scopes_challenge(): void
    {
        Http::fake(['api.weixin.qq.com/*' => Http::sequence()->push(['openid' => 'other', 'session_key' => 'never-persist'])
            ->push(['openid' => 'open', 'session_key' => 'never-persist'])]);
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/verify', ['code' => 'different', 'purpose' => 'password'])->assertUnauthorized();
        $response = $this->withToken($this->token)->postJson('/api/mini/v1/auth/verify', ['code' => 'current', 'purpose' => 'password'])->assertOk();
        $this->assertSame($this->account->id, app(MiniLoginChallenges::class)->consume($response->json('data.challenge'), 'password')['user_id']);
        $this->assertStringNotContainsString('never-persist', $response->getContent());
    }

    public function test_change_password_revokes_every_old_token_and_preserves_other_accounts_and_web_two_factor(): void
    {
        app(MiniAccountTokens::class)->issue($this->account, $this->binding, 1);
        $other = User::factory()->create(); $other->createToken('unrelated', ['mini:account']);
        $old = $this->account->getRawOriginal();
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $this->passwordInput())->assertNoContent();
        $fresh = $this->account->fresh();
        $this->assertTrue(Hash::check('new-password', $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertSame(2, $fresh->session_version);
        foreach (['email', 'phone', 'two_factor_secret', 'two_factor_recovery_codes'] as $field) $this->assertSame($old[$field], $fresh->getRawOriginal($field));
        $this->assertSame(0, $fresh->tokens()->count()); $this->assertSame(1, $other->tokens()->count());
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->post('/login', ['email' => $fresh->phone, 'password' => 'new-password'])->assertRedirect('/two-factor-challenge');
    }

    public function test_forgetting_password_requires_fresh_bound_wechat_and_invalidates_old_login(): void
    {
        $input = $this->passwordInput(); $input['mode'] = 'reset'; unset($input['current_password']);
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $input)->assertNoContent();
        $this->assertTrue(Hash::check('new-password', $this->account->fresh()->password));
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_unchanged_password_expired_purpose_and_replay_never_change_account(): void
    {
        $input = $this->passwordInput(); $input['password'] = 'password'; $input['password_confirmation'] = 'password';
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $input)->assertStatus(422);
        $input['password'] = 'new-password'; $input['password_confirmation'] = 'new-password';
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $input)->assertUnauthorized();
        $input = $this->passwordInput('unlink');
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $input)->assertUnauthorized();
        $input = $this->passwordInput(); $this->travel(6)->minutes();
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/password', $input)->assertUnauthorized();
        $this->assertTrue(Hash::check('password', $this->account->fresh()->password));
        $this->assertSame(1, $this->account->fresh()->session_version);
    }

    public function test_unverified_email_or_phone_cannot_be_used_as_unlink_backup(): void
    {
        $this->account->forceFill(['email_verified_at' => null])->save();
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/security')->assertJsonPath('data.can_unlink', false);
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/unlink', ['challenge' => $this->challenge('unlink'),
            'current_password' => 'password', 'confirmed' => true])->assertConflict();
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_unlink_preserves_web_account_password_two_factor_and_other_devices(): void
    {
        $old = $this->account->getRawOriginal();
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/unlink', ['challenge' => $this->challenge('unlink'),
            'current_password' => 'password', 'confirmed' => true])->assertNoContent();
        $this->assertDatabaseCount('wechat_mini_bindings', 0); $this->assertDatabaseCount('personal_access_tokens', 0);
        foreach (['password', 'session_version', 'two_factor_secret', 'two_factor_recovery_codes', 'email'] as $field) $this->assertSame($old[$field], $this->account->fresh()->getRawOriginal($field));
        $this->assertDatabaseCount('users', 1); $this->assertDatabaseCount('mini_agreement_consents', 2);
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_backup_lost_after_verification_is_rechecked_before_unlink(): void
    {
        $challenge = $this->challenge('unlink');
        $this->account->forceFill(['email_verified_at' => null])->save();
        $this->withToken($this->token)->postJson('/api/mini/v1/auth/unlink', ['challenge' => $challenge,
            'current_password' => 'password', 'confirmed' => true])->assertConflict();
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_web_reset_and_admin_revocation_also_revoke_mini_tokens(): void
    {
        app(\App\Actions\Fortify\ResetUserPassword::class)->reset($this->account, ['password' => 'new-password', 'password_confirmation' => 'new-password']);
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $account = $this->account->fresh();
        $new = app(MiniAccountTokens::class)->issue($account, $this->binding, 2)['token'];
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        app(\App\Services\AdminUserManagementService::class)->revokeSessions($account, $admin);
        $this->withToken($new)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_disabling_account_prevents_old_tokens_from_reviving_after_enable(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $service = app(\App\Services\AdminUserManagementService::class);
        $service->disable($this->account, $admin);
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $this->post('/login', ['email' => $this->account->phone, 'password' => 'password'])->assertSessionHasErrors('email');
        $service->enable($this->account->fresh(), $admin);
        $this->withToken($this->token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
        $this->assertSame(2, $this->account->fresh()->session_version);
    }

    public function test_old_web_session_version_is_rejected_after_password_change(): void
    {
        $this->actingAs($this->account)->withSession(['user_session_user_id' => $this->account->id, 'user_session_version' => 1]);
        app(AccountCredentials::class)->change($this->account, 'new-password');
        $this->actingAs($this->account->fresh())->get('/settings/password')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_audit_failure_rolls_back_password_version_and_token_revocation(): void
    {
        DB::listen(function ($event): void {
            if (preg_match('/\binsert\s+into\s+[`"]?admin_audit_logs\b/i', $event->sql)) throw new \RuntimeException('隔离审计失败');
        });
        try { app(\App\Services\MiniAccountSecurity::class)->password($this->account, $this->passwordInput()); $this->fail('应回滚'); }
        catch (\RuntimeException $error) { $this->assertSame('隔离审计失败', $error->getMessage()); }
        $this->assertTrue(Hash::check('password', $this->account->fresh()->password));
        $this->assertSame(1, $this->account->fresh()->session_version);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_stale_password_snapshot_cannot_overwrite_new_credentials(): void
    {
        $old = $this->account;
        app(AccountCredentials::class)->change($old, 'new-password');
        try { app(AccountCredentials::class)->change($old, 'another-password'); $this->fail('旧快照必须拒绝'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { $this->assertSame(409, $error->getStatusCode()); }
        $this->assertTrue(Hash::check('new-password', $old->fresh()->password));
        $this->assertSame(2, $old->fresh()->session_version);
    }

    private function challenge(string $purpose): string
    {
        return app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => 'open'], $purpose, $this->account->fresh())['challenge'];
    }

    private function passwordInput(string $purpose = 'password'): array
    {
        return ['challenge' => $this->challenge($purpose), 'mode' => 'change',
            'password' => 'new-password', 'password_confirmation' => 'new-password', 'confirmed' => true];
    }
}
