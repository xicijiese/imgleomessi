<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class MiniLoginChallenges
{
    /** 身份必须来自MiniWechatIdentity，账号须由绑定关系解析，不接受客户端自报标识。 */
    public function issue(array $identity, string $purpose, ?User $user = null): array
    {
        abort_unless(in_array($purpose, ['login', 'bind', 'password', 'unlink'], true), 422, '验证用途无效。');
        abort_unless(is_string($identity['appid'] ?? null) && filled($identity['appid'])
            && $identity['appid'] === config('services.wechat_mini.app_id')
            && is_string($identity['openid'] ?? null) && filled($identity['openid']), 401, '微信身份无效，请重新登录。');
        $token = Str::random(64);
        $expires = now()->addMinutes(5);
        $claims = ['purpose' => $purpose, 'appid' => $identity['appid'], 'openid' => $identity['openid'],
            'unionid' => $identity['unionid'] ?? null, 'user_id' => $user?->id,
            'session_version' => $user ? (int) $user->session_version : null, 'expires_at' => $expires->timestamp];
        $stored = Cache::add($this->key($token), Crypt::encryptString(json_encode($claims, JSON_THROW_ON_ERROR)), $expires);
        abort_unless($stored, 503, '暂时无法创建验证，请重新登录。');

        return ['challenge' => $token, 'expires_in' => 300];
    }

    /** 原子消费成功也不代表登录成功；调用方仍须在账号事务内重新核对绑定和版本。 */
    public function consume(#[\SensitiveParameter] string $token, string $purpose): array
    {
        abort_unless(preg_match('/\A[A-Za-z0-9]{64}\z/D', $token), 401, '验证已失效，请重新登录。');
        $key = $this->key($token);
        $lock = Cache::lock($key.':consume', 10);
        abort_unless($lock->get(), 409, '验证正在处理，请勿重复提交。');
        try {
            $encrypted = Cache::get($key);
            abort_unless(is_string($encrypted), 401, '验证已失效，请重新登录。');
            // 先消费再做业务校验，失败事务也必须重新取得身份，不能复用旧挑战。
            abort_unless(Cache::forget($key), 503, '暂时无法完成验证，请重新登录。');
        } finally {
            $lock->release();
        }
        try {
            $claims = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(401, '验证已失效，请重新登录。');
        }
        abort_unless(is_array($claims) && ($claims['purpose'] ?? null) === $purpose
            && ($claims['appid'] ?? null) === config('services.wechat_mini.app_id')
            && ($claims['expires_at'] ?? 0) > now()->timestamp, 401, '验证已失效，请重新登录。');
        if ($claims['user_id'] !== null) {
            $user = User::find($claims['user_id']);
            abort_unless($user && $user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === $claims['session_version'], 401, '账号状态已变化，请重新登录。');
        }

        return $claims;
    }

    private function key(string $token): string
    {
        return 'mini:challenge:'.hash('sha256', $token);
    }
}
