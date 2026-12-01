<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Photo;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Validation\ValidationException;

class MiniHomepage
{
    public function __construct(private readonly MiniHomeSettings $settings) {}

    public function publicPhotos(): Builder
    {
        return Photo::query()->published()->whereNotIn('copyright_status', ['restricted', 'remove_requested']);
    }

    public function category(int $id): ?Category
    {
        return Category::query()->where('visibility', 'public')
            ->where(fn (Builder $query) => $query->whereNull('parent_id')->orWhereHas('parent', fn (Builder $parent) => $parent->where('visibility', 'public')))->find($id);
    }

    public function menuCategoryLabel(int $id): ?string
    {
        $category = $this->category($id);
        if (! $category) return null;
        $names = []; $seen = [];
        while ($category && ! isset($seen[$category->id])) {
            $seen[$category->id] = true;
            array_unshift($names, $category->name);
            $category = $category->parent;
        }
        return implode(' / ', $names);
    }

    public function menuCategoryChoices(): array
    {
        $categories = Category::query()->where('visibility', 'public')->orderBy('sort_order')->orderBy('id')->get();
        $children = $categories->groupBy(fn ($category) => $category->parent_id ?: 0);
        $roots = ($children[0] ?? collect())->sortBy(fn ($category) => array_search($category->slug, array_keys(Category::ROOT_CATEGORIES), true) === false
            ? PHP_INT_MAX : array_search($category->slug, array_keys(Category::ROOT_CATEGORIES), true));
        $options = [];
        $walk = function ($parent, string $prefix, array $seen = []) use (&$walk, &$options, $children): void {
            if (isset($seen[$parent->id])) return;
            $seen[$parent->id] = true;
            $items = ($children[$parent->id] ?? collect())->sort(fn ($a, $b) => ($a->sort_order <=> $b->sort_order) ?: strnatcasecmp($a->name, $b->name) ?: ($a->id <=> $b->id));
            foreach ($items as $item) {
                $path = $prefix.' / '.$item->name;
                $options[$item->id] = $path;
                $walk($item, $path, $seen);
            }
        };
        $groups = [];
        foreach ($roots as $root) {
            $options = [];
            $walk($root, $root->name);
            if ($options) $groups[$root->name] = $options;
        }
        return $groups;
    }

    public function topics(): array
    {
        return collect(Setting::value('home', 'topic_module', [])['items'] ?? [])
            ->filter(fn ($item) => is_array($item) && ($item['enabled'] ?? true) && filled($item['title'] ?? null)
                && preg_match('~^/topics/([\pL\pN_-]+)$~u', $item['url'] ?? ''))
            ->mapWithKeys(fn ($item) => [substr($item['url'], 8) => ['slug' => substr($item['url'], 8), 'title' => $item['title'], 'image_url' => $this->absolute(PublicMediaUrl::settingImage($item['cover_image_path'] ?? null))]])->all();
    }

    public function topic(string $slug): ?array
    {
        return $this->topics()[$slug] ?? null;
    }

