<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniHomepageSettings;
use App\Models\User;
use App\Services\MiniBannerMedia;
use App\Services\MiniHomepage;
use App\Services\MiniHomeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniShortcutIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_uploaded_icon_is_square_and_only_public_url_reaches_homepage_and_admin_preview(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $key = app(MiniBannerMedia::class)->uploadIcon($admin, UploadedFile::fake()->image('shortcut.png', 1200, 600));
        $this->assertMatchesRegularExpression('~^settings/mini-shortcuts/[0-9a-f-]{36}\.webp$~', $key);
        $bytes = Storage::disk('public')->get($key);
        $size = getimagesizefromstring($bytes);
        $this->assertSame([512, 512, 'image/webp'], [$size[0], $size[1], $size['mime']]);
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['shortcuts'][0]['icon_key'] = $key;
        $service->save($admin, $config, 0);
        $this->assertEmpty(app(MiniHomepage::class)->payload()['shortcuts'][0]['icon_url'] ?? null);
        $this->actingAs($admin);
        $page = Livewire::test(MiniHomepageSettings::class)->assertHasNoErrors();
        $this->assertStringContainsString('/admin/mini-media/shortcuts/'.basename($key).'/preview', $page->get('previewData')['shortcuts'][0]['icon_url']);
        $service->publish($admin, $config, 1, 0);
        $payload = $this->getJson('/api/mini/v1/home')->assertOk()->json('data.shortcuts');
        $this->assertStringContainsString('/'.$key, $payload[0]['icon_url']);
        $this->assertArrayNotHasKey('icon_key', $payload[0]);
        $this->assertSame('M25', $payload[0]['target']['page']);
        $config['shortcuts'][0]['icon_key'] = null;
        $service->publish($admin, $config, 2, 1);
        $this->assertEmpty(app(MiniHomepage::class)->payload()['shortcuts'][0]['icon_url'] ?? null);
        Storage::disk('public')->assertExists($key);
        $service->restorePrevious($admin, 3, 2);
        $this->assertSame($key, $service->state()['config']['shortcuts'][0]['icon_key']);
    }

    public function test_icon_cannot_reference_external_url_banner_or_missing_file(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $service = app(MiniHomeSettings::class);
        foreach (['https://example.invalid/icon.png', '../private/icon.png', 'settings/mini-banners/'.fake()->uuid().'.webp', 'settings/mini-shortcuts/'.fake()->uuid().'.webp'] as $key) {
            $config = $service->defaults();
            $config['shortcuts'][0]['icon_key'] = $key;
            try {
                $service->publish($admin, $config, 0, 0);
                $this->fail('无效图标不应发布');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertDatabaseCount('mini_config_versions', 0);
    }

    public function test_icon_upload_requires_admin_and_rejects_non_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        try {
            app(MiniBannerMedia::class)->uploadIcon(User::factory()->create(), UploadedFile::fake()->image('icon.png'));
            $this->fail('普通用户不能上传入口图标');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->expectException(ValidationException::class);
        app(MiniBannerMedia::class)->uploadIcon($admin, UploadedFile::fake()->createWithContent('icon.svg', '<svg onload="alert(1)"></svg>'));
    }

    public function test_unsaved_uploaded_icon_can_preview_without_creating_stored_files_or_config(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $page = Livewire::test(MiniHomepageSettings::class);
        $key = array_key_first($page->get('data.shortcuts'));
        $page->set('data.shortcuts.'.$key.'.icon_key', [UploadedFile::fake()->image('new.png', 600, 600)])
            ->call('refreshPreview')->assertHasNoErrors();
        $url = $page->get('previewData')['shortcuts'][0]['icon_url'];
        $this->assertNotEmpty($url);
        $this->assertStringContainsString('livewire', $url);
        $this->assertSame([], Storage::disk('public')->allFiles('settings/mini-shortcuts'));
        $this->assertDatabaseCount('mini_config_states', 0);
        $page->call('save')->assertHasNoErrors();
        $this->assertCount(1, Storage::disk('public')->allFiles('settings/mini-shortcuts'));
    }

    public function test_oversize_image_errors_are_chinese_and_point_to_the_upload_field(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $page = Livewire::test(MiniHomepageSettings::class);
        $key = array_key_first($page->get('data.shortcuts'));
        $path = 'data.shortcuts.'.$key.'.icon_key';
        $page->set($path, [UploadedFile::fake()->image('wide.png', 4097, 16)])->call('save')
            ->assertHasErrors([$path])->assertSee('图片宽和高均不能超过4096像素。')->assertDontSee('validation.dimensions');
        $page->call('publish')->assertHasErrors([$path])->assertSee('图片宽和高均不能超过4096像素。');
        $this->assertDatabaseCount('mini_config_states', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('settings/mini-shortcuts'));
    }

    public function test_unsaved_banner_can_preview_without_writing_media_or_configuration(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $page = Livewire::test(MiniHomepageSettings::class);
        $config = app(MiniHomeSettings::class)->defaults();
        $config['banners'] = [['title' => '未保存轮播', 'enabled' => true]];
        $page->fillForm($config);
        $key = array_key_first($page->get('data.banners'));
        $page->set('data.banners.'.$key.'.image_key', [UploadedFile::fake()->image('banner.png', 800, 600)])
            ->call('refreshPreview')->assertHasNoErrors();
        $this->assertStringContainsString('livewire', $page->get('previewData')['banners'][0]['image_url']);
        $this->assertSame([], Storage::disk('public')->allFiles('settings/mini-banners'));
        $this->assertDatabaseCount('mini_config_states', 0);
    }
}
