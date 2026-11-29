<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MiniTimeline
{
    public function __construct(private readonly PublicTimeline $timeline) {}

    public function payload(Request $request): array
    {
        $input = $request->validate([
            'year' => 'nullable|integer|min:1900|max:'.(now()->year + 1),
            'month' => 'nullable|integer|min:1|max:12',
            'q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000',
            'sort' => ['nullable', Rule::in(['event_desc', 'event_asc', 'published_desc', 'hot_desc'])],
        ]);
        $years = $this->timeline->yearOptions();
        $year = isset($input['year']) ? (int) $input['year'] : ($years[0]['year'] ?? null);
        $month = isset($input['month']) ? (int) $input['month'] : null;
        $filters = ['q' => trim($input['q'] ?? ''), 'sort' => $input['sort'] ?? 'event_desc'];
        $base = ['schema_version' => 1, 'year' => $year, 'month' => $month, 'years' => $years, 'filters' => $filters];
        if ($year === null) {
            return $base + ['months' => [], 'sorts' => $this->sorts(), 'albums' => [], 'photos' => ['data' => [], 'total' => 0, 'page' => 1, 'has_more' => false, 'next_page' => null]];
        }
        $webRequest = Request::create('/timeline/'.$year, 'GET', $filters + ['page' => $input['page'] ?? 1]);
        $web = $month === null ? $this->timeline->yearPayload($webRequest, $year) : $this->timeline->monthPayload($webRequest, $year, $month);
        $meta = $web['photos']['meta'];

        return $base + ['months' => array_map(fn (array $item): array => ['month' => $item['month'], 'label' => $item['label']], $web['months']),
            'sorts' => $this->sorts(),
            'albums' => array_map(fn (array $album): array => ['slug' => $album['slug'], 'title' => $album['title'], 'count' => $album['public_photos_count']] + $this->image($album['cover_image_url']), $web['albums']),
            'photos' => ['data' => array_map(fn (array $photo): array => ['id' => $photo['uuid'], 'title' => $photo['title'], 'date' => $photo['event_date']] + $this->image($photo['image_url']), $web['photos']['data']),
                'total' => $meta['total'], 'page' => $meta['current_page'], 'has_more' => $meta['current_page'] < $meta['last_page'],
                'next_page' => $meta['current_page'] < $meta['last_page'] ? $meta['current_page'] + 1 : null]];
    }

    private function image(?string $image): array
    {
        $image = $image ? url($image) : null;

        return ['image_url' => $image, 'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null];
    }

    private function sorts(): array
    {
        return array_map(fn (string $value, string $label): array => compact('value', 'label'),
            ['event_desc', 'event_asc', 'published_desc', 'hot_desc'], ['事件日期新到旧', '事件日期旧到新', '最新发布', '综合热度']);
    }
}
