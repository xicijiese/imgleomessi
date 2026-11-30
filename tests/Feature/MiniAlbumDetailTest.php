<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Services\PublicAlbumDetail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class MiniAlbumDetailTest extends TestCase
{
    use RefreshDatabase;

    private function photo(array $values = []): Photo
    {
        return Photo::create(array_merge(['title' => '相册中的公开图', 'status' => 'published', 'published_at' => now(),
            'event_date' => '2022-12-18', 'original_key' => 'private/original.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp'], $values));
    }

    public function test_album_uses_web_order_but_twenty_photo_batches_and_does_not_expose_hidden_photos(): void
    {
        $album = Album::create(['title' => '冠军相册', 'slug' => 'champion', 'status' => 'published']);
        for ($i = 0; $i < 23; $i++) { $album->photos()->attach($this->photo()); }
        foreach ([['status' => 'draft'], ['status' => 'archived'], ['copyright_status' => 'restricted'], ['copyright_status' => 'remove_requested']] as $values) { $album->photos()->attach($this->photo($values)); }
        $first = $this->getJson('/api/mini/v1/albums/champion')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.album.count', 23)->assertJsonCount(20, 'data.photos.data');
        $second = $this->getJson('/api/mini/v1/albums/champion?page=2')->assertOk()->assertJsonCount(3, 'data.photos.data')->assertJsonPath('data.photos.has_more', false);
        $this->assertEmpty(array_intersect(array_column($first->json('data.photos.data'), 'id'), array_column($second->json('data.photos.data'), 'id')));
        $web = app(PublicAlbumDetail::class)->payload(Request::create('/albums/champion'), 'champion');
        $this->assertSame(array_slice(array_column($web['photos']['data'], 'uuid'), 0, 20), array_column($first->json('data.photos.data'), 'id'));
        $this->assertSame(24, $web['photos']['meta']['per_page']);
        $this->assertStringNotContainsString('private/original.jpg', $first->getContent());
        $this->assertArrayNotHasKey('comments', $first->json('data'));
        $this->getJson('/api/mini/v1/albums/champion?page=0')->assertUnprocessable();
    }

    public function test_description_is_shared_from_published_album_and_blank_content_is_absent(): void
    {
        $album = Album::create(['title' => '含说明相册', 'slug' => 'described', 'status' => 'published', 'description' => "  决赛影像记录\n来源待持续补充。  "]);
        $album->photos()->attach($this->photo());
        $this->getJson('/api/mini/v1/albums/described')->assertOk()
            ->assertJsonPath('data.album.description', "决赛影像记录\n来源待持续补充。");
        foreach ([null, '', "  \n "] as $description) {
            $album->update(['description' => $description]);
            $this->getJson('/api/mini/v1/albums/described')->assertOk()->assertJsonPath('data.album.description', null);
        }
        $album->update(['description' => '0']);
        $this->getJson('/api/mini/v1/albums/described')->assertOk()->assertJsonPath('data.album.description', '0');
        $album->update(['description' => '不应暴露的说明', 'status' => 'hidden']);
        $this->getJson('/api/mini/v1/albums/described')->assertNotFound()->assertDontSee('不应暴露的说明');
    }

    public function test_hidden_empty_or_emptied_albums_fail_closed(): void
    {
        foreach (['draft', 'hidden', 'published'] as $status) {
            $album = Album::create(['title' => $status, 'slug' => $status, 'status' => $status]);
            $this->getJson('/api/mini/v1/albums/'.$album->slug)->assertNotFound();
        }
        $album = Album::where('slug', 'published')->first(); $photo = $this->photo(); $album->photos()->attach($photo);
        $this->getJson('/api/mini/v1/albums/published')->assertOk();
        $photo->update(['copyright_status' => 'remove_requested']);
        $this->getJson('/api/mini/v1/albums/published')->assertNotFound();
        $this->getJson('/api/mini/v1/albums/missing')->assertNotFound();
    }
}
