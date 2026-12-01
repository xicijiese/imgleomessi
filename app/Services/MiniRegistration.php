<?php

namespace App\Services;

use App\Models\User;
use App\Rules\PasswordByteLimit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MiniRegistration
{
    public function __construct(private readonly MiniLoginChallenges $challenges, private readonly MiniAccountTokens $tokens) {}

    public function register(#[\SensitiveParameter] string $challenge, #[\SensitiveParameter] array $input): array
    {
        if (is_string($input['name'] ?? null)) $input['name'] = trim($input['name'], ' ');
        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:30', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
            'password' => ['required', 'string', Password::min(8), new PasswordByteLimit, 'confirmed'],
            'accepted' => ['required', 'accepted'],
            'agreement_ids' => ['required', 'array', 'size:2'],
            'agreement_ids.*' => ['required', 'integer', 'distinct'],
        ], ['name.required' => '请选择微信昵称或填写昵称。', 'name.string' => '昵称必须为文字。',
            'name.max' => '昵称不能超过30个字符。', 'name.not_regex' => '昵称不能包含换行或控制字符。'])->validate();
        $claims = $this->challenges->consume($challenge, 'login');
        abort_unless($claims['user_id'] === null, 409, '微信已关联本站账号，请重新登录。');
        try {
            return DB::transaction(function () use ($data, $claims): array {
                abort_if(DB::table('wechat_mini_bindings')->where('appid', $claims['appid'])->where('openid', $claims['openid'])->exists(), 409, '微信已关联本站账号，请重新登录。');
                abort_if(User::where('phone', $data['phone'])->exists(), 409, '手机号已被使用，请验证原账号后绑定。');
                $versions = DB::table('mini_agreement_versions')->where('channel', 'mini')->whereIn('type', ['terms', 'privacy'])
                    ->whereNotNull('published_at')->where('published_at', '<=', now())->orderByDesc('published_at')->orderByDesc('id')->lockForUpdate()->get()
                    ->unique('type')->values();
                abort_unless($versions->count() === 2, 503, '注册协议尚未就绪，请稍后重试。');
                $ids = array_map('intval', $data['agreement_ids']); sort($ids);
                $current = $versions->pluck('id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
                abort_unless($ids === $current, 409, '协议已更新，请重新阅读并确认。');
                foreach ($versions as $version) {
                    abort_unless(hash_equals($version->content_sha256, hash('sha256', $version->content)), 503, '注册协议暂时不可用。');
                }
                // 旧体验包未提交昵称时保留原默认值，新包要求用户主动选择或填写。
                $user = User::forceCreate(['name' => $data['name'] ?? '新球迷', 'email' => null, 'phone' => $data['phone'], 'password' => $data['password'],
                    'role' => 'user', 'status' => 'active', 'registration_channel' => 'mini']);
                $user->refresh();
                $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => $claims['appid'],
                    'openid' => $claims['openid'], 'unionid' => $claims['unionid'], 'created_at' => now(), 'updated_at' => now()]);
                foreach ($versions as $version) DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $version->id, 'accepted_at' => now(), 'source' => 'mini']);
                return $this->tokens->issue($user, $binding, (int) $user->session_version);
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, '账号信息已被使用，请重新登录或验证原账号后绑定。');
        }
    }
}
