<?php

namespace App\Jobs;

use App\Models\ShareLink;
use App\Services\MiniShares;
use App\Services\MiniWechatCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class GenerateMiniSharePoster implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 90;

    public function __construct(public int $linkId, public string $fingerprint, public string $theme, public string $scope) {}

    public function middleware(): array { return [(new WithoutOverlapping('mini-poster:'.$this->scope.':'.$this->linkId))->expireAfter(120)->releaseAfter(10)]; }

    public static function fingerprint(ShareLink $link, array $target, string $theme): string
    {
        return hash('sha256', json_encode(['mini-poster-v1', app(MiniShares::class)->scope(), $link->code, $target, $theme], JSON_UNESCAPED_UNICODE));
    }

    public function handle(MiniShares $shares, MiniWechatCode $codes): void
    {
        if (! hash_equals($shares->scope(), $this->scope)) return;
        $link = ShareLink::findOrFail($this->linkId); $target = $shares->available($link);
        if ($link->poster_fingerprint !== $this->fingerprint || self::fingerprint($link, $target, $this->theme) !== $this->fingerprint) return;
        $font = collect([config('sharing.poster_font'), 'C:/Windows/Fonts/msyh.ttc', '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc', '/usr/share/fonts/truetype/wqy/wqy-zenhei.ttc'])->first(fn ($path) => $path && is_file($path));
        if (! $font || ! function_exists('imagettftext')) throw new RuntimeException('海报所需字体或绘图组件尚未就绪。');
        $code = imagecreatefromstring($codes->image($link->code));
        $canvas = imagecreatetruecolor(900, 1240);
        $dark = $this->theme === 'dark';
        $background = imagecolorallocate($canvas, ...($dark ? [23, 23, 23] : [255, 253, 247]));
        $ink = imagecolorallocate($canvas, ...($dark ? [255, 244, 204] : [36, 28, 0]));
        $muted = imagecolorallocate($canvas, ...($dark ? [255, 222, 102] : [102, 80, 0]));
        imagefill($canvas, 0, 0, $background);
        imagettftext($canvas, 25, 0, 40, 65, $ink, $font, '球王影像');
        imagettftext($canvas, 16, 0, 720, 65, $muted, $font, '影像档案');
        if ($bytes = $shares->coverBytes($target)) {
            $image = imagecreatefromstring($bytes);
            if (! $image) throw new RuntimeException('海报封面暂不可用。');
            $scale = max(820 / imagesx($image), 650 / imagesy($image));
            $sw = 820 / $scale; $sh = 650 / $scale;
            $sx = (imagesx($image) - $sw) * $target['x'] / 100; $sy = (imagesy($image) - $sh) * $target['y'] / 100;
            imagecopyresampled($canvas, $image, 40, 100, (int) $sx, (int) $sy, 820, 650, (int) $sw, (int) $sh);
            imagedestroy($image);
        }
        foreach (mb_str_split(mb_strimwidth($target['title'], 0, 100, '…'), 21) as $i => $line) {
            if ($i >= 3) break;
            imagettftext($canvas, 26, 0, 40, 812 + $i * 44, $ink, $font, $line);
        }
        imagettftext($canvas, 16, 0, 40, 975, $muted, $font, mb_strimwidth($target['description'], 0, 60, '…'));
        imagettftext($canvas, 24, 0, 40, 1080, $ink, $font, '扫码查看影像档案');
        imagecopyresampled($canvas, $code, 640, 1000, 0, 0, 220, 220, imagesx($code), imagesy($code));
        imagedestroy($code);
        ob_start(); imagepng($canvas); $png = ob_get_clean(); imagedestroy($canvas);
        $fresh = $link->fresh(); $current = $shares->available($fresh);
        if (self::fingerprint($fresh, $current, $this->theme) !== $this->fingerprint) return;
        $path = 'mini/sharing/'.$this->scope.'/'.$link->code.'/'.$this->fingerprint.'.png';
        if (! Storage::disk('local')->put($path, $png)) throw new RuntimeException('海报生成失败。');
        $updated = ShareLink::whereKey($link->id)->where('poster_fingerprint', $this->fingerprint)
            ->update(['poster_path' => $path, 'poster_status' => 'ready', 'poster_error' => null]);
        if (! $updated) Storage::disk('local')->delete($path);
        elseif ($link->poster_path && $link->poster_path !== $path && str_starts_with($link->poster_path, 'mini/sharing/'.$this->scope.'/')) Storage::disk('local')->delete($link->poster_path);
    }

    public function failed(?Throwable $error): void
    {
        // 不把含第三方请求上下文的异常或微信凭证写入用户可见记录。
        ShareLink::whereKey($this->linkId)->where('channel', 'mini_friend')->where('poster_fingerprint', $this->fingerprint)
            ->update(['poster_status' => 'failed', 'poster_error' => '海报未能生成，请稍后重试。']);
    }
}
