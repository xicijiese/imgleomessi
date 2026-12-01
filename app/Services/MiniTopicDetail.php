<?php

namespace App\Services;

use Illuminate\Http\Request;

class MiniTopicDetail
{
    public function __construct(private readonly PublicTopicDetail $detail, private readonly MiniHomepage $home) {}

    public function payload(Request $request, string $slug, ?array $listSnapshot = null): array
    {
        $snapshot = $listSnapshot ?? app(MiniListSettings::class)->snapshot($request);
        $settings = $snapshot['config']['topic'];
        $input = $request->validate(['page' => 'nullable|integer|min:1|max:10000', 'photo_page' => 'nullable|integer|min:1|max:10000']);
        abort_unless($this->home->topic($slug), 404);
        $web = $this->detail->payload(Request::create('/topics/'.$slug), $slug);
        $page = (int) ($input['page'] ?? 1);
        $albums = collect($web['albums']['data']);
        $photos = collect($web['photos']['data']);
        $photoPage = (int) ($input['photo_page'] ?? 1);
        $image = $web['topic']['cover_image_url'] ? url($web['topic']['cover_image_url']) : null;

        return ['schema_version' => 1, 'config_version' => $snapshot['version'], 'topic' => ['slug' => $slug, 'title' => $web['topic']['title'],
            'description' => trim(strip_tags((string) $web['topic']['description'])), 'count' => $albums->count(), 'photo_count' => $photos->count(),
            'image_url' => $image, 'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null],
            'albums' => ['data' => $albums->slice(($page - 1) * $settings['per_page'], $settings['per_page'])->map(function (array $album): array {
                $image = $album['cover_image_url'] ? url($album['cover_image_url']) : null;

                return ['slug' => $album['slug'], 'title' => $album['title'], 'count' => $album['public_photos_count'],
                    'image_url' => $image, 'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null];
            })->values()->all(), 'page' => $page, 'has_more' => $page * $settings['per_page'] < $albums->count(), 'next_page' => $page * $settings['per_page'] < $albums->count() ? $page + 1 : null],
            'photos' => ['data' => $photos->slice(($photoPage - 1) * $settings['per_page'], $settings['per_page'])->map(function (array $photo): array {
                $image = $photo['image_url'] ? url($photo['image_url']) : null;
                return ['id' => $photo['uuid'], 'title' => $photo['title'], 'image_url' => $image,
                    'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null];
            })->values()->all(), 'page' => $photoPage, 'has_more' => $photoPage * $settings['per_page'] < $photos->count(),
                'next_page' => $photoPage * $settings['per_page'] < $photos->count() ? $photoPage + 1 : null]];
    }
}
