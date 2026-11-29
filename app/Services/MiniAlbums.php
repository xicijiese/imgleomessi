<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniAlbums
{
    public function __construct(private readonly PublicAlbumIndex $albums) {}

    public function payload(Request $request, ?array $listSnapshot = null, ?array $recommendationSnapshot = null): array
    {
        $snapshot = $listSnapshot ?? app(MiniListSettings::class)->snapshot($request);
        $settings = $snapshot['config']['albums'];
        $recommendations = $recommendationSnapshot ?? app(MiniRecommendationSettings::class)->snapshot($request);
        $recommendationConfig = $recommendations['config'];
        $groupSlugs = app(MiniRecommendationSettings::class)->groups($recommendationConfig);
        $input = $request->validate([
            'page' => 'nullable|integer|min:1|max:10000', 'q' => 'nullable|string|max:80',
            'sort' => ['nullable', Rule::in(['default', 'published_desc', 'published_asc', 'updated_desc'])],
            'categories' => ['nullable', 'array:'.implode(',', $groupSlugs)], 'categories.*' => 'integer|min:1',
        ]);
        if (array_diff(array_keys($input['categories'] ?? []), $groupSlugs)) throw ValidationException::withMessages(['categories' => '所选分类已停用，请清空筛选后重试。']);
        $input['sort'] = $input['sort'] ?? $settings['sort'];
        $web = $this->albums->payload(Request::create('/albums', 'GET', $input), $settings['per_page'], app(MiniRecommendationSettings::class)->pins($recommendationConfig, 'albums'));
        $groups = collect(app(MiniRecommendationSettings::class)->orderedGroups($web['filter_options']['category_groups'], $recommendationConfig));
        foreach ($input['categories'] ?? [] as $slug => $id) {
            $group = $groups->firstWhere('slug', $slug);
            if (! $group || ! collect($group['children'])->contains('id', (int) $id)) {
                throw ValidationException::withMessages(['categories' => '所选分类已失效，请重新选择。']);
            }
        }
        $meta = $web['albums']['meta'];

        return ['schema_version' => 1, 'config_version' => $snapshot['version'], 'recommendation_version' => $recommendations['version'], 'filters' => $web['filters'], 'groups' => $groups->all(), 'sorts' => $web['filter_options']['sorts'],
            'albums' => ['data' => collect($web['albums']['data'])->map(function (array $album) use ($recommendationConfig): array {
                $image = $album['cover_image_url'] ? url($album['cover_image_url']) : null;

                return ['slug' => $album['slug'], 'title' => $album['title'], 'count' => $album['public_photos_count'], 'focal' => app(MiniRecommendationSettings::class)->focal($recommendationConfig, 'albums', $album['slug']),
                    'image_url' => $image, 'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null];
            })->all(), 'total' => $meta['total'], 'page' => $meta['current_page'],
                'has_more' => $meta['current_page'] < $meta['last_page'],
                'next_page' => $meta['current_page'] < $meta['last_page'] ? $meta['current_page'] + 1 : null]];
    }
}
