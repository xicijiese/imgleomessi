<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class MiniAuthEnabled
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('services.wechat_mini.auth_enabled') === true, 503, '小程序账号服务尚未开放。');
        foreach (['wechat_mini_bindings', 'personal_access_tokens', 'mini_agreement_versions', 'mini_agreement_consents'] as $table) {
            abort_unless(Schema::hasTable($table), 503, '小程序账号服务尚未就绪。');
        }

        return $next($request);
    }
}
