<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MiniGallery
{
    public function __construct(private readonly PublicPhotoGallery $gallery, private readonly MiniHomepage $home) {}

    public function payload(Request $request, ?array $listSnapshot = null, ?array $recommendationSnapshot = null): array
    {
        $snapshot = $listSnapshot ?? app(MiniListSettings::class)->snapshot($request);
        $settings = $snapshot['config']['gallery'];
        $recommendations = $recommendationSnapshot ?? app(MiniRecommendationSettings::class)->snapshot($request);
        $recommendationConfig = $recommendations['config'];
        $groupSlugs = app(MiniRecommendationSettings::class)->groups($recommendationConfig);
        $input = $request->validate([
            'page' => 'nullable|integer|min:1|max:10000',
            'q' => 'nullable|string|max:80',
            'sort' => ['nullable', Rule::in(['published_desc', 'event_desc', 'event_asc', 'hot_desc', 'favorites_desc', 'likes_desc', 'comments_desc'])],
            'categories' => ['nullable', 'array:'.implode(',', $groupSlugs)],
            'categories.*' => 'integer|min:1',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
        ]);
        if (filled($input['date_from'] ?? null) && filled($input['date_to'] ?? null) && $input['date_from'] > $input['date_to']) {
            throw ValidationException::withMessages(['date_to' => '开始日期不能晚于结束日期。']);
        }
        // 仅转交已确认的筛选字段，不从客户端透传WEB其他技术筛选参数。
        if (array_diff(array_keys($input['categories'] ?? []), $groupSlugs)) throw ValidationException::withMessages(['categories' => '所选分类已停用，请清空筛选后重试。']);
        $input['sort'] = $input['sort'] ?? $settings['sort'];
        $web = $this->gallery->payload(Request::create('/photos', 'GET', $input), $settings['per_page'], app(MiniRecommendationSettings::class)->pins($recommendationConfig, 'gallery'));
        $groups = collect(app(MiniRecommendationSettings::class)->orderedGroups($web['filter_options']['category_groups'], $recommendationConfig));
        foreach ($input['categories'] ?? [] as $slug => $id) {
            $group = $groups->firstWhere('slug', $slug);
            if (! $group || ! collect($group['children'])->contains('id', (int) $id)) {
                throw ValidationException::withMessages(['categories' => '所选分类已失效，请重新选择。']);
            }
        }
        $cards = $web['photos']['data'];
        $photos = $this->home->publicPhotos()->whereIn('uuid', array_column($cards, 'uuid'))->get(['uuid', 'width', 'height'])->keyBy('uuid');
        $data = [];
        foreach ($cards as $card) {
            $photo = $photos->get($card['uuid']);
            if (! $photo) {
                continue;
            }
            $image = $card['image_url'] ? url($card['image_url']) : null;
            $data[] = [
                'id' => $card['uuid'], 'title' => $card['title'], 'image_url' => $image,
                'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null,
                'width' => $photo->width, 'height' => $photo->height,
                'target' => ['page' => 'M06', 'id' => $card['uuid']],
            ];
        }
        $meta = $web['photos']['meta'];

        return [
            'schema_version' => 1, 'config_version' => $snapshot['version'], 'recommendation_version' => $recommendations['version'],
            'filters' => array_intersect_key($web['filters'], array_flip(['q', 'sort', 'categories', 'date_from', 'date_to'])),
            'groups' => $groups->all(), 'sorts' => $web['filter_options']['sorts'],
            'photos' => ['data' => $data, 'total' => $meta['total'], 'page' => $meta['current_page'],
                'has_more' => $meta['current_page'] < $meta['last_page'],
                'next_page' => $meta['current_page'] < $meta['last_page'] ? $meta['current_page'] + 1 : null],
        ];
    }
}
