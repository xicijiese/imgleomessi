<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniTimelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_precision_and_month_selection_do_not_use_publication_date(): void
    {
        $this->photo('只有年份', ['event_date' => '2008']);
        $this->photo('十二月', ['event_date' => '2008-12-18']);
        $this->photo('草稿', ['event_date' => '2025-01-01', 'status' => 'draft']);
        $this->photo('限制', ['event_date' => '2024-01-01', 'copyright_status' => 'restricted']);
        $this->getJson('/api/mini/v1/timeline')->assertOk()->assertJsonPath('data.year', 2008)
            ->assertJsonCount(1, 'data.years')->assertJsonPath('data.photos.total', 2)->assertJsonCount(1, 'data.months');
        $this->getJson('/api/mini/v1/timeline?year=2008&sort=event_asc')->assertOk()->assertJsonPath('data.photos.data.0.date', '2008年');
        $this->getJson('/api/mini/v1/timeline?year=2008&month=12')->assertOk()->assertJsonPath('data.photos.total', 1)->assertJsonPath('data.photos.data.0.title', '十二月');
        $this->getJson('/api/mini/v1/timeline?year=2008&month=1')->assertOk()->assertJsonPath('data.photos.total', 0)->assertJsonCount(0, 'data.albums');
    }

    public function test_paging_search_sort_and_response_whitelist(): void
    {
        for ($i = 1; $i <= 26; $i++) $this->photo('比赛'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), ['event_date' => sprintf('2022-12-%02d', $i)]);
        $first = $this->getJson('/api/mini/v1/timeline?year=2022&sort=event_asc')->assertOk()->assertJsonCount(24, 'data.photos.data')->assertJsonPath('data.photos.next_page', 2);
        $last = $this->getJson('/api/mini/v1/timeline?year=2022&sort=event_asc&page=2')->assertOk()->assertJsonCount(2, 'data.photos.data')->assertJsonPath('data.photos.has_more', false)->assertJsonPath('data.photos.data.0.title', '比赛25');
        $this->assertEmpty(array_intersect(array_column($first->json('data.photos.data'), 'id'), array_column($last->json('data.photos.data'), 'id')));
        $this->getJson('/api/mini/v1/timeline?year=2022&q=比赛26')->assertOk()->assertJsonPath('data.photos.total', 1);
        $this->getJson('/api/mini/v1/timeline?year=2022')->assertJsonPath('data.photos.data.0.title', '比赛26');
        $this->assertEqualsCanonicalizing(['id', 'title', 'date', 'image_url', 'fallback_url'], array_keys($first->json('data.photos.data.0')));
        foreach (['month=13', 'year=1800', 'page=0', 'sort=unknown'] as $query) $this->getJson('/api/mini/v1/timeline?'.$query)->assertUnprocessable();
    }

    public function test_multiple_related_albums_and_no_related_album_are_distinct(): void
    {
        $photo = $this->photo('冠军');
        foreach (['第一本', '第二本'] as $i => $title) {
            $album = Album::query()->create(['title' => $title, 'slug' => 'album-'.$i, 'status' => 'published', 'published_at' => now()]);
            $album->photos()->attach($photo);
        }
        $this->getJson('/api/mini/v1/timeline?year=2022')->assertOk()->assertJsonCount(2, 'data.albums')->assertJsonPath('data.albums.0.count', 1);
        $this->photo('独立影像', ['event_date' => '2021-01-01']);
        $this->getJson('/api/mini/v1/timeline?year=2021')->assertOk()->assertJsonCount(0, 'data.albums')->assertJsonPath('data.photos.total', 1);
    }

    public function test_empty_library_has_usable_empty_payload(): void
    {
        $this->getJson('/api/mini/v1/timeline')->assertOk()->assertJsonPath('data.year', null)->assertJsonPath('data.photos.total', 0)->assertJsonCount(0, 'data.years');
    }

    private function photo(string $title, array $attributes = []): Photo
    {
        return Photo::query()->create(array_merge(['title' => $title, 'status' => 'published', 'copyright_status' => 'unknown', 'event_date' => '2022-12-18', 'published_at' => now()], $attributes));
    }
}
