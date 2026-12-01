<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Qcloud\Cos\Client;

class MiniAvatarSafety
{
    public function inspect(UploadedFile $file): void
    {
        $dedicated = config('services.wechat_mini.avatar_safety', []);
        $c = ($dedicated['enabled'] ?? false)
            ? array_merge($dedicated, ['datawanxiang_enabled' => true])
            : app(StorageSettings::class)->credentials();
        abort_unless($c['datawanxiang_enabled'] && filled($c['secret_id']) && filled($c['secret_key']) && filled($c['bucket']) && filled($c['region']), 503, '头像内容检查服务尚未就绪，原头像保持不变。');
        try {
            $client = new Client(['region' => $c['region'], 'scheme' => 'https', 'timeout' => 12, 'connect_timeout' => 3,
                'credentials' => ['secretId' => $c['secret_id'], 'secretKey' => $c['secret_key']]]);
            $result = $client->detectImages(['Bucket' => $c['bucket'], 'Inputs' => [['Content' => base64_encode($file->getContent())]], 'Conf' => ['Async' => 0]]);
            $rows = $result['JobsDetail'] ?? [];
        } catch (\Throwable) {
            abort(503, '头像内容检查暂不可用，原头像保持不变。');
        }
        abort_unless(is_array($rows) && count($rows) === 1 && ($rows[0]['State'] ?? '') === 'Success'
            && ! isset($rows[0]['Code']) && isset($rows[0]['Result']), 503, '头像检查结果未确认，请稍后重试。');
        if (! in_array($rows[0]['Result'], [0, '0'], true)) {
            \Illuminate\Support\Facades\Log::warning('mini.avatar.content_rejected', ['result' => in_array($rows[0]['Result'], [1, 2, '1', '2'], true) ? (int) $rows[0]['Result'] : 'invalid']);
            abort(422, '图片未通过内容检查，请选择其他头像。');
        }
    }
}
