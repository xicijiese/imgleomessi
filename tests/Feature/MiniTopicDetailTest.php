<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniTopicDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_topic_only_returns_public_albums_in_curated_order_and_never_featured_images(): void
    {
        $ids = [];
        $photo = Photo::create(['title' => '公开', 'status' => 'published', 'original_key' => 'private/original.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp']);
        for ($i = 0; $i < 14; $i++) {
            $album = Album::create(['title' => '相册'.$i, 'slug' => 'album-'.$i, 'status' => 'published']);
            $album->photos()->attach($photo); $ids[] = $album->id;
        }
        $ids = array_reverse($ids);
        $hidden = Album::create(['title' => '隐藏', 'slug' => 'hidden', 'status' => 'hidden']); $hidden->photos()->attach($photo);
        $ids[] = $hidden->id;
        Setting::setValue('home', 'topic_module', ['items' => [['enabled' => true, 'title' => '主题', 'url' => '/topics/test', 'album_ids' => $ids, 'photo_ids' => [$photo->id], 'description' => '导读']]]);
        $first = $this->getJson('/api/mini/v1/topics/test')->assertOk()->assertJsonPath('data.topic.count', 14)->assertJsonCount(12, 'data.albums.data')->assertJsonPath('data.albums.data.0.slug', 'album-13');
        $this->assertArrayNotHasKey('photos', $first->json('data'));
        $this->assertStringNotContainsString('private/original.jpg', $first->getContent());
        $this->getJson('/api/mini/v1/topics/test?page=2')->assertJsonCount(2, 'data.albums.data')->assertJsonPath('data.albums.has_more', false);
        $this->getJson('/api/mini/v1/topics/test?page=0')->assertUnprocessable();
        Setting::setValue('home', 'topic_module', ['items' => [['enabled' => false, 'title' => '主题', 'url' => '/topics/test']]]);
        $this->getJson('/api/mini/v1/topics/test')->assertNotFound();
    }
    public function test_enabled_topic_without_albums_stays_readable_and_missing_topic_is_not_found(): void
    {
        Setting::setValue('home', 'topic_module', ['items' => [['enabled' => true, 'title' => '整理中', 'url' => '/topics/empty', 'description' => '<p>真实导读</p>']]]);
        $this->getJson('/api/mini/v1/topics/empty')->assertOk()->assertJsonPath('data.topic.title', '整理中')
            ->assertJsonPath('data.topic.description', '真实导读')->assertJsonPath('data.topic.count', 0)
            ->assertJsonCount(0, 'data.albums.data')->assertJsonPath('data.albums.has_more', false);
        $this->getJson('/api/mini/v1/topics/missing')->assertNotFound();
    }

}
