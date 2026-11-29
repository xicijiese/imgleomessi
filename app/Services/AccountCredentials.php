<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AccountCredentials
{
    public function change(User $account, #[\SensitiveParameter] string $password): void
    {
        Validator::make(['password' => $password], ['password' => ['required', 'string', Password::defaults(), new \App\Rules\PasswordByteLimit]])->validate();
        DB::transaction(function () use ($account, $password): void {
            $locked = User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals((string) $locked->password, (string) $account->password)
                && max(1, (int) $locked->session_version) === max(1, (int) $account->session_version), 409, '账号凭据已变化，请重新验证。');
            $locked->forceFill(['password' => $password]);
            $this->invalidate($locked);
        });
    }

    public function revoke(User $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->invalidate($locked);
        });
    }

    private function invalidate(User $locked): void
    {
        $locked->forceFill(['session_version' => max(1, (int) $locked->session_version) + 1,
            'remember_token' => Str::random(60)])->save();
        // 旧部署尚无小程序表时，网站改密仍可正常完成。
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')->where('tokenable_type', $locked->getMorphClass())->where('tokenable_id', $locked->id)->delete();
        }
        $table = config('session.table', 'sessions');
        if (Schema::hasTable($table)) DB::table($table)->where('user_id', $locked->id)->delete();
    }
}
