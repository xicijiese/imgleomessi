<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MiniWechatIdentity
{
    /** 核验结果仅供服务端账号流程使用，不是本站登录令牌。 */
    public function exchange(#[\SensitiveParameter] string $code): array
    {
        $appId = config('services.wechat_mini.app_id');
        $secret = config('services.wechat_mini.app_secret');
        abort_unless(is_string($appId) && filled($appId) && is_string($secret) && filled($secret), 503, '微信登录尚未配置，请稍后重试。');
        abort_if($code === '' || strlen($code) > 512 || preg_match('/\s|[\x00-\x1f\x7f]/', $code), 422, '登录凭证无效，请重新登录。');

        // 先原子占用凭证；网络失败也重新取code，不自动重试可能已经消费的凭证。
        $key = 'mini:wechat:code:'.hash('sha256', $appId.'|'.$code);
        abort_unless(Cache::add($key, true, now()->addMinutes(5)), 401, '登录凭证已使用，请重新登录。');
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->get('https://api.weixin.qq.com/sns/jscode2session', [
                    'appid' => $appId, 'secret' => $secret, 'js_code' => $code, 'grant_type' => 'authorization_code',
                ]);
        } catch (ConnectionException) {
            // 不附带原始异常，防止包含密钥和code的请求URL进入错误响应或日志。
            abort(503, '微信登录暂时无法连接，请重新登录后重试。');
        }
        abort_unless($response->status() === 200, 503, '微信登录暂时不可用，请稍后重试。');
        $payload = $response->json();
        abort_unless(is_array($payload), 503, '微信登录响应异常，请稍后重试。');
        $error = $payload['errcode'] ?? 0;
        abort_unless(is_int($error) || (is_string($error) && preg_match('/^-?\d+$/', $error)), 503, '微信登录响应异常，请稍后重试。');
        $error = (int) $error;
        if (in_array($error, [40029, 40163], true)) abort(401, '登录凭证已失效，请重新登录。');
        if ($error === 40226) abort(403, '当前微信身份暂时无法登录。');
        if ($error === 45011) abort(429, '登录操作频繁，请稍后重试。');
        abort_unless($error === 0, 503, '微信登录暂时不可用，请稍后重试。');

        $openid = $payload['openid'] ?? null;
        $sessionKey = $payload['session_key'] ?? null;
        $unionid = $payload['unionid'] ?? null;
        abort_unless(is_string($openid) && $openid !== '' && strlen($openid) <= 128
            && is_string($sessionKey) && $sessionKey !== ''
            && ($unionid === null || (is_string($unionid) && $unionid !== '' && strlen($unionid) <= 128)), 503, '微信登录响应异常，请稍后重试。');

        // 不保存或返回session_key，也不采信客户端传入的openid/unionid。
        return ['appid' => $appId, 'openid' => $openid, 'unionid' => $unionid];
    }
}
