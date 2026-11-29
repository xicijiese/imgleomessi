<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniLoginChallenges;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MiniLoginConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.auth_enabled' => true,
            'services.wechat_mini.app_id' => 'wx-test', 'services.wechat_mini.app_secret' => 'test-secret']);
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake(['https://api.weixin.qq.com/sns/jscode2session*' => Http::response(['openid' => 'open', 'session_key' => 'not-returned'])]);
        foreach (['terms', 'privacy'] as $type) {
            $this->version($type, 'v1');
        }
    }

    public function test_linked_login_cannot_bypass_explicit_current_consent(): void
    {
        $user = $this->account(true);
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'one'])->assertUnprocessable()->assertJsonValidationErrors('accepted');
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'two'] + $this->consent(false))->assertUnprocessable();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
        $this->assertDatabaseHas('wechat_mini_bindings', ['user_id' => $user->id]);
    }

    public function test_repeated_login_records_same_versions_once_and_preserves_web_attributes(): void
    {
        $user = $this->account(true);
        $before = $user->fresh()->getAttributes();
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'one'] + $this->consent())->assertOk()->assertJsonPath('data.user.id', $user->id);
        $acceptedAt = DB::table('mini_agreement_consents')->orderBy('id')->pluck('accepted_at')->all();
        $this->travel(1)->minutes();
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'two'] + $this->consent())->assertOk();
        $this->assertDatabaseCount('mini_agreement_consents', 2);
        $this->assertSame($acceptedAt, DB::table('mini_agreement_consents')->orderBy('id')->pluck('accepted_at')->all());
        $this->assertSame(\Illuminate\Support\Arr::except($before, ['last_login_at']), \Illuminate\Support\Arr::except($user->fresh()->getAttributes(), ['last_login_at']));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_binding_requires_consent_and_stale_version_creates_no_relationship(): void
    {
        $user = $this->account(false);
        $input = ['identifier' => $user->email, 'password' => 'password'];
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge()] + $input)->assertUnprocessable();
        $old = $this->consent();
        $this->version('terms', 'v2');
        $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $this->challenge()] + $input + $old)->assertConflict();
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_token_write_failure_rolls_back_binding_and_consent_together(): void
    {
        $user = $this->account(false);
        $challenge = $this->challenge();
        DB::listen(function ($event): void {
            if (preg_match('/\binsert\s+into\s+[`"]?personal_access_tokens\b/i', $event->sql)) {
                throw new \RuntimeException('测试令牌写入失败');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/mini/v1/auth/bind', ['challenge' => $challenge, 'identifier' => $user->email, 'password' => 'password'] + $this->consent());
            $this->fail('应回滚');
        } catch (\RuntimeException $error) {
            $this->assertSame('测试令牌写入失败', $error->getMessage());
        }
        $this->assertDatabaseCount('wechat_mini_bindings', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_corrupt_current_text_does_not_leave_partial_consent(): void
    {
        $this->account(true);
        $input = $this->consent();
        DB::table('mini_agreement_versions')->where('type', 'terms')->update(['content' => '被篡改']);
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'one'] + $input)->assertServiceUnavailable();
        $this->assertDatabaseCount('mini_agreement_consents', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_new_version_requires_new_confirmation_and_keeps_historical_consent(): void
    {
        $this->account(true);
        $old = $this->consent();
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'one'] + $old)->assertOk();
        $id = $this->version('terms', 'v2');
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'two'] + $old)->assertConflict();
        $this->assertDatabaseCount('mini_agreement_consents', 2);
        $current = ['accepted' => true, 'agreement_ids' => [$id, DB::table('mini_agreement_versions')->where('type', 'privacy')->value('id')]];
        $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'three'] + $current)->assertOk();
        $this->assertDatabaseCount('mini_agreement_consents', 3);
        $this->assertDatabaseHas('mini_agreement_consents', ['agreement_version_id' => $old['agreement_ids'][0]]);
    }

    public function test_session_read_reports_new_protocol_without_rewriting_consent_and_logout_remains_available(): void
    {
        $user = $this->account(true);
        $response = $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'session'] + $this->consent())->assertOk();
        $token = $response->json('data.token');
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_current', true)->assertJsonPath('data.user.id', $user->id);
        $this->version('terms', 'v2');
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_current', false);
        $this->assertDatabaseCount('mini_agreement_consents', 2);
        DB::table('mini_agreement_versions')->where('type', 'privacy')->update(['content' => '损坏正文']);
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_current', false);
        $this->withToken($token)->postJson('/api/mini/v1/auth/logout')->assertNoContent();
        $this->withToken($token)->getJson('/api/mini/v1/auth/me')->assertUnauthorized();
    }

    public function test_missing_published_text_never_reports_current_consent_or_creates_fake_acceptance(): void
    {
        $this->account(true);
        $response = $this->postJson('/api/mini/v1/auth/wechat', ['code' => 'session'] + $this->consent())->assertOk();
        DB::table('mini_agreement_versions')->update(['published_at' => null]);
        $this->withToken($response->json('data.token'))->getJson('/api/mini/v1/auth/me')->assertOk()->assertJsonPath('data.agreements_current', false);
        $this->assertDatabaseCount('mini_agreement_consents', 2);
    }

    private function account(bool $linked): User
    {
        $user = User::factory()->create(['phone' => '13800138000']);
        if ($linked) {
            DB::table('wechat_mini_bindings')->insert(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        }

        return $user;
    }

    private function consent(bool $accepted = true): array
    {
        return ['accepted' => $accepted, 'agreement_ids' => DB::table('mini_agreement_versions')->orderBy('id')->pluck('id')->all()];
    }

    private function version(string $type, string $version): int
    {
        return DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => $version,
            'content' => '仅隔离测试', 'content_sha256' => hash('sha256', '仅隔离测试'), 'published_at' => now()]);
    }

    private function challenge(): string
    {
        return app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => 'open'], 'login')['challenge'];
    }
}
