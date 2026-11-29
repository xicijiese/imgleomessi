<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Photo;
use App\Services\PublicPhotoGallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class MiniGalleryTest extends TestCase
{
    use RefreshDatabase;

    private function photo(array $values = []): Photo
    {
        return Photo::create(array_merge(['title' => '公开影像', 'status' => 'published', 'published_at' => now(),
            'original_key' => 'private/original.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp', 'width' => 600, 'height' => 400], $values));
    }

    public function test_mini_pagination_is_twenty_without_changing_web_twenty_four_or_exposing_private_fields(): void
    {
        for ($i = 0; $i < 23; $i++) {
            $this->photo(['published_at' => now()->subMinutes($i)]);
        }
        $this->photo(['status' => 'draft']);
        $this->photo(['copyright_status' => 'restricted']);
        $first = $this->getJson('/api/mini/v1/photos')->assertOk()->assertJsonCount(20, 'data.photos.data')
            ->assertJsonPath('data.photos.total', 23)->assertJsonPath('data.photos.next_page', 2);
        $second = $this->getJson('/api/mini/v1/photos?page=2')->assertOk()->assertJsonCount(3, 'data.photos.data')->assertJsonPath('data.photos.has_more', false);
        $this->assertEmpty(array_intersect(array_column($first->json('data.photos.data'), 'id'), array_column($second->json('data.photos.data'), 'id')));
        $this->assertStringNotContainsString('private/original.jpg', $first->getContent());
        $this->assertArrayNotHasKey('original_key', $first->json('data.photos.data.0'));
        $this->assertArrayNotHasKey('description', $first->json('data.photos.data.0'));
        $web = app(PublicPhotoGallery::class)->payload(Request::create('/photos'));
        $this->assertSame(24, $web['photos']['meta']['per_page']);
        $this->assertSame(23, $web['photos']['meta']['total']);
        $this->get('/photos')->assertOk();
    }

    public function test_keyword_filters_and_sort_reuse_web_rules_and_reject_invalid_categories(): void
    {
        $root = Category::create(['name' => '场景', 'slug' => 'scene', 'visibility' => 'public']);
        $training = Category::create(['name' => '训练', 'slug' => 'training', 'parent_id' => $root->id, 'visibility' => 'public']);
        $hidden = Category::create(['name' => '隐藏分类', 'slug' => 'hidden', 'parent_id' => $root->id, 'visibility' => 'private']);
        $selected = $this->photo(['title' => '训练真实影像', 'event_date' => '2022-01-02', 'event_date_precision' => 'day']);
        $selected->categories()->attach($training);
        $this->photo(['title' => '其他公开影像', 'event_date' => '2023-01-02', 'event_date_precision' => 'day']);
        $this->getJson('/api/mini/v1/photos?'.http_build_query(['q' => '训练', 'categories' => ['scene' => $training->id], 'date_to' => '2022-12-31']))
            ->assertOk()->assertJsonCount(1, 'data.photos.data')->assertJsonPath('data.photos.data.0.id', $selected->uuid);
        $response = $this->getJson('/api/mini/v1/photos?sort=event_asc')->assertOk()->assertJsonPath('data.photos.data.0.id', $selected->uuid);
        $this->assertNotContains($hidden->id, array_column($response->json('data.groups.0.children'), 'id'));
        foreach ([['categories' => ['scene' => $hidden->id]], ['categories' => ['season' => $training->id]], ['date_from' => '2023-01-01', 'date_to' => '2022-01-01'], ['page' => 0], ['q' => str_repeat('a', 81)], ['sort' => 'invalid']] as $query) {
            $this->getJson('/api/mini/v1/photos?'.http_build_query($query))->assertUnprocessable();
        }
        $this->getJson('/api/mini/v1/photos?q=不存在')->assertOk()->assertJsonCount(0, 'data.photos.data')->assertJsonPath('data.photos.has_more', false);
    }
}
