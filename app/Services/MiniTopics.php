<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Request;

class MiniTopics
{
    public function __construct(private readonly MiniHomepage $home) {}

    public function payload(Request $request, ?array $listSnapshot = null, ?array $recommendationSnapshot = null): array
    {
        $snapshot = $listSnapshot ?? app(MiniListSettings::class)->snapshot($request);
        $settings = $snapshot['config']['topics'];
        $recommendations = $recommendationSnapshot ?? app(MiniRecommendationSettings::class)->snapshot($request);
        $recommendationConfig = $recommendations['config'];
        $input = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1|max:10000']);
        $q = trim($input['q'] ?? '');
        $page = (int) ($input['page'] ?? 1);
        $descriptions = collect(Setting::value('home', 'topic_module', [])['items'] ?? [])
            ->filter(fn ($item): bool => is_array($item) && ($item['enabled'] ?? true))->keyBy('url');
        $topics = collect($this->home->topics())->map(function (array $topic, string $slug) use ($descriptions, $recommendationConfig): array {
            $image = $topic['image_url'];

            return ['slug' => $slug, 'title' => $topic['title'], 'focal' => app(MiniRecommendationSettings::class)->focal($recommendationConfig, 'topics', $slug),
                'description' => trim(strip_tags((string) ($descriptions->get('/topics/'.$slug)['description'] ?? ''))),
                'image_url' => $image, 'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null];
        })->filter(fn (array $topic): bool => $q === '' || mb_stripos($topic['title'], $q) !== false)->values();
        $priority = array_flip(app(MiniRecommendationSettings::class)->pins($recommendationConfig, 'topics'));
        $topics = $topics->sortBy(fn ($topic) => $priority[$topic['slug']] ?? count($priority))->values();
        $total = $topics->count();

        return ['schema_version' => 1, 'config_version' => $snapshot['version'], 'recommendation_version' => $recommendations['version'], 'q' => $q, 'topics' => ['data' => $topics->slice(($page - 1) * $settings['per_page'], $settings['per_page'])->values()->all(),
            'total' => $total, 'page' => $page, 'has_more' => $page * $settings['per_page'] < $total, 'next_page' => $page * $settings['per_page'] < $total ? $page + 1 : null]];
    }
}
