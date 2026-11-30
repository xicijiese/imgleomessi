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
        $this->assertStringContainsString('/'.$key, $page->get('previewData')['shortcuts'][0]['icon_url']);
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
}
