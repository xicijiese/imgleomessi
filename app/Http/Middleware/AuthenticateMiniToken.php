<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class AuthenticateMiniToken
{
    public function handle(Request $request, Closure $next)
    {
        $bearer = $request->bearerToken();
        abort_unless(is_string($bearer) && strlen($bearer) <= 4096 && str_contains($bearer, '|'), 401, '请重新登录。');
        $token = PersonalAccessToken::findToken($bearer);
        abort_unless($token && $token->tokenable_type === (new User)->getMorphClass()
            && in_array('mini:account', $token->abilities ?? [], true) && $token->mini_binding_id
            && $token->expires_at && $token->expires_at->isFuture(), 401, '登录已失效，请重新登录。');
        $user = User::find($token->tokenable_id);
        abort_unless($user && $user->status === 'active' && ! $user->isBanned()
            && (int) $user->session_version === (int) $token->user_session_version, 401, '登录已失效，请重新登录。');
        abort_unless(DB::table('wechat_mini_bindings')->where('id', $token->mini_binding_id)->where('user_id', $user->id)
            ->where('appid', config('services.wechat_mini.app_id'))->exists(), 401, '微信关联已失效，请重新登录。');
        $user->withAccessToken($token);
        $request->setUserResolver(fn () => $user);
        $token->forceFill(['last_used_at' => now()])->save();

        return $next($request);
    }
}
