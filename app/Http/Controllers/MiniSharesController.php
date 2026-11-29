<?php

namespace App\Http\Controllers;

use App\Http\Middleware\AuthenticateMiniToken;
use App\Jobs\GenerateMiniSharePoster;
use App\Models\ShareLink;
use App\Services\MiniShares;
use App\Services\QueueWorkerStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MiniSharesController extends Controller
{
    public function startVisit(Request $request, \App\Services\MiniShareVisits $visits)
    {
        $input = $request->validate(['code' => 'required|string|size:24', 'device' => 'required|uuid']);
        return $this->owner($request, fn () => response()->json(['data' => $visits->start($input['code'], $input['device'], $request->user())])->header('Cache-Control', 'private, no-store'));
    }

    public function tickVisit(Request $request, string $visit, \App\Services\MiniShareVisits $visits)
    {
        $input = $request->validate(['device' => 'required|uuid', 'receipt' => 'required|string|size:48', 'visible' => 'required|boolean']);
        return $this->owner($request, fn () => response()->json(['data' => $visits->tick($visit, $input['device'], $input['receipt'], $input['visible'], $request->user())])->header('Cache-Control', 'private, no-store'));
    }

    private function owner(Request $request, \Closure $next)
    {
        if ($request->bearerToken()) {
            abort_unless(config('services.wechat_mini.auth_enabled'), 503);
            return app(AuthenticateMiniToken::class)->handle($request, $next);
        }
        // 网站会话不能赋予小程序账号权限。
        $request->setUserResolver(fn () => null);
        return $next($request);
    }

    public function create(Request $request, MiniShares $shares)
    {
        $input = $request->validate(['type' => ['required', Rule::in(['home', 'photo', 'album', 'topic'])], 'key' => 'required|string|max:180']);
        return $this->owner($request, fn () => response()->json(['data' => $shares->create($request->user(), $input['type'], $input['key'])])->header('Cache-Control', 'private, no-store'));
    }

    public function resolve(string $code, MiniShares $shares)
    {
        $link = $shares->link($code); $target = $shares->available($link);
        return response()->json(['data' => ['type' => $link->target_type, 'key' => $link->target_key, 'path' => $target['path']]])->header('Cache-Control', 'no-store');
    }

    public function cover(string $code, MiniShares $shares)
    {
        $material = $shares->available($shares->link($code)); $bytes = $shares->coverBytes($material);
        abort_unless($bytes && function_exists('imagecreatefromstring'), 404);
        $source = imagecreatefromstring($bytes); abort_unless($source, 404);
        $canvas = imagecreatetruecolor(500, 400);
        $scale = max(500 / imagesx($source), 400 / imagesy($source)); $sw = 500 / $scale; $sh = 400 / $scale;
        imagecopyresampled($canvas, $source, 0, 0, (int) ((imagesx($source) - $sw) * $material['x'] / 100),
            (int) ((imagesy($source) - $sh) * $material['y'] / 100), 500, 400, (int) $sw, (int) $sh);
        ob_start(); imagepng($canvas); $png = ob_get_clean(); imagedestroy($canvas); imagedestroy($source);
        return response($png)->header('Content-Type', 'image/png')->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    public function poster(Request $request, string $code, MiniShares $shares)
    {
        $input = $request->validate(['theme' => ['required', Rule::in(['light', 'dark'])]]);
        return $this->owner($request, function () use ($request, $code, $shares, $input) {
            $link = $shares->link($code); $shares->authorizePoster($link, (string) $request->header('X-Mini-Poster-Token'), $request->user());
            $target = $shares->available($link); $fingerprint = GenerateMiniSharePoster::fingerprint($link, $target, $input['theme']);
            if ($request->isMethod('post')) {
                abort_unless($this->ready($link, $fingerprint) || app(QueueWorkerStatus::class)->available(), 503, '海报生成服务暂不可用，请稍后重试。');
                DB::transaction(function () use ($link, $fingerprint, $input, $shares): void {
                    $locked = ShareLink::whereKey($link->id)->lockForUpdate()->firstOrFail();
                    if ($this->ready($locked, $fingerprint)) return;
                    if ($locked->poster_status === 'pending' && $locked->poster_fingerprint === $fingerprint && $locked->poster_requested_at?->gt(now()->subMinutes(3))) return;
                    $locked->update(['poster_status' => 'pending', 'poster_fingerprint' => $fingerprint, 'poster_requested_at' => now(), 'poster_error' => null]);
                    GenerateMiniSharePoster::dispatch($link->id, $fingerprint, $input['theme'], $shares->scope())
                        ->onConnection(app(QueueWorkerStatus::class)->connection())->afterCommit();
                });
            }
            $link->refresh(); $ready = $this->ready($link, $fingerprint);
            $status = $ready ? 'ready' : ($link->poster_fingerprint !== $fingerprint || $link->poster_requested_at?->lt(now()->subMinutes(30)) ? 'expired' : $link->poster_status);
            if ($status === 'pending' && $link->poster_requested_at?->lt(now()->subMinutes(3))) $status = 'failed';
            return response()->json(['data' => ['status' => $status, 'title' => $target['title'], 'path' => $target['path'],
                'image_path' => $ready ? '/api/mini/v1/shares/'.$code.'/poster/image?theme='.$input['theme'] : null]])->header('Cache-Control', 'private, no-store');
        });
    }

    private function ready(ShareLink $link, string $fingerprint): bool
    {
        return $link->poster_status === 'ready' && $link->poster_fingerprint === $fingerprint
            && $link->poster_requested_at?->gt(now()->subMinutes(30)) && $link->poster_path
            && str_starts_with($link->poster_path, 'mini/sharing/'.app(MiniShares::class)->scope().'/'.$link->code.'/')
            && Storage::disk('local')->exists($link->poster_path);
    }

    public function image(Request $request, string $code, MiniShares $shares)
    {
        $input = $request->validate(['theme' => ['required', Rule::in(['light', 'dark'])]]);
        return $this->owner($request, function () use ($request, $code, $shares, $input) {
            $link = $shares->link($code); $shares->authorizePoster($link, (string) $request->header('X-Mini-Poster-Token'), $request->user());
            $fingerprint = GenerateMiniSharePoster::fingerprint($link, $shares->available($link), $input['theme']);
            abort_unless($this->ready($link, $fingerprint), 410, '海报已过期，请重新生成。');
            return response()->file(Storage::disk('local')->path($link->poster_path), ['Content-Type' => 'image/png', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'])->setPrivate();
        });
    }
}
