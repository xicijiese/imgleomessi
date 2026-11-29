<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniProfileEmail
{
    private function key(int $id): string
    {
        return 'mini:profile-email:'.$id;
    }

    private function read(User $user): ?array
    {
        $value = Cache::get($this->key($user->id));
        if (! is_string($value)) {
            return null;
        }
        try {
            $data = json_decode(Crypt::decryptString($value), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        return is_array($data) && ($data['expires'] ?? 0) > now()->timestamp
            && ($data['session'] ?? -1) === (int) $user->session_version
            && ($data['old_email'] ?? null) === $user->email
            && DB::table('wechat_mini_bindings')->where('id', $data['binding'] ?? 0)->where('user_id', $user->id)->exists() ? $data : null;
    }

    public function pending(User $user): ?string
    {
        if (! config('services.wechat_mini.email_binding_enabled')) return null;
        $data = $this->read($user);
        if (! $data) {
            return null;
        }
        [$name, $domain] = explode('@', $data['email'], 2);

        return mb_substr($name, 0, 1).'***@'.$domain;
    }

    public function start(User $actor, #[\SensitiveParameter] array $input): array
    {
        abort_unless(config('services.wechat_mini.email_binding_enabled'), 503, '邮箱验证功能已预留，暂未开放。请使用现有登录方式。');
        $data = validator($input, ['email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($actor->id)],
            'current_password' => ['required', 'string', 'max:2048'], 'profile_version' => ['required', 'integer', 'min:0']])->validate();
        $local = in_array(config('mail.default'), ['log', 'array'], true);
        abort_if($local && ! app()->environment('testing'), 503, '验证邮件服务尚未配置，原邮箱保持不变。');

        return DB::transaction(function () use ($actor, $data, $local): array {
            $user = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->status === 'active' && ! $user->isBanned() && (int) $user->session_version === (int) $actor->currentAccessToken()->user_session_version, 401);
            abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409);
            abort_unless((int) $user->profile_version === (int) $data['profile_version'], 409, '资料已更新，请重新读取。');
            abort_unless(filled($user->password) && Hash::check($data['current_password'], $user->password), 422, '原账号密码不正确。');
            abort_if($user->email === $data['email'] && $user->email_verified_at, 422, '当前邮箱已经验证。');
            $token = Str::random(64);
            $value = ['hash' => hash('sha256', $token), 'email' => $data['email'], 'old_email' => $user->email,
                'binding' => $actor->currentAccessToken()->mini_binding_id, 'session' => (int) $user->session_version, 'expires' => now()->addMinutes(20)->timestamp];
            // 新申请使旧链接失效；邮箱验证之前不改账号登录标识。
            abort_unless(Cache::put($this->key($user->id), Crypt::encryptString(json_encode($value, JSON_THROW_ON_ERROR)), now()->addMinutes(20)), 503);
            $url = route('mini.email.confirm', ['user' => $user->id, 'token' => $token]);
            try {
                Mail::mailer($local ? 'array' : config('mail.default'))->raw("请打开链接并点击确认，完成球王影像邮箱验证。链接20分钟内有效。\n".$url, fn ($mail) => $mail->to($data['email'])->subject('球王影像：验证新邮箱'));
            } catch (\Throwable) {
                Cache::forget($this->key($user->id));
                abort(503, '邮件未能发送，原邮箱保持不变，请稍后重试。');
            }

            return ['pending_email' => $this->pending($user), 'delivery' => $local ? 'local' : 'sent'];
        });
    }

    public function check(int $id, #[\SensitiveParameter] string $token): array
    {
        abort_unless(config('services.wechat_mini.email_binding_enabled'), 503, '邮箱验证暂未开放。');
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/D', $token), 410, '验证链接已失效。');
        $user = User::find($id);
        abort_unless($user && $user->status === 'active' && ! $user->isBanned(), 410, '验证链接已失效。');
        $data = $this->read($user);
        abort_unless($data && hash_equals($data['hash'], hash('sha256', $token)), 410, '验证链接已失效，请在小程序重新申请。');

        return $data;
    }

    public function confirm(int $id, #[\SensitiveParameter] string $token): void
    {
        try {
            DB::transaction(function () use ($id, $token): void {
                $user = User::whereKey($id)->lockForUpdate()->firstOrFail();
                $data = $this->check($id, $token);
                abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请先在小程序确认当前协议。');
                abort_if(User::where('email', $data['email'])->whereKeyNot($id)->exists(), 422, '该邮箱已被使用，请重新申请。');
                abort_unless(Cache::forget($this->key($id)), 410, '验证链接已失效。');
                $user->forceFill(['email' => $data['email'], 'email_verified_at' => now(), 'profile_version' => (int) $user->profile_version + 1])->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => '该邮箱已被使用，请重新申请。']);
        }
    }
}
