<?php

namespace App\Services;

use App\Models\Photo;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MiniShares
{
    public function environment(): string
    {
        $value = config('services.wechat_mini.share_environment', 'develop');
        abort_unless(in_array($value, ['develop', 'trial', 'release'], true), 503);
        abort_unless(filled(config('services.wechat_mini.app_id')), 503, '小程序身份配置尚未就绪。');
        return $value;
    }

    public function scope(): string
    {
        return hash('sha256', config('services.wechat_mini.app_id').'|'.$this->environment().'|'.config('app.url'));
    }

    public function target(string $type, string $key): array
    {
        $home = app(MiniHomepage::class); $photo = null; $image = null; $imageKey = null;
        if ($type === 'home' && $key === 'home') {
            $title = '球王影像'; $description = '持续收集与整理梅西的影像，尽可能核对来源，保留值得回看的真实瞬间。';
            $path = '/pages/home/index';
            // 首页没有专属封面时，从首页公开照片中自动选取展示图。
            $photo = $home->publicPhotos()->whereNotNull('display_key')
                ->orderByRaw("COALESCE(published_at, created_at, '1970-01-01 00:00:00') desc")->orderByDesc('id')->first();
        } elseif ($type === 'photo') {
            $photo = $home->publicPhotos()->where('uuid', $key)->firstOrFail();
            $title = $photo->title; $description = $photo->description; $path = '/pages/photo/index?id='.rawurlencode($photo->uuid);
        } elseif ($type === 'album') {
            $album = app(PublicAlbumDetail::class)->publishedAlbum($key);
            $photo = $album->photos()->whereIn('photos.id', $home->publicPhotos()->select('photos.id'))
                ->orderByRaw('photos.id = ? desc', [$album->cover_photo_id ?? 0])->orderBy('photos.id')->first();
            abort_unless($photo, 404);
            $title = $album->title; $description = $album->description; $path = '/pages/album/index?slug='.rawurlencode($album->slug);
        } elseif ($type === 'topic') {
            $topic = $home->topic($key); abort_unless($topic, 404);
            $title = $topic['title']; $description = ''; $path = '/pages/topic/index?slug='.rawurlencode($key);
            $image = $topic['image_url'];
            $raw = collect(\App\Models\Setting::value('home', 'topic_module', [])['items'] ?? [])->first(fn ($item) => ($item['url'] ?? '') === '/topics/'.$key);
            $source = SettingImageVariants::sourceKey($raw['cover_image_path'] ?? null);
            $imageKey = $source ? (SettingImageVariants::keys($source)['display_key'] ?? null) : null;
        } else { abort(404); }
        $image ??= $photo ? PublicMediaUrl::display($photo) : null;
        return ['title' => trim(strip_tags((string) $title)), 'description' => trim(strip_tags((string) $description)),
            'image_url' => $image ? url($image) : null, 'image_key' => $photo && $image ? $this->publicKey($photo) : $imageKey, 'path' => $path];
    }

    public function material(string $type, string $key, ?array $config = null): array
    {
        $target = $this->target($type, $key);
        $config ??= app(MiniShareSettings::class)->published();
        $override = collect($config['overrides'])->first(fn ($item) => $item['enabled'] && $item['type'] === $type && $item['key'] === $key);
        $fallback = $config['defaults'][$type];
        $title = trim((string) ($override['title'] ?? '')) ?: ($target['title'] ?: $fallback['title']);
        $cover = null; $focal = ['x' => 50, 'y' => 50];
        // 标题与封面分别回退。失效的专属封面不阻止公开内容正常分享，也不暴露原图。
        $candidates = $type === 'home' ? [$override, $fallback, ['automatic' => true]] : [$override, ['automatic' => true], $fallback];
        foreach ($candidates as $candidate) {
            if (! $candidate) continue;
            if (isset($candidate['automatic'])) {
                if ($target['image_url']) { $cover = ['image_url' => $target['image_url'], 'image_key' => $target['image_key']]; break; }
            } elseif (! empty($candidate['cover'])) {
                $photo = app(MiniHomepage::class)->publicPhotos()->where('uuid', $candidate['cover'])->first();
                if ($photo && ($image = PublicMediaUrl::display($photo))) {
                    $cover = ['image_url' => url($image), 'image_key' => $this->publicKey($photo)];
                    $focal = ['x' => (int) $candidate['x'], 'y' => (int) $candidate['y']]; break;
                }
            }
        }
        return [...$target, 'title' => mb_substr($title, 0, 80), 'image_url' => $cover['image_url'] ?? null,
            'image_key' => $cover['image_key'] ?? null, ...$focal];
    }

    private function reuse(?int $owner, string $type, string $key): string
    {
        return hash_hmac('sha256', json_encode(['mini-friend-v1', $this->scope(), $owner, $type, $key]), config('app.key'));
    }

    public function create(?User $actor, string $type, string $key): array
    {
        abort_if($actor && ! app(SharePromotion::class)->enabledUser($actor), 403);
        $material = $this->material($type, $key);
        $link = ShareLink::firstOrCreate(['reuse_key' => $this->reuse($actor?->id, $type, $key)],
            ['code' => Str::random(24), 'user_id' => $actor?->id, 'target_type' => $type, 'target_key' => $key, 'channel' => 'mini_friend']);
        $this->available($link);
        $capability = Str::random(48);
        Cache::put($this->capKey($link, $capability), $actor?->id ?? 0, now()->addMinutes(30));
        return ['code' => $link->code, 'title' => $material['title'], 'path' => '/pages/home/index?share='.$link->code,
            'image_url' => $material['image_url'] ? url('/api/mini/v1/shares/'.$link->code.'/cover') : null,
            'poster_token' => $capability, 'expires_in' => 1800];
    }

    public function available(ShareLink $link): array
    {
        abort_unless($link->channel === 'mini_friend' && $link->is_active
            && hash_equals($link->reuse_key, $this->reuse($link->user_id, $link->target_type, $link->target_key)), 410, '分享已失效。');
        if ($link->user_id) abort_unless($link->user && app(SharePromotion::class)->enabledUser($link->user), 410);
        return $this->material($link->target_type, $link->target_key);
    }

    public function link(string $code): ShareLink
    {
        abort_unless(preg_match('/^[a-zA-Z0-9]{24}$/D', $code), 404);
        return ShareLink::where('code', $code)->where('channel', 'mini_friend')->firstOrFail();
    }

    private function capKey(ShareLink $link, string $token): string
    {
        return 'mini-poster-cap:'.$this->scope().':'.$link->code.':'.hash('sha256', $token);
    }

    public function authorizePoster(ShareLink $link, string $token, ?User $actor): void
    {
        $this->available($link);
        abort_unless(strlen($token) === 48 && Cache::get($this->capKey($link, $token)) === ($actor?->id ?? 0)
            && $link->user_id === $actor?->id, 403, '海报预览凭证失效，请重新生成。');
    }

    private function publicKey(Photo $photo): ?string
    {
        foreach (['display_key', 'thumbnail_key'] as $field) {
            $key = $photo->$field;
            if ($key && $key !== $photo->original_key && ! str_contains($key, "\0") && ! str_contains($key, '..') && ! str_contains($key, '://') && ! str_starts_with($key, '/')) return $key;
        }
        return null;
    }

    public function coverBytes(array $material): ?string
    {
        $key = $material['image_key'];
        if (! $key) return null;
        abort_if(str_contains($key, '..') || str_contains($key, '://') || str_starts_with($key, '/'), 404);
        $disk = app(PhotoStorage::class)->diskForKey($key);
        abort_unless($disk->exists($key) && $disk->size($key) <= 20 * 1024 * 1024, 404);
        $bytes = $disk->get($key); $size = @getimagesizefromstring($bytes);
        abort_unless($size && $size[0] * $size[1] <= 24000000, 404);
        return $bytes;
    }
}
