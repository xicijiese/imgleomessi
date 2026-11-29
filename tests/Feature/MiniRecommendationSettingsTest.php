<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniRecommendationSettings as RecommendationPage;
use App\Models\Album;
use App\Models\Category;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Services\MiniListSettings;
use App\Services\MiniRecommendationSettings;
use App\Services\PublicAlbumIndex;
use App\Services\PublicPhotoGallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniRecommendationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User { return User::factory()->create(['role' => 'admin', 'status' => 'active']); }

    private function content(): array
    {
        $children = [];
        foreach (Category::ROOT_CATEGORIES as $slug => $title) {
            $root = Category::create(['slug' => $slug, 'name' => $title, 'visibility' => 'public']);
            $children[$slug] = Category::create(['slug' => $slug.'-child', 'name' => $title.'测试', 'visibility' => 'public', 'parent_id' => $root->id]);
        }
        $photos = []; $albums = [];
        for ($i = 0; $i < 9; $i++) {
            $photo = Photo::create(['title' => '影像'.$i, 'status' => 'published', 'published_at' => now()->subDays($i), 'original_key' => 'private/source.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp']);
            if ($i < 3) $photo->categories()->attach($children['scene']);
            $album = Album::create(['title' => '相册'.$i, 'slug' => 'album-'.$i, 'status' => 'published', 'published_at' => now()->subDays($i)]);
            $album->photos()->attach($photo); if ($i < 3) $album->categories()->attach($children['scene']);
            $photos[] = $photo; $albums[] = $album;
        }
        Setting::setValue('home', 'topic_module', ['items' => collect(range(0, 8))->map(fn ($i) => ['enabled' => true, 'title' => '专题'.$i, 'url' => '/topics/topic-'.$i, 'album_ids' => [$albums[$i]->id]])->all()]);
        return [$photos, $albums, $children];
    }

    public function test_pins_are_applied_before_pagination_and_still_obey_filters_without_changing_web(): void
    {
        [$photos, $albums, $children] = $this->content(); $admin = $this->admin();
        $lists = app(MiniListSettings::class); $limits = $lists->defaults();
        foreach (['gallery', 'albums', 'topics'] as $key) $limits[$key]['per_page'] = 2;
        $lists->publish($admin, $limits, 0, 0);
        $webPhotos = app(PublicPhotoGallery::class)->payload(Request::create('/photos'));
        $webAlbums = app(PublicAlbumIndex::class)->payload(Request::create('/albums'));
        $service = app(MiniRecommendationSettings::class); $config = $service->defaults();
        $config['gallery'] = [['id' => $photos[8]->uuid], ['id' => $photos[7]->uuid]];
        $config['albums'] = [['id' => 'album-8', 'x' => 80, 'y' => 20], ['id' => 'album-7', 'x' => 50, 'y' => 50]];
        $config['topics'] = [['id' => 'topic-8', 'x' => 70, 'y' => 30], ['id' => 'topic-7', 'x' => 50, 'y' => 50]];
        $service->save($admin, $config, 0);
        $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid)->assertJsonPath('data.recommendation_version', 0);
        $service->publish($admin, $config, 1, 0);
        $first = $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.photos.data.0.id', $photos[8]->uuid)->assertJsonPath('data.photos.data.1.id', $photos[7]->uuid)->assertJsonPath('data.recommendation_version', 1);
        $second = $this->getJson('/api/mini/v1/photos?page=2&recommendation_version=1')->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid);
        $this->assertEmpty(array_intersect(array_column($first->json('data.photos.data'), 'id'), array_column($second->json('data.photos.data'), 'id')));
        $this->getJson('/api/mini/v1/photos?q=影像0')->assertJsonCount(1, 'data.photos.data')->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid);
        $this->getJson('/api/mini/v1/photos?categories[scene]='.$children['scene']->id)->assertJsonPath('data.photos.total', 3)->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid);
        $this->getJson('/api/mini/v1/albums')->assertJsonPath('data.albums.data.0.slug', 'album-8')->assertJsonPath('data.albums.data.0.focal.x', 80);
        $this->getJson('/api/mini/v1/albums?categories[scene]='.$children['scene']->id)->assertJsonPath('data.albums.total', 3)->assertJsonPath('data.albums.data.0.slug', 'album-2');
        $this->getJson('/api/mini/v1/topics')->assertJsonPath('data.topics.data.0.slug', 'topic-8')->assertJsonPath('data.topics.data.0.focal.y', 30);
        $this->getJson('/api/mini/v1/topics?q=专题0')->assertJsonCount(1, 'data.topics.data')->assertJsonPath('data.topics.data.0.slug', 'topic-0');
        $this->assertSame($webPhotos, app(PublicPhotoGallery::class)->payload(Request::create('/photos')));
        $this->assertSame($webAlbums, app(PublicAlbumIndex::class)->payload(Request::create('/albums')));
        $photos[8]->update(['status' => 'hidden']); $albums[8]->update(['status' => 'hidden']);
        $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.photos.data.0.id', $photos[7]->uuid);
        $this->getJson('/api/mini/v1/albums')->assertJsonPath('data.albums.data.0.slug', 'album-7');
    }

    public function test_category_order_disable_and_public_visibility_are_enforced_without_changing_web(): void
    {
        [, , $children] = $this->content(); $service = app(MiniRecommendationSettings::class); $config = $service->defaults();
        $config['categories'] = array_reverse($config['categories']);
        foreach ($config['categories'] as &$item) if ($item['slug'] === 'year') $item['enabled'] = false; unset($item);
        $service->publish($this->admin(), $config, 0, 0);
        $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.groups.0.slug', 'scene')->assertJsonCount(4, 'data.groups');
        $this->getJson('/api/mini/v1/albums')->assertJsonPath('data.groups.0.slug', 'scene');
        $this->getJson('/api/mini/v1/photos?categories[year]='.$children['year']->id)->assertUnprocessable();
        $children['scene']->update(['visibility' => 'hidden']);
        $this->getJson('/api/mini/v1/photos?categories[scene]='.$children['scene']->id)->assertUnprocessable();
        $this->assertSame(8, count(app(PublicPhotoGallery::class)->payload(Request::create('/photos'))['filter_options']['category_groups']));
        foreach ($config['categories'] as &$item) $item['enabled'] = false; unset($item);
        $service->publish($this->admin(), $config, 1, 1);
        $this->getJson('/api/mini/v1/photos?date_from=2020-01-01')->assertOk()->assertJsonCount(0, 'data.groups');
        $this->getJson('/api/mini/v1/albums')->assertOk()->assertJsonCount(0, 'data.groups');
    }

    public function test_a02_and_a03_caps_are_checked_both_ways_and_old_versions_cannot_paginate(): void
    {
        [$photos] = $this->content(); $admin = $this->admin(); $lists = app(MiniListSettings::class); $service = app(MiniRecommendationSettings::class);
        $config = $service->defaults(); $config['gallery'] = [['id' => $photos[0]->uuid], ['id' => $photos[1]->uuid]];
        $service->publish($admin, $config, 0, 0);
        $this->getJson('/api/mini/v1/photos?page=2&recommendation_version=0')->assertConflict();
        $limit = $lists->defaults(); $limit['gallery']['per_page'] = 1;
        try { $lists->publish($admin, $limit, 0, 0); $this->fail('A02不能低于已发布置顶数'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('data.gallery.per_page', $error->errors()); }
        $service->publish($admin, $service->defaults(), 1, 1); $lists->publish($admin, $limit, 0, 0);
        try { $service->publish($admin, $config, 2, 2); $this->fail('A03不能超过当前A02上限'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('data.gallery', $error->errors()); }
    }

    public function test_invalid_targets_focal_values_and_duplicate_pins_do_not_publish(): void
    {
        [$photos] = $this->content(); $service = app(MiniRecommendationSettings::class); $admin = $this->admin();
        foreach ([['id' => 'missing', 'x' => 50, 'y' => 50], ['id' => 'album-0', 'x' => 101, 'y' => 50]] as $bad) {
            $config = $service->defaults(); $config['albums'] = [$bad];
            try { $service->publish($admin, $config, 0, 0); $this->fail('失效目标或错误焦点不应发布'); }
            catch (ValidationException $error) { $this->assertNotEmpty($error->errors()); }
        }
        $config = $service->defaults(); $config['gallery'] = [['id' => $photos[0]->uuid], ['id' => $photos[0]->uuid]];
        try { $service->publish($admin, $config, 0, 0); $this->fail('重复置顶不应发布'); }
        catch (ValidationException $error) { $this->assertNotEmpty($error->errors()); }

    }

    public function test_all_eight_confirmed_categories_publish_and_filter_real_photos_and_albums(): void
    {
        [$photos, $albums, $children] = $this->content();
        $service = app(MiniRecommendationSettings::class); $config = $service->defaults();
        foreach ($config['categories'] as &$item) $item['enabled'] = true; unset($item);
        foreach (['image-type', 'person-relation', 'source-platform'] as $slug) {
            $photos[0]->categories()->attach($children[$slug]);
            $albums[0]->categories()->attach($children[$slug]);
        }
        $service->publish($this->admin(), $config, 0, 0);
        $this->getJson('/api/mini/v1/photos')->assertOk()->assertJsonCount(8, 'data.groups');
        $this->getJson('/api/mini/v1/albums')->assertOk()->assertJsonCount(8, 'data.groups');
        $query = http_build_query(['categories' => collect($children)->only(['image-type', 'person-relation', 'source-platform'])->map->id->all()]);
        $this->getJson('/api/mini/v1/photos?'.$query)->assertOk()->assertJsonPath('data.photos.total', 1)->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid);
        $this->getJson('/api/mini/v1/albums?'.$query)->assertOk()->assertJsonPath('data.albums.total', 1)->assertJsonPath('data.albums.data.0.slug', 'album-0');
        $children['source-platform']->update(['visibility' => 'hidden']);
        $this->getJson('/api/mini/v1/photos?'.$query)->assertUnprocessable();
        $this->getJson('/api/mini/v1/albums?'.$query)->assertUnprocessable();
    }

    public function test_filament_admin_can_preview_publish_restore_and_non_admin_is_rejected(): void
    {
        $this->content(); $this->actingAs($this->admin());
        $page = Livewire::test(RecommendationPage::class)->call('save')->assertHasNoErrors()->call('publish')->assertHasNoErrors()->assertSet('publishedVersion', 1);
        foreach (['albums', 'topics'] as $key) $page->set('previewKey', $key)->assertHasNoErrors()->assertSet('previewData.schema_version', 1);
        $page->call('publish')->assertHasNoErrors()->assertSet('publishedVersion', 2)->call('restorePrevious')->assertHasNoErrors()->assertSet('publishedVersion', 2);
        $this->get('/admin/mini-recommendation-settings')->assertOk()->assertSee('小程序分类与推荐');
        $this->actingAs(User::factory()->create(['role' => 'editor', 'status' => 'active']))->get('/admin/mini-recommendation-settings')->assertForbidden();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(MiniRecommendationSettings::class)->save(auth()->user(), app(MiniRecommendationSettings::class)->defaults(), 0);
    }
    public function test_recommendation_preview_paginates_and_restarts_after_pin_or_list_settings_change(): void
    {
        [$photos] = $this->content(); $admin = $this->admin(); $this->actingAs($admin);
        $lists = app(MiniListSettings::class); $config = $lists->defaults(); $config['gallery']['per_page'] = 2;
        $lists->publish($admin, $config, 0, 0);
        $page = Livewire::test(RecommendationPage::class)->call('loadPreviewMore')->assertHasNoErrors();
        $this->assertCount(4, $page->get('previewData.photos.data'));
        $page->fillForm(['gallery' => [['id' => $photos[8]->uuid]]])->call('loadPreviewMore')->assertHasNoErrors()->assertSet('previewData.photos.page', 1);
        $this->assertCount(2, $page->get('previewData.photos.data')); $page->assertSet('previewData.photos.data.0.id', $photos[8]->uuid);
        $page->call('loadPreviewMore'); $this->assertCount(4, $page->get('previewData.photos.data'));
        $config['gallery']['per_page'] = 3; $lists->publish($admin, $config, 1, 1);
        $page->call('loadPreviewMore')->assertHasNoErrors()->assertSet('previewData.photos.page', 1);
        $this->assertCount(3, $page->get('previewData.photos.data'));
        $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.photos.data.0.id', $photos[0]->uuid)->assertJsonPath('data.recommendation_version', 0);
    }

}
