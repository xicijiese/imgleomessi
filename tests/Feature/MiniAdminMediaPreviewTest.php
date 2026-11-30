<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniBannerMedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MiniAdminMediaPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_saved_shortcut_and_banner_previews_use_same_origin_and_return_image_bytes(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $media = app(MiniBannerMedia::class);
        $this->actingAs($admin);
        foreach (['uploadIcon' => 'shortcuts', 'upload' => 'banners'] as $method => $kind) {
            $key = $media->{$method}($admin, UploadedFile::fake()->image('preview.png', 800, 600));
            $url = $media->previewUrl($key);
            $this->assertSame('/admin/mini-media/'.$kind.'/'.basename($key).'/preview', $url);
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertSame(Storage::disk('public')->get($key), $response->streamedContent());
            Storage::disk('public')->assertExists($key);
        }
    }

    public function test_preview_requires_administrator_and_does_not_expose_other_paths(): void
    {
        Storage::fake('public');
        $name = '12345678-1234-1234-1234-123456789012.webp';
        Storage::disk('public')->put('settings/mini-shortcuts/'.$name, 'private-preview');
        $url = '/admin/mini-media/shortcuts/'.$name.'/preview';
        $this->get($url)->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'editor', 'status' => 'active']))->get($url)->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $this->get('/admin/mini-media/originals/'.$name.'/preview')->assertNotFound();
        $this->get('/admin/mini-media/shortcuts/missing.webp/preview')->assertNotFound();
        $this->get('/admin/mini-media/shortcuts/00000000-0000-0000-0000-000000000000.webp/preview')->assertNotFound();
        $this->assertNull(app(MiniBannerMedia::class)->previewUrl('../private/file.webp'));
        $this->assertNull(app(MiniBannerMedia::class)->previewUrl('https://example.invalid/icon.webp'));
    }

    public function test_saved_upload_fields_resolve_same_origin_preview_and_can_remove_without_deleting_history(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $media = app(MiniBannerMedia::class);
        $icon = $media->uploadIcon($admin, UploadedFile::fake()->image('icon.png'));
        $banner = $media->upload($admin, UploadedFile::fake()->image('banner.png'));
        $service = app(\App\Services\MiniHomeSettings::class);
        $config = $service->defaults();
        $config['shortcuts'][0]['icon_key'] = $icon;
        $config['banners'] = [['image_key' => $banner, 'enabled' => true]];
        $service->save($admin, $config, 0);
        $page = \Livewire\Livewire::test(\App\Filament\Pages\MiniHomepageSettings::class);
        $checked = 0;
        foreach ($page->instance()->form->getFlatComponents(withHidden: true) as $component) {
            if (! $component instanceof \Filament\Forms\Components\FileUpload || ! in_array($component->getName(), ['icon_key', 'image_key'], true)) continue;
            $files = $component->getUploadedFiles();
            if (empty($files)) continue;
            $this->assertStringStartsWith('/admin/mini-media/', array_values($files)[0]['url']);
            $component->deleteUploadedFile(array_key_first($files));
            $this->assertEmpty($component->getUploadedFiles());
            $checked++;
        }
        $this->assertSame(2, $checked);
        Storage::disk('public')->assertExists($icon);
        Storage::disk('public')->assertExists($banner);
    }
}
