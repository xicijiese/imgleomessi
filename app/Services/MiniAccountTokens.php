<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class MiniAccountTokens
{
    public function issue(User $account, int $bindingId, int $expectedVersion): array
    {
        return DB::transaction(function () use ($account, $bindingId, $expectedVersion): array {
            $user = User::whereKey($account->id)->lockForUpdate()->first();
            abort_unless($user && $user->status === 'active' && ! $user->isBanned()
                && (int) $user->session_version === $expectedVersion, 401, '账号状态已变化，请重新登录。');
            $binding = DB::table('wechat_mini_bindings')->where('id', $bindingId)->where('user_id', $user->id)
                ->where('appid', config('services.wechat_mini.app_id'))->lockForUpdate()->first();
            abort_unless($binding, 401, '微信关联已失效，请重新登录。');
            $expires = now()->addDays(7);
            $token = $user->createToken('wechat-mini', ['mini:account'], $expires);
            $token->accessToken->forceFill(['mini_binding_id' => $bindingId, 'user_session_version' => $expectedVersion])->save();
            DB::table('users')->where('id', $user->id)->update(['last_login_at' => now()]);
            $history = ['user_id' => $user->id, 'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(), 'logged_in_at' => now()];
            if (\Illuminate\Support\Facades\Schema::hasColumn('user_login_histories', 'channel')) $history['channel'] = 'mini';
            \App\Models\UserLoginHistory::create($history);

            return ['token_type' => 'Bearer', 'token' => $token->plainTextToken, 'expires_at' => $expires->toIso8601String(),
                'user' => ['id' => $user->id, 'name' => $user->name]];
        });
    }
}
