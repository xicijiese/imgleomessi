<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\MiniAgreements;
use App\Services\MiniAvatarSafety;
use App\Services\MiniProfileEmail;
use App\Services\UserAvatarService;
use App\Services\UserProfileUpdates;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniProfileController extends Controller
{
    public function show(Request $request)
    {
        abort_unless(Schema::hasColumn('users', 'profile_version'), 503, '资料服务尚未就绪。');
        $user = $request->user()->fresh();
        abort_unless(app(MiniAgreements::class)->hasCurrentConsent($user), 409, '请重新登录并确认当前协议。');

        return response()->json(['data' => $this->payload($user)])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, UserProfileUpdates $profiles)
    {
        try {
            $data = $request->validate([
            'profile_version' => ['required', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:255'],
            'profile_bio' => ['nullable', 'string', 'max:240'],
            'profile_public' => ['required', 'boolean'],
            'remove_avatar' => ['sometimes', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=2048,max_height=2048'],
            ], [
                'name.required' => '昵称不能为空，请填写昵称后保存。',
                'name.string' => '昵称格式无效，请重新填写。', 'name.max' => '昵称不能超过255个字符。',
                'profile_bio.string' => '简介格式无效，请重新填写。', 'profile_bio.max' => '简介不能超过240个字符。',
                'profile_public.required' => '公开设置缺失，请重新打开资料页。', 'profile_public.boolean' => '公开设置格式无效，请重新打开资料页。',
                'profile_version.required' => '资料版本缺失，请重新读取资料后保存。', 'profile_version.integer' => '资料版本无效，请重新读取资料后保存。',
                'profile_version.min' => '资料版本无效，请重新读取资料后保存。', 'remove_avatar.boolean' => '头像设置格式无效，请重新打开资料页。',
                'avatar.uploaded' => '头像未完整上传，请选择较小图片后重试。',
                'avatar.image' => '头像文件无法识别，请选择JPG、PNG或WebP图片。',
                'avatar.mimes' => '头像格式不支持，请选择JPG、PNG或WebP图片。',
                'avatar.max' => '头像文件不能超过2MB，请选择较小图片。',
                'avatar.dimensions' => '头像宽和高均须为64—2048像素，请调整图片尺寸后重试。',
            ]);
        } catch (ValidationException $error) {
            if ($request->is('api/mini/v1/auth/profile/avatar')) {
                // 只记录失败字段和规则，不记录图片、资料内容、账号凭据或请求头。
                \Illuminate\Support\Facades\Log::warning('mini.avatar.validation_failed', [
                    'rules' => collect($error->validator->failed())->map(fn ($rules) => array_keys($rules))->all(),
                ]);
            }
            throw $error;
        }
        if ($request->hasFile('avatar')) {
            abort_if($data['remove_avatar'] ?? false, 422);
            abort_unless((int) $request->user()->fresh()->profile_version === (int) $data['profile_version'], 409);
            app(MiniAvatarSafety::class)->inspect($request->file('avatar'));
        }
        $user = $profiles->update($request->user(), (int) $data['profile_version'], function (User $user) use ($data): void {
            // 联系方式、头像、权限与安全标识不属于这个公开资料保存接口。
            $user->fill(['name' => $data['name'], 'profile_bio' => $data['profile_bio'] ?? null,
                'profile_public' => (bool) $data['profile_public']]);
            if (isset($data['avatar'])) {
                app(UserAvatarService::class)->replace($user, $data['avatar']);
            } elseif ($data['remove_avatar'] ?? false) {
                app(UserAvatarService::class)->remove($user);
            }
        }, true);

        return response()->json(['data' => $this->payload($user)])->header('Cache-Control', 'no-store');
    }

    private function payload(User $user): array
    {
        return ['name' => $user->name, 'avatar' => url($user->avatar), 'has_avatar' => filled($user->avatar_url), 'profile_bio' => $user->profile_bio,
            'profile_public' => (bool) $user->profile_public, 'profile_version' => (int) $user->profile_version,
            'phone' => $user->phone, 'email' => $user->email,
            'pending_email' => app(MiniProfileEmail::class)->pending($user),
            'email_binding_enabled' => (bool) config('services.wechat_mini.email_binding_enabled'),
            'phone_verified' => $user->phone_verified_at !== null, 'email_verified' => $user->email_verified_at !== null];
    }

    public function email(Request $request, MiniProfileEmail $emails)
    {
        return response()->json(['data' => $emails->start($request->user(), $request->all())])->header('Cache-Control', 'no-store');
    }

    public function phone(Request $request, UserProfileUpdates $profiles)
    {
        $data = $request->validate([
            'profile_version' => ['required', 'integer', 'min:0'],
            'current_password' => ['required', 'string', 'max:2048'],
            'phone' => ['required', 'string', 'regex:/^1[3-9]\d{9}$/', Rule::unique(User::class)->ignore($request->user()->id)],
        ]);
        try {
            $user = $profiles->update($request->user(), (int) $data['profile_version'], function (User $user) use ($data, $request): void {
                abort_unless(filled($user->password) && Hash::check($data['current_password'], $user->password), 422, '原账号密码不正确。');
                if ($user->phone === $data['phone']) {
                    return;
                }
                $user->forceFill(['phone' => $data['phone'], 'phone_verified_at' => null, 'phone_verification_source' => null]);
                AdminAuditLog::create(['actor_user_id' => $user->id, 'target_user_id' => $user->id,
                    'action' => 'mini.profile.phone.changed', 'after_state' => ['channel' => 'mini'],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);
            }, true);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['phone' => '该手机号已被使用，请更换号码。']);
        }

        return response()->json(['data' => $this->payload($user)])->header('Cache-Control', 'no-store');
    }
}
