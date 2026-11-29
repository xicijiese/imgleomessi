<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniHomepageSettings;
use App\Models\Category;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\User;
use App\Services\MiniHomeSettings;
use App\Services\MiniHomepage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MiniHomepageTest extends TestCase
{
    use RefreshDatabase;

    private function photo(array $attributes = []): Photo
    {
        return Photo::create(array_merge(['title' => '公开图片', 'status' => 'published', 'published_at' => now(), 'original_key' => 'private/source.jpg', 'thumbnail_key' => 'variants/thumb.webp', 'display_key' => 'variants/display.webp'], $attributes));
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'status' => 'active']);
    }

    public function test_guest_home_returns_only_public_display_fields_and_preserves_wordpress_route(): void
    {
        $photo = $this->photo();
        $this->photo(['status' => 'draft', 'title' => '草稿']);
        $this->photo(['copyright_status' => 'restricted', 'title' => '受限']);
        $this->photo(['copyright_status' => 'remove_requested', 'title' => '下架申请']);
        $response = $this->getJson('/api/mini/v1/home')->assertOk()
            ->assertJsonPath('data.photos.data.0.id', $photo->uuid)
            ->assertJsonCount(1, 'data.photos.data')->assertJsonPath('data.config_version', 0);
        $this->assertStringNotContainsString('private/source.jpg', $response->getContent());
        $this->assertArrayNotHasKey('original_key', $response->json('data.photos.data.0'));
        $this->getJson('/api/wordpress/v1/health')->assertStatus(401);
        $this->get('/')->assertOk();
    }

    public function test_draft_is_private_publish_is_independent_and_old_editor_cannot_overwrite(): void
    {
        Setting::setValue('home', 'site', ['name' => '原网站']);
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['shortcuts'][0]['title'] = '新入口';
        $admin = $this->admin();
        $service->save($admin, $config, 0);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.title', '关于本站');
        $service->publish($admin, $config, 1, 0);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.title', '新入口')->assertJsonPath('data.config_version', 1);
        $this->assertSame(['name' => '原网站'], Setting::value('home', 'site'));
        try {
            $service->save($admin, $config, 1);
            $this->fail('陈旧草稿不应保存');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('data', $error->errors());
        }
        $this->assertDatabaseCount('mini_config_versions', 1);
        $this->assertDatabaseCount('admin_audit_logs', 2);
    }

    public function test_non_admin_cannot_save_or_publish_even_if_calling_service_directly(): void
    {
        $service = app(MiniHomeSettings::class);
        $this->expectException(HttpException::class);
        $service->publish(User::factory()->create(['role' => 'editor']), $service->defaults(), 0, 0);
    }

    public function test_admin_can_save_and_publish_from_filament_page(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(MiniHomepageSettings::class)->call('save')->assertHasNoErrors()
            ->assertSet('revision', 1)->call('publish')->assertHasNoErrors()->assertSet('publishedVersion', 1);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.config_version', 1);
    }

    public function test_installing_mini_config_tables_on_existing_site_preserves_old_data_and_opens_admin_page(): void
    {
        $admin = $this->admin();
        $photo = $this->photo();
        Setting::setValue('home', 'site', ['name' => '保留原网站设置']);
        $originalUser = $admin->fresh()->getAttributes();
        $originalPhoto = $photo->fresh()->getAttributes();
        Schema::drop('mini_config_versions');
        Schema::drop('mini_config_states');
        DB::table('migrations')->where('migration', '2026_11_17_000001_create_mini_config_versions')->delete();
        $this->assertFalse(Schema::hasTable('mini_config_states'));
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_11_17_000001_create_mini_config_versions.php',
            '--force' => true,
        ])->assertExitCode(0);
        $this->assertTrue(Schema::hasTable('mini_config_states'));
        $this->assertTrue(Schema::hasTable('mini_config_versions'));
        $this->assertSame($originalUser, $admin->fresh()->getAttributes());
        $this->assertSame($originalPhoto, $photo->fresh()->getAttributes());
        $this->assertSame(['name' => '保留原网站设置'], Setting::value('home', 'site'));
        $this->actingAs($admin)->get('/admin/mini-homepage-settings')->assertOk()->assertSee('小程序首页配置');
        $this->get('/')->assertOk();
    }

    public function test_publish_errors_are_visible_and_do_not_discard_admin_input(): void
    {
        $this->actingAs($this->admin());
        $page = Livewire::test(MiniHomepageSettings::class)->fillForm([
            'notices' => [['title' => '待修正公告', 'body' => '保留这段正文', 'enabled' => true, 'start' => '2026-11-18T25:00']],
        ])->call('publish')->assertHasErrors(['data.notices.0.start']);
        $page->assertSee('公告开始时间请使用有效的“年-月-日 时:分”格式。');
        $this->assertSame('保留这段正文', array_values($page->get('data.notices'))[0]['body']);
        $this->assertDatabaseCount('mini_config_states', 0);
        $this->assertDatabaseCount('mini_config_versions', 0);
        $key = array_key_first($page->get('data.notices'));
        $page->set('data.notices.'.$key.'.start', '2026-11-18T12:00')->call('save')->assertHasNoErrors()
            ->assertDontSee('设置尚未保存或发布，请检查以下问题：');
        $this->getJson('/api/mini/v1/home')->assertJsonCount(0, 'data.notices');
    }

    public function test_stale_admin_page_cannot_publish_over_new_draft_and_keeps_its_input(): void
    {
        $firstAdmin = $this->admin();
        $secondAdmin = $this->admin();
        $this->actingAs($secondAdmin);
        $stale = Livewire::test(MiniHomepageSettings::class);
        $config = app(MiniHomeSettings::class)->defaults();
        $config['shortcuts'][0]['title'] = '其他管理员已保存';
        app(MiniHomeSettings::class)->save($firstAdmin, $config, 0);
        $state = $stale->get('data');
        $key = array_key_first($state['shortcuts']);
        $stale->set('data.shortcuts.'.$key.'.title', '保留我的未保存内容')->call('publish')
            ->assertHasErrors(['data'])->assertSee('配置已被其他管理员更新，请重新加载后再操作。')
            ->assertSet('data.shortcuts.'.$key.'.title', '保留我的未保存内容');
        $this->assertSame('其他管理员已保存', app(MiniHomeSettings::class)->state()['config']['shortcuts'][0]['title']);
        $this->assertDatabaseCount('mini_config_versions', 0);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.title', '关于本站');
    }

    public function test_admin_resource_search_follows_target_and_clears_old_selection(): void
    {
        $photo = $this->photo(['title' => '世界冠军照片']);
        Setting::setValue('home', 'topic_module', ['items' => [
            ['title' => '世界杯纪念', 'url' => '/topics/world-cup', 'enabled' => true],
            ['title' => 'World Champions', 'url' => '/topics/champions', 'enabled' => true],
            ['title' => '世界旧专题', 'url' => '/topics/disabled', 'enabled' => false],
        ]]);
        $this->actingAs($this->admin());
        $page = Livewire::test(MiniHomepageSettings::class)->fillForm([
            'banners' => [['photo_id' => $photo->id, 'target' => 'M08', 'resource' => 'world-cup', 'enabled' => true]],
        ]);
        $resource = collect($page->instance()->form->getFlatComponents(withHidden: true))
            ->first(fn ($field) => $field instanceof \Filament\Forms\Components\Select
                && str_contains($field->getStatePath(), '.banners.') && str_ends_with($field->getStatePath(), '.resource'));
        $this->assertNotNull($resource);
        $this->assertSame(['world-cup' => '世界杯纪念'], $resource->getSearchResults('世界'));
        $this->assertSame(['champions' => 'World Champions'], $resource->getSearchResults('world'));
        $this->assertSame('世界杯纪念', $resource->getOptionLabel());
        $targetPath = substr($resource->getStatePath(), 0, -strlen('resource')).'target';
        $resourcePath = $resource->getStatePath();
        $page->set($targetPath, 'M06')->assertSet($resourcePath, null);
        $resource = collect($page->instance()->form->getFlatComponents(withHidden: true))
            ->first(fn ($field) => $field instanceof \Filament\Forms\Components\Select && $field->getStatePath() === $resourcePath);
        $this->assertSame([$photo->uuid => '世界冠军照片'], $resource->getSearchResults('世界'));
        $page->set($resourcePath, $photo->uuid)->set($targetPath, 'M25')->assertSet($resourcePath, null);
    }

    public function test_admin_preview_uses_local_icons_and_matches_native_waterfall_columns(): void
    {
        $this->actingAs($this->admin());
        $preview = app(MiniHomepage::class)->payload();
        $preview['photos']['data'] = [
            ['title' => '长图', 'image_url' => '/test/long.webp', 'width' => 100, 'height' => 300],
            ['title' => '方图', 'image_url' => '/test/square.webp', 'width' => 100, 'height' => 100],
            ['title' => '缺尺寸', 'image_url' => '/test/unknown.webp', 'width' => null, 'height' => null],
        ];
        $page = Livewire::test(MiniHomepageSettings::class)->set('previewData', $preview)
            ->assertSeeHtml('data-mini-icon="share-2"')->assertSeeHtml('data-mini-icon="users-round"');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $columns = (new \DOMXPath($document))->query('//div[@class="mini-preview-photo-column"]');
        $this->assertCount(2, $columns);
        $titles = fn ($column) => array_map(fn ($image) => $image->getAttribute('alt'), iterator_to_array($column->getElementsByTagName('img')));
        $this->assertSame(['长图'], $titles($columns->item(0)));
        $this->assertSame(['方图', '缺尺寸'], $titles($columns->item(1)));
    }

    public function test_pagination_handles_null_dates_and_does_not_repeat_first_batch(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->photo(['published_at' => $i % 2 ? now()->subDay() : null]);
        }
        $first = $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(8, 'data.photos.data');
        $cursor = $first->json('data.photos.next_cursor');
        $second = $this->getJson('/api/mini/v1/home?'.http_build_query(['cursor' => $cursor]))->assertOk()->assertJsonCount(7, 'data.photos.data')->assertJsonPath('data.photos.has_more', false);
        $this->assertEmpty(array_intersect(array_column($first->json('data.photos.data'), 'id'), array_column($second->json('data.photos.data'), 'id')));
        $this->getJson('/api/mini/v1/home?cursor=bad')->assertUnprocessable();
        foreach ([null, true, ['id' => ['bad'], 'mini_order_at' => '2026-11-17 00:00:00'], ['id' => 1]] as $malformed) {
            $this->getJson('/api/mini/v1/home?'.http_build_query(['cursor' => base64_encode(json_encode($malformed))]))->assertUnprocessable();
        }
    }

    public function test_menu_filters_public_category_and_rejects_unconfigured_category(): void
    {
        $root = Category::create(['name' => '场景', 'slug' => 'scene', 'visibility' => 'public']);
        $child = Category::create(['name' => '训练', 'slug' => 'training', 'parent_id' => $root->id, 'visibility' => 'public']);
        $selected = $this->photo();
        $selected->categories()->attach($child);
        $this->photo(['title' => '未分类']);
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['menus'][] = ['title' => '场景', 'category_id' => $root->id, 'enabled' => true];
        $service->publish($this->admin(), $config, 0, 0);
        $this->getJson('/api/mini/v1/home?category_id='.$root->id)->assertOk()->assertJsonCount(1, 'data.photos.data')->assertJsonPath('data.photos.data.0.id', $selected->uuid);
        $this->getJson('/api/mini/v1/home?category_id=99999')->assertUnprocessable();
    }

    public function test_notice_windows_use_beijing_time_and_hidden_targets_are_removed_at_read(): void
    {
        $this->travelTo(Carbon::parse('2026-11-17 08:00:00', 'UTC'));
        $photo = $this->photo();
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['banners'] = [['photo_id' => $photo->id, 'target' => 'M06', 'resource' => $photo->uuid, 'enabled' => true]];
        foreach (['现在' => ['2026-11-17 15:59', '2026-11-17 16:01'], '到期' => [null, '2026-11-17 16:00'], '未开始' => ['2026-11-17 16:01', null]] as $title => [$start, $end]) {
            $config['notices'][] = compact('title', 'start', 'end') + ['body' => '纯文本正文', 'enabled' => true];
        }
        $service->publish($this->admin(), $config, 0, 0);
        $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(1, 'data.notices')->assertJsonPath('data.notices.0.title', '现在')->assertJsonCount(1, 'data.banners');
        $photo->update(['status' => 'archived']);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(0, 'data.banners')->assertJsonCount(0, 'data.photos.data');
    }

    public function test_notice_drafts_withdrawal_restore_and_time_boundaries_do_not_change_web_settings(): void
    {
        $this->travelTo(Carbon::parse('2026-11-18 04:00:00', 'UTC'));
        $webSettings = Setting::query()->orderBy('id')->get()->toArray();
        $service = app(MiniHomeSettings::class);
        $admin = $this->admin();
        $config = $service->defaults();
        $notice = fn (string $title, array $extra = []) => array_merge(['title' => $title, 'body' => '公告正文', 'enabled' => true], $extra);
        $config['notices'] = [
            $notice('第二条排前面'),
            $notice('开始边界', ['start' => '2026-11-18 12:00', 'end' => '2026-11-18 12:01']),
            $notice('已停用', ['enabled' => false]),
            $notice('结束边界', ['end' => '2026-11-18 12:00']),
            $notice('稍后开始', ['start' => '2026-11-18 12:02']),
        ];
        $service->publish($admin, $config, 0, 0);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(2, 'data.notices')
            ->assertJsonPath('data.notices.0.title', '第二条排前面')->assertJsonPath('data.notices.1.title', '开始边界');
        $config['notices'] = [];
        $service->save($admin, $config, $service->state()['revision']);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(2, 'data.notices');
        $service->publish($admin, $config, $service->state()['revision'], 1);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(0, 'data.notices');
        $restored = $service->restorePrevious($admin, $service->state()['revision'], 2);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(0, 'data.notices');
        $service->publish($admin, $restored['config'], $restored['revision'], 2);
        $this->getJson('/api/mini/v1/home')->assertJsonCount(2, 'data.notices');
        $this->travelTo(Carbon::parse('2026-11-18 04:01:00', 'UTC'));
        $this->getJson('/api/mini/v1/home')->assertJsonCount(1, 'data.notices')->assertJsonPath('data.notices.0.title', '第二条排前面');
        $this->travelTo(Carbon::parse('2026-11-18 04:02:00', 'UTC'));
        $this->getJson('/api/mini/v1/home')->assertJsonCount(2, 'data.notices')->assertJsonPath('data.notices.1.title', '稍后开始');
        $this->assertSame($webSettings, Setting::query()->orderBy('id')->get()->toArray());
    }

    public function test_restore_loads_draft_and_only_republication_revalidates_targets(): void
    {
        $admin = $this->admin();
        $service = app(MiniHomeSettings::class);
        $photo = $this->photo();
        $one = $service->defaults();
        $one['banners'] = [['photo_id' => $photo->id, 'title' => '第一版', 'target' => 'M06', 'resource' => $photo->uuid, 'enabled' => true]];
        $service->publish($admin, $one, 0, 0);
        $two = $service->defaults();
        $service->publish($admin, $two, 1, 1);
        $state = $service->restorePrevious($admin, 2, 2);
        $this->assertSame(2, $state['published_version']);
        $this->assertDatabaseCount('mini_config_versions', 2);
        $this->assertSame([], $service->published()['config']['banners']);
        $photo->update(['copyright_status' => 'restricted']);
        $this->expectException(ValidationException::class);
        $service->publish($admin, $state['config'], 3, 2);
    }

    public function test_publish_rejects_external_targets_and_invalid_notice_without_mutation(): void
    {
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['shortcuts'][0]['target'] = 'https://example.com';
        try {
            $service->publish($this->admin(), $config, 0, 0);
            $this->fail('不能发布外部地址');
        } catch (ValidationException) {
            $this->assertDatabaseCount('mini_config_versions', 0);
        }
        $config = $service->defaults();
        $config['notices'][] = ['title' => '时间错误', 'body' => '正文', 'enabled' => true, 'start' => '2026-11-18 10:00', 'end' => '2026-11-17 10:00'];
        $this->expectException(ValidationException::class);
        $service->publish($this->admin(), $config, 0, 0);
    }
}
