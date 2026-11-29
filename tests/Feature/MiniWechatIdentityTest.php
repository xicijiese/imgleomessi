<?php

namespace Tests\Feature;

use App\Services\MiniWechatIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MiniWechatIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.wechat_mini.app_id' => 'wx-test-app', 'services.wechat_mini.app_secret' => 'test-secret']);
        Cache::flush();
        Http::preventStrayRequests();
    }

    public function test_exchange_uses_server_credentials_and_returns_only_internal_identity(): void
    {
        Http::fake(['api.weixin.qq.com/*' => Http::response(['openid' => 'CaseSensitiveOpenID', 'session_key' => 'never-return-this', 'unionid' => 'UnionID'])]);
        $identity = app(MiniWechatIdentity::class)->exchange('one-time-code');
        $this->assertSame(['appid' => 'wx-test-app', 'openid' => 'CaseSensitiveOpenID', 'unionid' => 'UnionID'], $identity);
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.weixin.qq.com/sns/jscode2session?')
            && $request['appid'] === 'wx-test-app' && $request['secret'] === 'test-secret'
            && $request['js_code'] === 'one-time-code' && $request['grant_type'] === 'authorization_code');
        $this->failsWith(401, 'one-time-code');
        Http::assertSentCount(1);
    }

    public function test_unionid_is_optional_and_configuration_missing_never_calls_wechat(): void
    {
        config(['services.wechat_mini.app_secret' => null]);
        $this->failsWith(503, 'not-sent');
        Http::assertNothingSent();
        config(['services.wechat_mini.app_secret' => 'test-secret']);
        Http::fake(['*' => Http::response(['openid' => 'open', 'session_key' => 'server-only'])]);
        $this->assertNull(app(MiniWechatIdentity::class)->exchange('not-sent')['unionid']);
    }

    public function test_timeout_requires_fresh_code_and_never_leaks_upstream_url(): void
    {
        Http::fake(['*' => Http::failedConnection('https://secret-url.test/?secret=test-secret&code=timeout-code')]);
        $this->failsWith(503, 'timeout-code');
        $this->failsWith(401, 'timeout-code');
        Http::assertSentCount(1);
    }

    public function test_platform_errors_and_malformed_responses_fail_closed(): void
    {
        $cases = [
            [['errcode' => 40029, 'errmsg' => 'sensitive-upstream-message'], 401],
            [['errcode' => 40163], 401], [['errcode' => 40226], 403], [['errcode' => 45011], 429],
            [['errcode' => -1], 503], [['errcode' => 'unknown'], 503],
            [['openid' => 'open'], 503], [['session_key' => 'key'], 503],
            [['openid' => ['forged'], 'session_key' => 'key'], 503],
            [['openid' => 'open', 'session_key' => 'key', 'unionid' => []], 503],
        ];
        $sequence = Http::sequence();
        foreach ($cases as [$payload]) $sequence->push($payload);
        $sequence->push('<html>not-json</html>')->push([], 302, ['Location' => 'https://untrusted.example/']);
        Http::fake(['*' => $sequence]);
        foreach ($cases as $i => [, $status]) $this->failsWith($status, 'case-'.$i);
        $this->failsWith(503, 'bad-json');
        $this->failsWith(503, 'redirect');
    }

    public function test_invalid_input_never_calls_platform(): void
    {
        foreach (['', 'with space', "line\ncode", str_repeat('x', 513)] as $code) $this->failsWith(422, $code);
        Http::assertNothingSent();
    }

    private function failsWith(int $status, string $code): void
    {
        try {
            app(MiniWechatIdentity::class)->exchange($code);
            $this->fail('无效核验不应成功。');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame($status, $error->getStatusCode());
            $this->assertStringNotContainsString('test-secret', $error->getMessage());
            $this->assertStringNotContainsString('sensitive-upstream-message', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }
}
