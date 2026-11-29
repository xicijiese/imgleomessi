<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniListSettings as ListPage;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Services\MiniHomeSettings;
use App\Services\MiniListSettings;
use App\Services\PublicAlbumIndex;
use App\Services\PublicPhotoGallery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniListSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User { return User::factory()->create(['role' => 'admin', 'status' => 'active']); }

    private function content(): void
    {
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            Photo::create(['title' => '公开'.$i, 'status' => 'published', 'published_at' => now()->subDays($i), 'event_date' => now()->subDays(10 - $i), 'original_key' => 'private/source.jpg', 'thumbnail_key' => 'photos/derived/test/thumbnail.webp']);
        }
        for ($i = 0; $i < 7; $i++) {
            $album = Album::create(['title' => '相册'.$i, 'slug' => 'album-'.$i, 'status' => 'published', 'published_at' => now()->subDays($i)]);
            $album->photos()->attach(Photo::pluck('id')); $ids[] = $album->id;
        }
        Setting::setValue('home', 'topic_module', ['items' => collect(range(1, 7))->map(fn ($i) => ['enabled' => true, 'title' => '专题'.$i, 'url' => '/topics/topic-'.$i, 'album_ids' => $ids])->all()]);
    }

    public function test_draft_publish_and_restore_are_isolated_and_change_all_five_real_lists(): void
    {
        $this->content();
        $service = app(MiniListSettings::class); $actor = $this->admin();
        $webPhotos = app(PublicPhotoGallery::class)->payload(Request::create('/photos'));
        $webAlbums = app(PublicAlbumIndex::class)->payload(Request::create('/albums'));
        $home = app(MiniHomeSettings::class)->published();
        $config = $service->defaults();
        foreach ($config as &$item) { $item['per_page'] = 2; } unset($item);
        $config['gallery']['sort'] = 'event_asc'; $config['albums']['sort'] = 'published_asc';
        $service->save($actor, $config, 0);
        $this->getJson('/api/mini/v1/photos')->assertJsonCount(7, 'data.photos.data')->assertJsonPath('data.config_version', 0);
        $service->publish($actor, $config, 1, 0);
        foreach (['photos' => 'photos', 'albums' => 'albums', 'topics' => 'topics', 'albums/album-0' => 'photos', 'topics/topic-1' => 'albums'] as $path => $collection) {
            $first = $this->getJson('/api/mini/v1/'.$path)->assertOk()->assertJsonCount(2, 'data.'.$collection.'.data')->assertJsonPath('data.config_version', 1)->assertJsonPath('data.'.$collection.'.next_page', 2);
            $next = $this->getJson('/api/mini/v1/'.$path.'?page=2&config_version=1')->assertOk()->assertJsonCount(2, 'data.'.$collection.'.data');
            $id = $collection === 'photos' ? 'id' : 'slug';
            $this->assertEmpty(array_intersect(array_column($first->json('data.'.$collection.'.data'), $id), array_column($next->json('data.'.$collection.'.data'), $id)));
        }
        $this->getJson('/api/mini/v1/photos')->assertJsonPath('data.filters.sort', 'event_asc');
        $this->getJson('/api/mini/v1/photos?sort=likes_desc')->assertJsonPath('data.filters.sort', 'likes_desc');
        $this->getJson('/api/mini/v1/albums')->assertJsonPath('data.filters.sort', 'published_asc');
        $this->getJson('/api/mini/v1/albums?sort=default')->assertJsonPath('data.filters.sort', 'default');
        $this->assertSame($webPhotos, app(PublicPhotoGallery::class)->payload(Request::create('/photos')));
        $this->assertSame($webAlbums, app(PublicAlbumIndex::class)->payload(Request::create('/albums')));
        $this->assertSame($home, app(MiniHomeSettings::class)->published());
        $service->publish($actor, $service->defaults(), 2, 1);
        $state = $service->restorePrevious($actor, 3, 2);
        $this->assertSame(2, $state['published_version']); $this->assertSame(2, $state['config']['gallery']['per_page']);
        $this->assertSame(20, $service->published()['config']['gallery']['per_page']);
        $this->assertDatabaseCount('mini_config_versions', 2);
        $service->publish($actor, $state['config'], 4, 2);
        $this->getJson('/api/mini/v1/photos')->assertJsonCount(2, 'data.photos.data')->assertJsonPath('data.config_version', 3);
    }

    public function test_stale_pagination_and_editor_cannot_mix_published_versions(): void
    {
        $this->content(); $service = app(MiniListSettings::class); $actor = $this->admin();
        $service->publish($actor, $service->defaults(), 0, 0);
        foreach (['photos', 'albums', 'topics', 'albums/album-0', 'topics/topic-1'] as $path) {
            $this->getJson('/api/mini/v1/'.$path.'?page=2&config_version=0')->assertConflict();
        }
        try { $service->publish($actor, $service->defaults(), 0, 0); $this->fail('旧编辑器不应覆盖'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('data', $error->errors()); }
        $this->assertSame(1, $service->published()['version']); $this->assertDatabaseCount('mini_config_versions', 1);
    }

    public function test_invalid_counts_sorts_and_extra_keys_never_publish(): void
    {
        $service = app(MiniListSettings::class); $actor = $this->admin();
        foreach (MiniListSettings::PAGES as $key => $definition) {
            foreach ([0, -1, 1.5, $definition[2] + 1] as $bad) {
                $config = $service->defaults(); $config[$key]['per_page'] = $bad;
                try { $service->publish($actor, $config, 0, 0); $this->fail('非法数量不应发布'); }
                catch (ValidationException $error) { $this->assertArrayHasKey('data.'.$key.'.per_page', $error->errors()); }
            }
        }
        foreach (['gallery', 'albums', 'topics'] as $key) {
            $config = $service->defaults(); $config[$key]['sort'] = 'unsupported';
            try { $service->publish($actor, $config, 0, 0); $this->fail('非法排序不应发布'); }
            catch (ValidationException $error) { $this->assertNotEmpty($error->errors()); }
        }
        $this->assertDatabaseCount('mini_config_versions', 0);
    }

    public function test_non_admin_cannot_open_or_write_and_guest_cannot_see_draft(): void
    {
        $editor = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $this->get('/admin/mini-list-settings')->assertRedirect();
        $this->actingAs($editor)->get('/admin/mini-list-settings')->assertForbidden();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(MiniListSettings::class)->save($editor, app(MiniListSettings::class)->defaults(), 0);
    }

    public function test_filament_form_preview_save_publish_and_validation_preserve_input(): void
    {
        $this->content(); $this->actingAs($this->admin());
        $page = Livewire::test(ListPage::class)->fillForm(['gallery.per_page' => 2, 'gallery.sort' => 'event_asc'])
            ->call('refreshPreview')->assertHasNoErrors()->assertSet('previewData.photos.data', fn ($data) => count($data) === 2)
            ->call('save')->assertHasNoErrors()->assertSet('revision', 1)->assertSet('publishedVersion', 0)
            ->call('publish')->assertHasNoErrors()->assertSet('publishedVersion', 1);
        foreach (['albums', 'topics', 'album', 'topic'] as $key) {
            $page->set('previewKey', $key)->assertHasNoErrors()->assertSee(MiniListSettings::PAGES[$key][0]);
        }
        $page->fillForm(['gallery.per_page' => 0])->call('publish')->assertHasErrors(['data.gallery.per_page'])->assertSet('data.gallery.per_page', 0);
        $this->actingAs($this->admin())->get('/admin/mini-list-settings')->assertOk()->assertSee('小程序列表配置');
    }

    public function test_missing_content_and_incompatible_published_config_use_safe_empty_or_defaults(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(ListPage::class)->set('previewKey', 'album')->assertSee('暂无可预览的公开内容');
        $service = app(MiniListSettings::class); $service->publish(auth()->user(), $service->defaults(), 0, 0);
        DB::table('mini_config_versions')->where('scope', 'lists')->update(['schema_version' => 99]);
        $this->assertSame(0, $service->published()['version']);
        $this->getJson('/api/mini/v1/photos')->assertOk()->assertJsonCount(0, 'data.photos.data');
    }
    public function test_all_five_preview_pages_load_all_real_results_without_duplicate_or_publish(): void
    {
        $this->content(); $this->actingAs($this->admin());
        foreach (['gallery' => 'photos', 'albums' => 'albums', 'topics' => 'topics', 'album' => 'photos', 'topic' => 'albums'] as $key => $collection) {
            $page = Livewire::test(ListPage::class)->fillForm([$key.'.per_page' => 2])->set('previewKey', $key)->call('refreshPreview')->assertHasNoErrors();
            $this->assertCount(2, $page->get('previewData.'.$collection.'.data'));
            $page->call('loadPreviewMore')->assertHasNoErrors(); $this->assertCount(4, $page->get('previewData.'.$collection.'.data'));
            $page->call('loadPreviewMore')->call('loadPreviewMore')->assertHasNoErrors();
            $items = $page->get('previewData.'.$collection.'.data');
            $this->assertCount(7, $items); $this->assertCount(7, array_unique(array_column($items, $collection === 'photos' ? 'id' : 'slug')));
            $page->assertSet('previewData.'.$collection.'.has_more', false)->call('loadPreviewMore')->assertHasNoErrors();
            $this->assertCount(7, $page->get('previewData.'.$collection.'.data'));
        }
        $this->assertDatabaseCount('mini_config_versions', 0);
    }

    public function test_preview_edit_restarts_first_page_and_failure_keeps_results_for_retry(): void
    {
        $this->content(); $this->actingAs($this->admin());
        $page = Livewire::test(ListPage::class)->fillForm(['topics.per_page' => 2])->set('previewKey', 'topics')->call('refreshPreview')->call('loadPreviewMore');
        $this->assertCount(4, $page->get('previewData.topics.data'));
        $page->fillForm(['topics.per_page' => 3])->call('loadPreviewMore')->assertHasNoErrors();
        $this->assertCount(3, $page->get('previewData.topics.data')); $page->assertSet('previewData.topics.page', 1);
        $this->instance(\App\Services\MiniTopics::class, \Mockery::mock(\App\Services\MiniTopics::class)->shouldReceive('payload')->once()->andThrow(new \RuntimeException('测试读取失败'))->getMock());
        $page->call('loadPreviewMore')->assertSet('previewMoreError', '更多内容暂时未能加载，已展示内容保留，请重试。');
        $this->assertCount(3, $page->get('previewData.topics.data')); $page->assertSet('previewData.topics.page', 1);
        $this->app->forgetInstance(\App\Services\MiniTopics::class);
        $page->call('loadPreviewMore')->assertHasNoErrors()->assertSet('previewMoreError', null)->assertSet('previewData.topics.page', 2);
        $this->assertCount(6, $page->get('previewData.topics.data'));
        $this->assertDatabaseCount('mini_config_versions', 0);
    }

}
