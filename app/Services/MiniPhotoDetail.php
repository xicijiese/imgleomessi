<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Builder;

class MiniPhotoDetail
{
    public function __construct(private readonly PublicPhotoDetail $detail, private readonly MiniHomepage $home) {}

    public function payload(string $uuid): array
    {
        $photo = $this->detail->photo($uuid);
        $categories = $photo->categories->filter(fn (Category $category): bool => $category->visibility === 'public'
            && $category->parent?->visibility === 'public');
        $names = fn (string $slug): array => $categories->filter(fn (Category $category): bool => $category->parent->slug === $slug)
            ->pluck('name')->values()->all();
        $tagIds = $photo->tags->pluck('id')->all();
        // 小程序计划最多8张；网站原有6张推荐规则保持不变。
        $suggestions = $tagIds === [] ? collect() : $this->home->publicPhotos()->where('id', '!=', $photo->id)
            ->whereHas('tags', fn (Builder $query) => $query->whereIn('tags.id', $tagIds))
            ->inRandomOrder()->limit(8)->get();

        return [
            'schema_version' => 1,
            'photo' => [
                ...$this->card($photo, true),
                'career_stages' => $names('career-stage'),
                'year' => $photo->event_year ? (string) $photo->event_year : $photo->event_date?->format('Y'),
                'event_date' => $photo->eventDateLabel(),
                'albums' => $photo->albums->map(fn ($album): array => ['title' => $album->title, 'slug' => $album->slug])->all(),
                'source_platforms' => $names('source-platform'),
                'tags' => $photo->tags->sortBy('sort_order')->pluck('name')->values()->all(),
            ],
            'suggestions' => $suggestions->map(fn (Photo $match): array => $this->card($match))->all(),
        ];
    }

    public function media(string $uuid): array
    {
        $photo = $this->detail->photo($uuid);
        $card = $this->card($photo, true);
        abort_unless($card['image_url'], 404);

        return ['schema_version' => 1, ...$card];
    }

    private function card(Photo $photo, bool $display = false): array
    {
        $path = $display ? PublicMediaUrl::display($photo) : PublicMediaUrl::thumbnail($photo);
        $image = $path ? url($path) : null;

        return ['id' => $photo->uuid, 'title' => $photo->title, 'image_url' => $image,
            'fallback_url' => $image ? preg_replace('~/gallery_(thumb|display)_avif$~', '', $image) : null,
            'width' => $photo->width, 'height' => $photo->height];
    }
}
