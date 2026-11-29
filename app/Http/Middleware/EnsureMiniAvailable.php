<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureMiniAvailable
{
    public function handle(Request $request, Closure $next)
    {
        if (in_array($request->path(), ['api/mini/v1/runtime', 'api/mini/v1/auth/logout', 'api/mini/v1/auth/agreements', 'api/mini/v1/auth/site-info'], true)) return $next($request);
        $config = app(\App\Services\MiniRuntimeSettings::class)->published();
        if ($config['maintenance']) return response()->json(['code'=>'MINI_MAINTENANCE', 'message'=>$config['message']], 503)->header('Cache-Control', 'no-store')->header('Retry-After', '60');
        return $next($request);
    }
}
