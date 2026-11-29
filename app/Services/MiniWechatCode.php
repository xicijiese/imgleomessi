<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MiniWechatCode
{
    public function image(string $code): string
    {
        try { return $this->fetch($code); }
        catch (\Throwable) { throw new RuntimeException('小程序码服务暂不可用，请稍后重试。'); }
    }

    private function fetch(string $code): string
    {
        $shares = app(MiniShares::class);
        $shares->available($shares->link($code));
        $appid = config('services.wechat_mini.app_id'); $secret = config('services.wechat_mini.app_secret');
        if (! $appid || ! $secret) throw new RuntimeException('小程序码服务配置尚未就绪。');
        $cacheKey = 'mini-code-token:'.hash('sha256', $appid.'|'.$secret);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = Cache::remember($cacheKey, 6000, function () use ($appid, $secret): string {
                $data = Http::connectTimeout(5)->timeout(15)->get('https://api.weixin.qq.com/cgi-bin/token',
                    ['grant_type' => 'client_credential', 'appid' => $appid, 'secret' => $secret])->json();
                if (! is_array($data) || ! is_string($data['access_token'] ?? null) || strlen($data['access_token']) < 10) throw new RuntimeException('无法获取小程序码服务凭证。');
                return $data['access_token'];
            });
            $response = Http::connectTimeout(5)->timeout(20)->post('https://api.weixin.qq.com/wxa/getwxacodeunlimit?access_token='.rawurlencode($token),
                ['scene' => 's='.$code, 'page' => 'pages/home/index', 'env_version' => $shares->environment(),
                    'check_path' => $shares->environment() === 'release', 'width' => 280, 'is_hyaline' => false]);
            $error = $response->json('errcode');
            if ($attempt === 0 && in_array($error, [40001, 40014, 42001], true)) { Cache::forget($cacheKey); continue; }
            $bytes = $response->body();
            $size = @getimagesizefromstring($bytes);
            if (! $response->successful() || $error || strlen($bytes) > 2 * 1024 * 1024 || ! $size || $size[0] * $size[1] > 1048576) throw new RuntimeException('小程序码生成失败，请稍后重试。');
            return $bytes;
        }
        throw new RuntimeException('小程序码服务暂不可用。');
    }
}
