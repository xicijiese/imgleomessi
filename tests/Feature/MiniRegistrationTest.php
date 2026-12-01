<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniLoginChallenges;
use App\Services\MiniRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MiniRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.app_id' => 'wx-test']);
        Cache::flush();
    }

    public function test_registration_commits_one_shared_user_binding_consents_and_hashed_token(): void
    {
        $challenge = $this->challenge();
        $result = app(MiniRegistration::class)->register($challenge, $this->input() + ['role' => 'admin', 'phone_verified_at' => now()]);
        $user = User::findOrFail($result['user']['id']);
        $this->assertNull($user->email);
        $this->assertNull($user->phone_verified_at);
        $this->assertSame('mini', $user->registration_channel);
        $this->assertSame('user', $user->role);
        $this->assertSame('新球迷', $user->name);
        $this->assertTrue(Hash::check('test-password', $user->password));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
        $this->assertDatabaseCount('mini_agreement_consents', 2);
        $token = PersonalAccessToken::findToken($result['token']);
        $this->assertNotNull($token);
        $this->assertSame(['mini:account'], $token->abilities);
        $this->assertSame($user->id, $token->tokenable_id);
        $this->assertSame($user->session_version, (int) $token->user_session_version);
        $this->assertNotNull($token->mini_binding_id);
        $this->assertTrue($token->expires_at->equalTo(now()->addDays(7)->startOfSecond()));
        $this->assertNotSame($result['token'], $token->token);
        $this->rejects(fn () => app(MiniRegistration::class)->register($challenge, $this->input()), 401);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_phone_or_wechat_conflict_never_overwrites_existing_user(): void
    {
        $old = User::factory()->create(['phone' => '13800138000']);
        $hash = $old->password;
        $this->rejects(fn () => app(MiniRegistration::class)->register($this->challenge(), $this->input()), 409);
        $this->assertSame($hash, $old->fresh()->password);
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
        DB::table('wechat_mini_bindings')->insert(['user_id' => $old->id, 'appid' => 'wx-test', 'openid' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $input = $this->input(); $input['phone'] = '13900139000';
        $this->rejects(fn () => app(MiniRegistration::class)->register($this->challenge(), $input), 409);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_protocol_change_and_absent_public_protocol_block_registration(): void
    {
        $input = $this->input();
        DB::table('mini_agreement_versions')->where('type', 'terms')->update(['published_at' => null]);
        $this->rejects(fn () => app(MiniRegistration::class)->register($this->challenge(), $input), 503);
        DB::table('mini_agreement_versions')->where('type', 'terms')->update(['published_at' => now()->subDay()]);
        $this->version('terms', 'v2');
        $this->rejects(fn () => app(MiniRegistration::class)->register($this->challenge(), $input), 409);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_failure_during_token_write_rolls_back_every_account_record_and_burns_challenge(): void
    {
        $input = $this->input(); $challenge = $this->challenge();
        DB::listen(function ($event): void {
            if (preg_match('/\binsert\s+into\s+[`"]?personal_access_tokens\b/i', $event->sql)) throw new \RuntimeException('测试令牌写入失败');
        });
        try { app(MiniRegistration::class)->register($challenge, $input); $this->fail('应回滚'); }
        catch (\RuntimeException $error) { $this->assertSame('测试令牌写入失败', $error->getMessage()); }
        foreach (['users', 'wechat_mini_bindings', 'mini_agreement_consents', 'personal_access_tokens'] as $table) $this->assertDatabaseCount($table, 0);
        $this->rejects(fn () => app(MiniRegistration::class)->register($challenge, $input), 401);
    }

    public function test_password_byte_limit_covers_ascii_multibyte_and_confirmation(): void
    {
        foreach ([str_repeat('a', 73), str_repeat('中', 25), "password\0value"] as $password) {
            $input = $this->input(); $input['password'] = $password; $input['password_confirmation'] = $password;
            try { app(MiniRegistration::class)->register($this->challenge(), $input); $this->fail('过长或非法密码应拒绝'); }
            catch (ValidationException $error) { $this->assertArrayHasKey('password', $error->errors()); }
        }
        $input = $this->input(); $input['password'] = $input['password_confirmation'] = str_repeat('中', 24);
        $result = app(MiniRegistration::class)->register($this->challenge(), $input);
        $this->assertTrue(Hash::check($input['password'], User::findOrFail($result['user']['id'])->password));
    }

    public function test_migration_preserves_old_user_and_refuses_destructive_rollback_after_use(): void
    {
        $migration = require database_path('migrations/2026_11_19_000001_create_mini_accounts.php');
        $migration->down();
        $old = User::factory()->create();
        $hash = $old->password;
        $email = $old->email;
        $migration->up();
        $this->assertSame(1, $old->fresh()->session_version);
        $this->assertSame($hash, $old->fresh()->password);
        $this->assertSame($email, $old->fresh()->email);
        app(MiniRegistration::class)->register($this->challenge(), $this->input());
        try { $migration->down(); $this->fail('已有账号数据不应被自动删表'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('禁止自动删表', $error->getMessage()); }
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
    }

    private function challenge(): string
    {
        return app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => 'open'], 'login')['challenge'];
    }

    public function test_nickname_validation_rejects_empty_long_and_control_characters_before_creating_account(): void
    {
        foreach (['', '  ', str_repeat('球', 31), "球迷\n昵称", "球迷\0"] as $name) {
            try {
                app(MiniRegistration::class)->register($this->challenge(), $this->input() + ['name' => $name]);
                $this->fail('非法昵称不能创建账号');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('name', $error->errors());
                $this->assertStringNotContainsString('validation.', $error->getMessage());
            }
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
    }

    private function input(): array
    {
        if (! DB::table('mini_agreement_versions')->exists()) {
            $this->version('terms', 'v1'); $this->version('privacy', 'v1');
        }
        return ['phone' => '13800138000', 'password' => 'test-password', 'password_confirmation' => 'test-password',
            'accepted' => true, 'agreement_ids' => DB::table('mini_agreement_versions')->orderBy('id')->limit(2)->pluck('id')->all()];
    }

    private function version(string $type, string $version): int
    {
        $content = '隔离测试文本，禁止用于正式发布';
        return DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => $version,
            'content' => $content, 'content_sha256' => hash('sha256', $content), 'published_at' => now()]);
    }

    private function rejects(callable $operation, int $status): void
    {
        try { $operation(); $this->fail('应拒绝操作'); }
        catch (HttpExceptionInterface $error) { $this->assertSame($status, $error->getStatusCode()); }
    }
}
