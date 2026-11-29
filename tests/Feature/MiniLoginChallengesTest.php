<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniLoginChallenges;
use App\Services\MiniWechatIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MiniLoginChallengesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.app_id' => 'wx-test', 'services.wechat_mini.app_secret' => 'test-only']);
        Cache::flush();
    }

    public function test_verified_identity_creates_only_an_opaque_once_usable_challenge(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['openid' => 'verified-openid', 'session_key' => 'never-export'])]);
        $identity = app(MiniWechatIdentity::class)->exchange('fresh-code');
        $service = app(MiniLoginChallenges::class);
        $result = $service->issue($identity, 'login');
        $this->assertSame(['challenge', 'expires_in'], array_keys($result));
        $this->assertSame(300, $result['expires_in']);
        $this->assertStringNotContainsString('verified-openid', json_encode($result));
        $claims = $service->consume($result['challenge'], 'login');
        $this->assertSame('verified-openid', $claims['openid']);
        $this->assertArrayNotHasKey('session_key', $claims);
        $this->assertNull($claims['user_id']);
        $this->assertDatabaseCount('users', 0);
        $this->rejects($result['challenge'], 'login');
    }

    public function test_expired_challenge_wrong_purpose_or_other_app_are_rejected(): void
    {
        $service = app(MiniLoginChallenges::class);
        $token = $this->issue();
        $this->travel(5)->minutes();
        $this->rejects($token, 'login');
        $this->travelBack();
        $token = $this->issue();
        $this->rejects($token, 'bind');
        $this->rejects($token, 'login');
        $token = $this->issue();
        config(['services.wechat_mini.app_id' => 'other-app']);
        $this->rejects($token, 'login');
    }

    public function test_account_version_change_or_disable_invalidates_old_challenge(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $token = $this->issue($user);
        $user->forceFill(['session_version' => $user->session_version + 1])->save();
        $this->rejects($token, 'login');
        $token = $this->issue($user->fresh());
        $user->forceFill(['status' => 'disabled'])->save();
        $this->rejects($token, 'login');
    }

    public function test_competing_consumer_cannot_read_or_consume_locked_challenge(): void
    {
        $token = $this->issue();
        $lock = Cache::lock('mini:challenge:'.hash('sha256', $token).':consume', 10);
        $this->assertTrue($lock->get());
        $this->rejects($token, 'login', 409);
        $lock->release();
        $this->assertSame('open', app(MiniLoginChallenges::class)->consume($token, 'login')['openid']);
    }

    public function test_database_cache_keeps_identity_encrypted_and_consumes_it_once(): void
    {
        config(['cache.default' => 'database']);
        $token = $this->issue();
        $stored = Cache::get('mini:challenge:'.hash('sha256', $token));
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('"openid"', $stored);
        $this->assertSame('open', app(MiniLoginChallenges::class)->consume($token, 'login')['openid']);
        $this->rejects($token, 'login');
    }

    private function issue(?User $user = null): string
    {
        return app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => 'open'], 'login', $user)['challenge'];
    }

    private function rejects(string $token, string $purpose, int $status = 401): void
    {
        try {
            app(MiniLoginChallenges::class)->consume($token, $purpose);
            $this->fail('无效挑战不应被接受。');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }
}
