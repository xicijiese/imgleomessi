<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserProfileUpdates
{
    public function versionRules(): array
    {
        return [Schema::hasColumn('users', 'profile_version') ? 'required' : 'nullable', 'integer', 'min:0'];
    }

    public function update(User $actor, ?int $version, Closure $change, bool $mini = false): User
    {
        $oldAvatar = null;
        $newAvatar = null;
        try {
            $user = DB::transaction(function () use ($actor, $version, $change, $mini, &$oldAvatar, &$newAvatar): User {
                $ready = Schema::hasColumn('users', 'profile_version');
                abort_if($mini && ! $ready, 503, '资料服务尚未就绪。');
                $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                if ($mini) {
                    abort_unless($user->status === 'active' && ! $user->isBanned()
                        && (int) $user->session_version === (int) $actor->currentAccessToken()->user_session_version, 401);
                    abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');
                }
                abort_if($ready && ($version === null || $version !== (int) $user->profile_version), 409,
                    '资料已在另一端更新，请刷新页面后重新修改，当前修改未覆盖已保存资料。');
                $oldAvatar = $user->avatar_url;
                $change($user);
                $newAvatar = $user->avatar_url;
                if ($ready) {
                    $user->forceFill(['profile_version' => (int) $user->profile_version + 1]);
                }
                $user->save();

                return $user;
            });
        } catch (\Throwable $error) {
            if ($newAvatar && $newAvatar !== $oldAvatar && str_starts_with($newAvatar, 'avatars/'.$actor->id.'/')
                && User::find($actor->id)?->avatar_url !== $newAvatar) {
                rescue(fn () => app(PhotoStorage::class)->diskForKey($newAvatar)->delete($newAvatar));
            }
            throw $error;
        }
        $actor->setRawAttributes($user->getAttributes(), true);

        return $user;
    }
}
