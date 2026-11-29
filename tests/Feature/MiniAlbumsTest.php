<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Category;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniAlbumsTest extends TestCase
{
    use RefreshDatabase;

    private function album(int $number, string $status = 'published', string $photoStatus = 'published'): Album
    {
        $album = Album::create(['title' => '相册'.$number, 'slug' => 'album-'.$number, 'status' => $status, 'sort_order' => $number]);
        $photo = Photo::create(['title' => '图片', 'status' => $photoStatus, 'original_key' => 'private/original.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp']);
        $album->photos()->attach($photo);

        return $album;
    }

    public function test_public_album_pagination_matches_web_order_and_excludes_hidden_empty_and_restricted_content(): void
    {
        for ($i = 0; $i < 14; $i++) { $this->album($i); }
        $this->album(20, 'hidden'); $this->album(21, 'draft'); $this->album(22, 'published', 'draft');
        Album::create(['title' => '空相册', 'slug' => 'empty', 'status' => 'published']);
        $restricted = $this->album(23); $restricted->photos()->first()->update(['copyright_status' => 'restricted']);
        $first = $this->getJson('/api/mini/v1/albums')->assertOk()->assertJsonCount(12, 'data.albums.data')->assertJsonPath('data.albums.total', 14)->assertJsonPath('data.albums.data.0.slug', 'album-0');
        $second = $this->getJson('/api/mini/v1/albums?page=2')->assertOk()->assertJsonCount(2, 'data.albums.data')->assertJsonPath('data.albums.has_more', false);
        $this->assertEmpty(array_intersect(array_column($first->json('data.albums.data'), 'slug'), array_column($second->json('data.albums.data'), 'slug')));
        $this->assertStringNotContainsString('private/original.jpg', $first->getContent());
        $this->get('/albums')->assertOk();
    }

    public function test_keyword_and_public_categories_work_together_and_invalid_selection_is_rejected(): void
    {
        $root = Category::create(['name' => '场景', 'slug' => 'scene', 'visibility' => 'public']);
        $scene = Category::create(['name' => '训练', 'slug' => 'training', 'visibility' => 'public', 'parent_id' => $root->id]);
        $hidden = Category::create(['name' => '隐藏', 'slug' => 'hidden', 'visibility' => 'private', 'parent_id' => $root->id]);
        $album = $this->album(1); $album->categories()->attach($scene); $this->album(2);
        $this->getJson('/api/mini/v1/albums?'.http_build_query(['q' => '相册1', 'categories' => ['scene' => $scene->id]]))->assertOk()->assertJsonCount(1, 'data.albums.data');
        foreach ([['categories' => ['scene' => $hidden->id]], ['categories' => ['year' => $scene->id]], ['page' => 0], ['sort' => 'wrong'], ['q' => str_repeat('a', 81)]] as $query) {
            $this->getJson('/api/mini/v1/albums?'.http_build_query($query))->assertUnprocessable();
        }
        $this->getJson('/api/mini/v1/albums?q=不存在')->assertJsonPath('data.albums.total', 0);
    }
}
