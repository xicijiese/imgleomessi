<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = filled(trim($input['email'])) ? mb_strtolower(trim($input['email'])) : null;
        }
        if (is_string($input['phone'] ?? null)) {
            $input['phone'] = filled(trim($input['phone'])) ? trim($input['phone']) : null;
        }
        $input += ['email' => null, 'phone' => null];
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                self::allowsPhoneOnly() ? 'required_without:phone' : 'required',
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'phone' => [
                'required_without:email',
                'nullable',
                'string',
                'regex:/^1[3-9]\d{9}$/',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ], [
            'email.required' => '手机号单独注册尚未开放，请填写邮箱地址。',
            'email.required_without' => '请至少填写邮箱或手机号中的一项。',
            'email.email' => '邮箱地址格式不正确，请填写有效的邮箱地址。',
            'email.unique' => '该邮箱地址已注册，请更换邮箱或直接登录。',
            'phone.required_without' => '请至少填写邮箱或手机号中的一项。',
            'phone.regex' => '手机号码格式不正确，请填写以1开头、第二位为3至9的11位中国大陆手机号码。',
            'phone.unique' => '该手机号码已注册，请更换号码或直接登录。',
        ])->validate();

        try {
            $attributes = ['name' => $input['name'], 'email' => $input['email'], 'phone' => $input['phone'], 'password' => $input['password']];
            if (Schema::hasColumn('users', 'registration_channel')) {
                $attributes['registration_channel'] = 'web';
            }

            return User::forceCreate($attributes);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => '邮箱或手机号已被使用，请直接登录或修改后重试。']);
        }
    }

    /** 兼容代码可先部署；实际库邮箱仍非空时不提前放开手机号单独注册。 */
    public static function allowsPhoneOnly(): bool
    {
        foreach (Schema::getColumns('users') as $column) {
            if ($column['name'] === 'email') {
                return (bool) $column['nullable'];
            }
        }

        return false;
    }
}
