<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MiniBannerMedia
{
    public function upload(User $actor, UploadedFile $file): string
    {
        return $this->store($actor, $file, false);
    }

    public function uploadIcon(User $actor, UploadedFile $file): string
    {
        return $this->store($actor, $file, true);
    }

    private function store(User $actor, UploadedFile $file, bool $icon): string
    {
        abort_unless(User::find($actor->id)?->isAdministrator(), 403);
        Validator::make(['image' => $file], ['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=4096,max_height=4096']], [
            'image.required' => '请选择图片。', 'image.file' => '上传文件无效，请重新选择。', 'image.image' => '无法读取图片，请使用JPG、PNG或WebP。',
            'image.mimes' => '仅支持JPG、PNG和WebP图片。', 'image.max' => '图片不能超过5MB。', 'image.dimensions' => '图片宽和高均不能超过4096像素。',
        ])->validate();
        $source = @imagecreatefromstring($file->get());
        if (! $source) throw ValidationException::withMessages(['image' => '无法读取图片，请重新选择。']);
        $ratio = min(1, 2048 / max(imagesx($source), imagesy($source)));
        $image = imagecreatetruecolor($icon ? 512 : max(1, (int) (imagesx($source) * $ratio)), $icon ? 512 : max(1, (int) (imagesy($source) * $ratio)));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $side = min(imagesx($source), imagesy($source));
        imagecopyresampled($image, $source, 0, 0, $icon ? (int) ((imagesx($source) - $side) / 2) : 0, $icon ? (int) ((imagesy($source) - $side) / 2) : 0,
            imagesx($image), imagesy($image), $icon ? $side : imagesx($source), $icon ? $side : imagesy($source));
        ob_start();
        $encoded = imagewebp($image, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($image);
        imagedestroy($source);
        if (! $encoded || ! $bytes) throw ValidationException::withMessages(['image' => '图片处理失败，请重新选择。']);
        $key = ($icon ? 'settings/mini-shortcuts/' : 'settings/mini-banners/').Str::uuid().'.webp';
        if (! app(PhotoStorage::class)->diskForKey()->put($key, $bytes, ['visibility' => 'public'])) {
            throw ValidationException::withMessages(['image' => '图片未能保存，请重试。']);
        }

        return $key;
    }

    public function previewUrl(mixed $key): ?string
    {
        if (! $this->url($key)) return null;
        preg_match('~^settings/mini-(banners|shortcuts)/([0-9a-f-]{36}\.webp)$~D', $key, $parts);

        return route('mini.admin.media', ['kind' => $parts[1], 'filename' => $parts[2]], absolute: false);
    }

    public function url(mixed $key): ?string
    {
        if (! is_string($key) || ! preg_match('~^settings/mini-(banners|shortcuts)/[0-9a-f-]{36}\.webp$~D', $key)) return null;
        $storage = app(PhotoStorage::class);
        if (! $storage->diskForKey($key)->exists($key)) return null;

        return $storage->url($key);
    }
}
