<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniHomepageSettings;
use App\Models\User;
use App\Services\MiniHomeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniSocialDialogTest extends TestCase
{
    use RefreshDatabase;

    private function config(): array
    {
        $config = app(MiniHomeSettings::class)->defaults();
        $config['shortcuts'][0] = ['title' => '社交媒体', 'target' => 'SOCIAL', 'enabled' => true,
            'social_title' => '关注我们', 'social_items' => [
                ['platform' => '微博', 'account' => '家里有八个金球', 'enabled' => true],
                ['platform' => '网站', 'account' => 'www.leomessi.cn', 'enabled' => true],
                ['platform' => '停用账号', 'account' => '不公开', 'enabled' => false],
            ]];
        return $config;
    }

    public function test_draft_is_private_and_publish_exposes_enabled_accounts_in_order(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $service = app(MiniHomeSettings::class);
        $config = $this->config();
        $service->save($admin, $config, 0);
        $this->getJson('/api/mini/v1/home')->assertOk()->assertDontSee('家里有八个金球');
        $service->publish($admin, $config, 1, 0);
        $this->getJson('/api/mini/v1/home')->assertOk()
            ->assertJsonPath('data.shortcuts.0.target.page', 'SOCIAL')
            ->assertJsonPath('data.shortcuts.0.target.dialog.title', '关注我们')
            ->assertJsonPath('data.shortcuts.0.target.dialog.items.0.account', '家里有八个金球')
            ->assertJsonCount(2, 'data.shortcuts.0.target.dialog.items')->assertDontSee('不公开');
        $config['shortcuts'][0]['social_items'] = array_reverse($config['shortcuts'][0]['social_items']);
        $service->publish($admin, $config, 2, 1);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.target.dialog.items.0.platform', '网站');
        $service->restorePrevious($admin, 3, 2);
        $this->assertSame('微博', $service->state()['config']['shortcuts'][0]['social_items'][0]['platform']);
    }

    public function test_publish_requires_complete_enabled_accounts_with_chinese_errors(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $config = $this->config();
        $config['shortcuts'][0]['social_items'][0]['account'] = '  ';
        app(MiniHomeSettings::class)->save($admin, $config, 0);
        try {
            app(MiniHomeSettings::class)->publish($admin, $config, 1, 0);
            $this->fail('空账号不能发布');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('账号', implode(' ', $error->validator->errors()->all()));
            $this->assertStringNotContainsString('validation.', $error->getMessage());
        }
        $this->assertDatabaseCount('mini_config_versions', 0);
    }

    public function test_nested_icon_preview_save_publish_and_remove_preserve_history(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        app(MiniHomeSettings::class)->save($admin, $this->config(), 0);
        $this->actingAs($admin);
        $page = Livewire::test(MiniHomepageSettings::class);
        $shortcut = array_key_first($page->get('data.shortcuts'));
        $item = array_key_first($page->get('data.shortcuts.'.$shortcut.'.social_items'));
        $path = 'data.shortcuts.'.$shortcut.'.social_items.'.$item.'.icon_key';
        $page->set($path, [UploadedFile::fake()->image('social.png', 600, 600)])
            ->call('refreshPreview')->assertHasNoErrors();
        $this->assertStringContainsString('livewire', $page->get('previewData')['shortcuts'][0]['target']['dialog']['items'][0]['icon_url']);
        $this->assertSame([], Storage::disk('public')->allFiles('settings/mini-shortcuts'));
        $page->call('save')->assertHasNoErrors()->call('publish')->assertHasNoErrors();
        $key = app(MiniHomeSettings::class)->state()['config']['shortcuts'][0]['social_items'][0]['icon_key'];
        Storage::disk('public')->assertExists($key);
        $this->getJson('/api/mini/v1/home')->assertOk()->assertDontSee('icon_key')->assertJsonPath('data.shortcuts.0.target.dialog.items.0.icon_url', url('storage/'.$key));
        $page->set($path, [])->call('save')->assertHasNoErrors();
        Storage::disk('public')->assertExists($key);
    }

    public function test_other_target_preserves_social_settings_and_does_not_expose_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        app(MiniHomeSettings::class)->save($admin, $this->config(), 0);
        $this->actingAs($admin);
        $page = Livewire::test(MiniHomepageSettings::class);
        $key = array_key_first($page->get('data.shortcuts'));
        $page->set('data.shortcuts.'.$key.'.target', 'M25')->call('publish')->assertHasNoErrors();
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.target.page', 'M25')->assertDontSee('家里有八个金球');
        $this->assertSame('家里有八个金球', app(MiniHomeSettings::class)->state()['config']['shortcuts'][0]['social_items'][0]['account']);
    }

    public function test_invalid_social_icon_and_non_admin_publish_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        foreach (['https://example.invalid/icon.png', 'settings/mini-shortcuts/'.fake()->uuid().'.webp'] as $key) {
            $config = $this->config();
            $config['shortcuts'][0]['social_items'][0]['icon_key'] = $key;
            try {
                app(MiniHomeSettings::class)->publish($admin, $config, 0, 0);
                $this->fail('不能发布无效图标');
            } catch (ValidationException $error) {
                $this->assertStringContainsString('图标', $error->getMessage());
            }
        }
        $this->assertDatabaseCount('mini_config_versions', 0);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(MiniHomeSettings::class)->publish(User::factory()->create(), $this->config(), 0, 0);
    }

    public function test_existing_shortcut_can_choose_social_dialog_with_initial_four_accounts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $page = Livewire::test(MiniHomepageSettings::class);
        $key = array_key_first($page->get('data.shortcuts'));
        $page->set('data.shortcuts.'.$key.'.target', 'SOCIAL')->call('publish')->assertHasNoErrors();
        $this->getJson('/api/mini/v1/home')->assertOk()
            ->assertJsonCount(4, 'data.shortcuts.0.target.dialog.items')
            ->assertJsonPath('data.shortcuts.0.target.dialog.items.0.account', '家里有八个金球');
        $key = array_key_first($page->get('data.shortcuts'));
        $item = array_key_first($page->get('data.shortcuts.'.$key.'.social_items'));
        $page->set('data.shortcuts.'.$key.'.social_items.'.$item.'.account', '更新后的账号');
        $this->assertSame('更新后的账号', $page->get('previewData')['shortcuts'][0]['target']['dialog']['items'][0]['account']);
        $this->getJson('/api/mini/v1/home')->assertJsonPath('data.shortcuts.0.target.dialog.items.0.account', '家里有八个金球');
    }
}
