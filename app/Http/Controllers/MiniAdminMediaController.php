<?php

namespace App\Http\Controllers;

use App\Services\PhotoStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MiniAdminMediaController extends Controller
{
    public function __invoke(Request $request, string $kind, string $filename, PhotoStorage $storage): StreamedResponse
    {
        abort_unless($request->user()?->isAdministrator(), 403);
        $key = 'settings/mini-'.$kind.'/'.$filename;
        $disk = $storage->diskForKey($key);
        abort_unless($disk->exists($key), 404);

        // 上传控件通过本站会话读取已保存图片，避免CDN跨域fetch失败后持续加载。
        return $disk->response($key, $filename, ['Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }
}
