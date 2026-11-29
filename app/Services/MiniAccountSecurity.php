<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MiniAccountSecurity
{
    public function summary(User $user): array
    {
        $email = $user->email ? explode('@', $user->email, 2) : [];
        return ['linked' => true, 'phone' => $user->phone ? substr($user->phone, 0, 3).'****'.substr($user->phone, -4) : '',
            'phone_verified' => $user->phone_verified_at !== null,
            'email' => count($email) === 2 ? mb_substr($email[0], 0, 1).'***@'.$email[1] : '',
            'email_verified' => $user->email && $user->email_verified_at !== null,
            'has_password' => filled($user->password), 'can_unlink' => $this->hasBackup($user)];
    }

    public function verify(User $user, #[\SensitiveParameter] string $code, string $purpose): array
    {
        abort_unless(in_array($purpose, ['password', 'unlink'], true), 422);
        $identity = app(MiniWechatIdentity::class)->exchange($code);
        return DB::transaction(function () use ($user, $identity, $purpose): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->binding($locked, $identity, (int) $user->session_version);
            return app(MiniLoginChallenges::class)->issue($identity, $purpose, $locked);
        });
    }

    public function password(User $user, #[\SensitiveParameter] array $input): void
    {
        $data = Validator::make($input, ['challenge' => ['required', 'string', 'size:64'], 'mode' => ['required', Rule::in(['change', 'reset'])],
            'password' => ['required', 'string', \Illuminate\Validation\Rules\Password::defaults(), new \App\Rules\PasswordByteLimit, 'confirmed'],
            'confirmed' => ['required', 'accepted']])->validate();
        $claims = app(MiniLoginChallenges::class)->consume($data['challenge'], 'password');
        DB::transaction(function () use ($user, $data, $claims): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->binding($locked, $claims, (int) $claims['session_version']);
            abort_unless((int) $claims['user_id'] === (int) $locked->id && (int) $user->session_version === (int) $locked->session_version, 401);
            abort_unless(app(MiniAgreements::class)->hasCurrentConsent($locked), 409, '请先重新登录并确认当前协议。');
            abort_if(Hash::check($data['password'], $locked->password), 422, '新密码不能与原密码相同。');
            app(AccountCredentials::class)->change($locked, $data['password']);
            $this->audit($locked, 'mini.password.changed');
        });
    }

    public function unlink(User $user, #[\SensitiveParameter] array $input): void
    {
        $data = Validator::make($input, ['challenge' => ['required', 'string', 'size:64'],
            'current_password' => ['required', 'string', 'max:2048'], 'confirmed' => ['required', 'accepted']])->validate();
        $claims = app(MiniLoginChallenges::class)->consume($data['challenge'], 'unlink');
        DB::transaction(function () use ($user, $claims, $data): void {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $binding = $this->binding($locked, $claims, (int) $claims['session_version']);
            abort_unless((int) $claims['user_id'] === (int) $locked->id && (int) $user->session_version === (int) $locked->session_version, 401);
            abort_unless($this->hasBackup($locked), 409, '请先在个人资料中完成可靠邮箱验证并设置密码，再解除关联。');
            abort_unless(Hash::check($data['current_password'], $locked->password), 422, '原密码不正确。');
            DB::table('personal_access_tokens')->where('mini_binding_id', $binding->id)->delete();
            DB::table('wechat_mini_bindings')->where('id', $binding->id)->delete();
            $this->audit($locked, 'mini.wechat.unlinked');
        });
    }

    private function hasBackup(User $user): bool
    {
        return filled($user->email) && $user->email_verified_at !== null && filled($user->password);
    }

    private function audit(User $user, string $action): void
    {
        \App\Models\AdminAuditLog::create(['actor_user_id' => $user->id, 'target_user_id' => $user->id, 'action' => $action,
            'after_state' => ['channel' => 'mini', 'session_version' => (int) $user->fresh()->session_version],
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent()]);
    }

    private function binding(User $user, array $identity, int $version): object
    {
        abort_unless($user->status === 'active' && ! $user->isBanned() && (int) $user->session_version === $version, 401);
        $binding = DB::table('wechat_mini_bindings')->where('user_id', $user->id)->where('appid', $identity['appid'])
            ->where('openid', $identity['openid'])->lockForUpdate()->first();
        abort_unless($binding, 401, '请使用当前账号已关联的微信重新验证。');
        return $binding;
    }
}
