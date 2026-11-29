<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'profile_version' => app(\App\Services\UserProfileUpdates::class)->versionRules(),
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                Rule::requiredIf(fn (): bool => filled($this->user()->email)),
                'nullable',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'phone' => [
                Rule::requiredIf(fn (): bool => blank($this->user()->email) && blank($this->input('email'))),
                'nullable',
                'string',
                'regex:/^1[3-9]\d{9}$/',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=2048,max_height=2048'],
            'remove_avatar' => ['sometimes', 'boolean'],
        ];
    }
}
