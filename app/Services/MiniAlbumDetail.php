<?php

namespace App\Services;

use App\Models\Photo;
use Illuminate\Http\Request;

class MiniAlbumDetail
{
    public function __construct(private readonly PublicAlbumDetail $detail, private readonly MiniHomepage $home) {}

    public function payload(Request $request, string $slug, ?array $listSnapshot = null): array
    {
        $snapshot = $listSnapshot ?? app(MiniListSettings::class)->snapshot($request);
        $settings = $snapshot['config']['album'];
        $input = $request->validate(['page' => 'nullable|integer|min:1|max:10000']);
        $album = $this->detail->publishedAlbum($slug);
        $query = $album->photos()->whereIn('photos.id', $this->home->publicPhotos()->select('photos.id'));
        // 沿用当前WEB相册默认顺序；只改变小程序每批数量，不创建独立内容顺序。
        $this->detail->applySort($query, 'event_desc');
        $page = $query->paginate($settings['per_page'], ['photos.*'], 'page', $input['page'] ?? 1);
        $description = trim((string) $album->description);

        return ['schema_version' => 1, 'config_version' => $snapshot['version'], 'album' => ['slug' => $album->slug, 'title' => $album->title,
            'description' => $description !== '' ? $description : null, 'count' => $page->total()],
            'photos' => ['data' => $page->getCollection()->map(function (Photo $photo): array {
                $path = PublicMediaUrl::thumbnail($photo);
                $image = $path ? url($path) : null;

                return ['id' => $photo->uuid, 'title' => $photo->title, 'image_url' => $image,
                    'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null,
                    'width' => $photo->width, 'height' => $photo->height];
            })->all(), 'page' => $page->currentPage(), 'has_more' => $page->hasMorePages(),
                'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null]];
    }
}
