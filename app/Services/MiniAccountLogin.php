<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class MiniAccountLogin
{
    public function __construct(private readonly MiniWechatIdentity $wechat, private readonly MiniLoginChallenges $challenges,
        private readonly MiniAccountTokens $tokens) {}

    public function begin(#[\SensitiveParameter] string $code, array $input = []): array
    {
        $identity = $this->wechat->exchange($code);
        $binding = DB::table('wechat_mini_bindings')->where('appid', $identity['appid'])->where('openid', $identity['openid'])->first();
        if (! $binding) {
            return ['state' => 'complete_profile'] + $this->challenges->issue($identity, 'login');
        }
        $user = User::find($binding->user_id);
        abort_unless($user, 401, '微信关联已失效，请重新登录。');

        return DB::transaction(function () use ($user, $binding, $input): array {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();
            abort_unless($locked, 401, '账号状态已变化，请重新登录。');
            app(MiniAgreements::class)->recordConsent($locked, $input);

            return ['state' => 'authenticated'] + $this->tokens->issue($locked, $binding->id, (int) $locked->session_version);
        });
    }

    public function bind(#[\SensitiveParameter] string $challenge, #[\SensitiveParameter] array $input): array
    {
        $data = Validator::make($input, ['identifier' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:2048']])->validate();
        $data += array_intersect_key($input, array_flip(['accepted', 'agreement_ids']));
        $identifier = trim($data['identifier']);
        $isEmail = str_contains($identifier, '@');
        Validator::make(['identifier' => $identifier], ['identifier' => $isEmail ? ['email'] : ['regex:/^1[3-9]\d{9}$/']])->validate();
        $claims = $this->challenges->consume($challenge, 'login');
        abort_unless($claims['user_id'] === null, 409, '微信已有关联，请重新登录。');
        try {
            return DB::transaction(function () use ($data, $claims, $identifier, $isEmail): array {
                $query = User::query();
                if ($isEmail) {
                    $query->whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)]);
                } else {
                    $query->where('phone', $identifier);
                }
                $user = $query->lockForUpdate()->first();
                abort_unless($user && Hash::check($data['password'], $user->password), 401, '账号或密码不正确，请重新验证。');
                abort_unless($user->status === 'active' && ! $user->isBanned(), 403, '当前账号暂时无法登录。');
                $conflict = DB::table('wechat_mini_bindings')->where('appid', $claims['appid'])->where(function ($query) use ($claims, $user): void {
                    $query->where('openid', $claims['openid'])->orWhere('user_id', $user->id);
                })->lockForUpdate()->exists();
                abort_if($conflict, 409, '微信或本站账号已有关联，请重新登录或联系管理员。');
                app(MiniAgreements::class)->recordConsent($user, $data);
                $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => $claims['appid'],
                    'openid' => $claims['openid'], 'unionid' => $claims['unionid'], 'created_at' => now(), 'updated_at' => now()]);

                return ['state' => 'authenticated'] + $this->tokens->issue($user, $binding, (int) $user->session_version);
            });
        } catch (QueryException $error) {
            if (in_array($error->getCode(), ['23000', '23505', '40001'], true)) {
                abort(409, '账号关联发生冲突，请重新登录。');
            }
            throw $error;
        }
    }
}
