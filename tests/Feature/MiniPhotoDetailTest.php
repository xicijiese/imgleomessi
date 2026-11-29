<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Category;
use App\Models\Photo;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniPhotoDetailTest extends TestCase
{
    use RefreshDatabase;

    private function photo(array $values = []): Photo
    {
        return Photo::create(array_merge(['title' => '真实影像', 'status' => 'published', 'published_at' => now(),
            'original_key' => 'private/original.jpg', 'display_key' => 'photos/derived/test/display.webp',
            'width' => 600, 'height' => 400], $values));
    }

    public function test_detail_uses_real_year_public_metadata_and_never_exposes_original_or_hidden_albums(): void
    {
        $photo = $this->photo(['event_date' => '2022']);
        $root = Category::create(['name' => '生涯阶段', 'slug' => 'career-stage', 'visibility' => 'public']);
        $category = Category::create(['name' => '阿根廷', 'slug' => 'argentina', 'parent_id' => $root->id, 'visibility' => 'public']);
        $hidden = Category::create(['name' => '隐藏阶段', 'slug' => 'hidden-stage', 'parent_id' => $root->id, 'visibility' => 'private']);
        $photo->categories()->attach([$category->id, $hidden->id]);
        foreach (['published', 'hidden', 'draft'] as $status) {
            $album = Album::create(['title' => $status, 'slug' => $status, 'status' => $status]);
            $photo->albums()->attach($album);
        }
        $response = $this->getJson('/api/mini/v1/photos/'.$photo->uuid)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.photo.id', $photo->uuid)->assertJsonPath('data.photo.year', '2022')
            ->assertJsonPath('data.photo.event_date', '2022年')->assertJsonPath('data.photo.career_stages', ['阿根廷'])
            ->assertJsonCount(1, 'data.photo.albums')->assertJsonPath('data.photo.albums.0.title', 'published')
            ->assertJsonPath('data.photo.source_platforms', [])->assertJsonPath('data.suggestions', []);
        $this->assertStringNotContainsString('private/original.jpg', $response->getContent());
        $this->assertArrayNotHasKey('source_url', $response->json('data.photo'));
        $photo->update(['event_date' => null]);
        $this->getJson('/api/mini/v1/photos/'.$photo->uuid)->assertJsonPath('data.photo.year', null);
    }

    public function test_nonpublic_photos_fail_closed_and_recommendations_only_include_other_public_matches(): void
    {
        $tag = Tag::create(['name' => '冠军时刻']);
        $photo = $this->photo(); $photo->tags()->attach($tag);
        for ($i = 0; $i < 10; $i++) { $this->photo()->tags()->attach($tag); }
        foreach ([['status' => 'draft'], ['status' => 'archived'], ['copyright_status' => 'restricted'], ['copyright_status' => 'remove_requested']] as $values) {
            $hidden = $this->photo($values); $hidden->tags()->attach($tag);
            $this->getJson('/api/mini/v1/photos/'.$hidden->uuid)->assertNotFound();
        }
        $other = $this->photo();
        $response = $this->getJson('/api/mini/v1/photos/'.$photo->uuid)->assertOk()->assertJsonCount(8, 'data.suggestions');
        $ids = array_column($response->json('data.suggestions'), 'id');
        $this->assertCount(8, array_unique($ids));
        $this->assertNotContains($photo->uuid, $ids); $this->assertNotContains($other->uuid, $ids);
        foreach ($ids as $uuid) { $this->assertSame('published', Photo::where('uuid', $uuid)->value('status')); }
        $photo->update(['copyright_status' => 'restricted']);
        $this->getJson('/api/mini/v1/photos/'.$photo->uuid)->assertNotFound();
        $this->getJson('/api/mini/v1/photos/not-a-uuid')->assertNotFound();
    }

    public function test_media_rechecks_visibility_and_does_not_accept_original_paths_or_missing_display_files(): void
    {
        $photo = $this->photo();
        $url = '/api/mini/v1/photos/'.$photo->uuid.'/media';
        $response = $this->getJson($url.'?path=private/original.jpg')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.id', $photo->uuid);
        $this->assertStringContainsString('/display.webp', $response->json('data.image_url'));
        $this->assertStringNotContainsString('private/original.jpg', $response->getContent());
        $photo->update(['copyright_status' => 'remove_requested']);
        $this->getJson($url)->assertNotFound();
        $photo->update(['copyright_status' => 'unknown', 'display_key' => 'private/original.jpg']);
        $this->getJson($url)->assertNotFound();
        $photo->update(['display_key' => null]);
        $this->getJson($url)->assertNotFound();
    }
}