    private function externalUrl(?string $url): bool
    {
        if (! $url || strlen($url) > 2048 || ! filter_var($url, FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        return ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port'])
            && str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP)
            && ! str_contains($url, chr(92)) && ! preg_match('/\s/', $url);
    }

    public function target(string $page, ?string $resource = null): ?array
    {
        if ($page === 'WEB') {
            return $this->externalUrl($resource) ? ['page' => 'WEB', 'url' => $resource] : null;
        }
        if ($page === 'M06') {
            $photo = $this->publicPhotos()->where('uuid', $resource)->first();

            return $photo ? ['page' => $page, 'id' => $photo->uuid] : null;
        }
        if ($page === 'M08') {
            return $resource && $this->topic($resource) ? ['page' => $page, 'id' => $resource] : null;
        }
        if ($page === 'M25-recruit') {
            return ['page' => 'M25', 'section' => 'recruit'];
        }

        return in_array($page, ['M02', 'M03', 'M04', 'M25', 'M26'], true) ? ['page' => $page] : null;
    }

    public function payload(?int $categoryId = null, ?string $cursor = null, ?array $preview = null, array $previewMedia = []): array
    {
        $published = $this->settings->published();
        $config = $preview ?? $published['config'];
        $mediaUrl = fn (mixed $key) => $preview !== null && is_string($key) && array_key_exists($key, $previewMedia)
            ? $previewMedia[$key] : app(MiniBannerMedia::class)->url($key);
        $display = $config['display'] ?? $this->settings->defaults()['display'];
        $enabled = fn (string $key) => collect($config[$key])->where('enabled', true)->values();
        $menus = $enabled('menus')->filter(fn ($row) => empty($row['category_id']) || $this->category((int) $row['category_id']))
            ->filter(fn ($row) => ! empty($row['category_id']))
            ->map(fn ($row) => ['title' => $row['title'], 'category_id' => (int) $row['category_id']])->values();
        $menus->push(['title' => '全部', 'category_id' => 0]);
        $categoryId ??= 0;
        if (! $menus->contains('category_id', $categoryId) && ! ($menus->isEmpty() && $categoryId === 0)) {
            throw ValidationException::withMessages(['category_id' => '照片菜单已变更，请刷新首页。']);
        }
        $decoded = null;
        if ($cursor) {
            $parameters = json_decode(base64_decode(strtr($cursor, '-_', '+/'), true) ?: '', true);
            if (! is_array($parameters) || ($parameters['_pointsToNextItems'] ?? null) !== true
                || ! is_numeric($parameters['id'] ?? null) || (int) $parameters['id'] < 1
                || ! is_string($parameters['mini_order_at'] ?? null)
                || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parameters['mini_order_at'])) {
                throw ValidationException::withMessages(['cursor' => '分页位置无效，请刷新后重试。']);
            }
            $decoded = new Cursor(['mini_order_at' => $parameters['mini_order_at'], 'id' => (int) $parameters['id']], true);
        }
        $query = $this->publicPhotos()->select('photos.*')
            ->selectRaw("COALESCE(published_at, created_at, '1970-01-01 00:00:00') as mini_order_at")
            ->orderByDesc('mini_order_at')->orderByDesc('id');
        if ($categoryId) {
            $query->whereHas('categories', fn (Builder $category) => $category->where(fn (Builder $match) => $match->where('categories.id', $categoryId)->orWhere('categories.parent_id', $categoryId)));
        }
        $photos = $query->cursorPaginate((int) $display['photos'], ['*'], 'cursor', $decoded);
        $now = CarbonImmutable::now('Asia/Shanghai')->format('Y-m-d H:i');

        return [
            'schema_version' => 1, 'config_version' => $published['version'], 'name' => '球王影像', 'default_theme' => app(MiniShareSettings::class)->published()['theme'],
            'carousel' => ['autoplay' => (bool) $display['autoplay'], 'interval' => (int) $display['interval']],
            'banners' => $enabled('banners')->filter(fn ($row) => (blank($row['start'] ?? null) || $row['start'] <= $now) && (blank($row['end'] ?? null) || $row['end'] > $now))->map(function ($row) use ($mediaUrl) {
                $photo = $this->publicPhotos()->find($row['photo_id'] ?? 0);
                $target = $this->target($row['target'] ?? '', ($row['target'] ?? '') === 'WEB' ? ($row['external_url'] ?? null) : ($row['resource'] ?? null));
                $image = filled($row['image_key'] ?? null)
                    ? $this->absolute($mediaUrl($row['image_key']))
                    : ($photo ? $this->absolute(PublicMediaUrl::display($photo)) : null);

                if (! $image || (filled($row['target'] ?? null) && ! $target)) return null;

                return array_filter(['focal' => ['x' => (int) ($row['x'] ?? 50), 'y' => (int) ($row['y'] ?? 50)], 'title' => ($row['title'] ?? null) ?: ($photo?->title ?? ''), 'image_url' => $image, 'fallback_url' => $this->fallback($image), 'target' => $target], fn ($value) => $value !== null);
            })->filter()->values()->all(),
            'shortcuts' => $enabled('shortcuts')->map(function ($row) use ($mediaUrl) {
                $target = ($row['target'] ?? '') === 'SOCIAL'
                    ? ['page' => 'SOCIAL', 'dialog' => ['title' => $row['social_title'] ?? '社交媒体',
                        'items' => collect($row['social_items'] ?? [])->where('enabled', true)
                            ->filter(fn ($item) => filled($item['platform'] ?? null) && filled($item['account'] ?? null))
                            ->map(fn ($item) => ['platform' => $item['platform'], 'account' => $item['account'],
                                'icon_url' => $this->absolute($mediaUrl($item['icon_key'] ?? null))])->values()->all()]]
                    : $this->target($row['target'] ?? '', ($row['target'] ?? '') === 'WEB' ? ($row['external_url'] ?? null) : ($row['resource'] ?? null));

                return $target ? ['title' => $row['title'], 'target' => $target,
                    'icon_url' => $this->absolute($mediaUrl($row['icon_key'] ?? null))] : null;
            })->filter()->values()->all(),
            'notices' => $enabled('notices')->filter(fn ($row) => (blank($row['start'] ?? null) || str_replace('T', ' ', $row['start']) <= $now) && (blank($row['end'] ?? null) || str_replace('T', ' ', $row['end']) > $now))
                ->map(fn ($row) => ['title' => $row['title'], 'body' => $row['body']])->values()->all(),
            'topics' => $enabled('topics')->map(fn ($row) => $this->topic($row['slug'] ?? ''))->filter()->take((int) $display['topics'])->values()->all(),
            'menus' => $menus->all(), 'selected_category_id' => $categoryId,
            'photos' => ['data' => $photos->getCollection()->map(function (Photo $photo): array {
                $image = $this->absolute(PublicMediaUrl::thumbnail($photo));

                return ['id' => $photo->uuid, 'title' => $photo->title, 'width' => $photo->width, 'height' => $photo->height, 'image_url' => $image, 'fallback_url' => $this->fallback($image), 'target' => ['page' => 'M06', 'id' => $photo->uuid]];
            })->all(), 'next_cursor' => $photos->nextCursor()?->encode(), 'has_more' => $photos->hasMorePages()],
        ];
    }

    private function absolute(?string $url): ?string
    {
        return $url ? url($url) : null;
    }

    private function fallback(?string $url): ?string
    {
        return $url ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $url) : null;
    }
}
