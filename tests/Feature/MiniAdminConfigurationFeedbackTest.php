<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Photo;
use App\Models\User;
use App\Services\MiniHomepage;
use App\Services\MiniHomeSettings;
use App\Services\MiniSiteInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MiniAdminConfigurationFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_blank_contact_details_publish_as_empty_without_restoring_private_defaults(): void
    {
        $service = app(MiniSiteInfo::class);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $data = array_fill_keys(array_keys($service->defaults()), '');
        $service->write($admin, $data, 0, 0);
        $this->assertSame($data, $service->published());
        $service->write($admin, $data, 1);
        $this->assertSame('', $service->state()['config']['email']);
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_invalid_contact_email_has_a_chinese_message(): void
    {
        $service = app(MiniSiteInfo::class);
        try {
            $service->write(User::factory()->create(['role' => 'admin', 'status' => 'active']), array_replace($service->defaults(), ['email' => 'invalid']), 0);
            $this->fail('错误邮箱不应保存');
        } catch (ValidationException $error) {
            $this->assertSame('公开联系邮箱格式不正确。', $error->errors()['email'][0]);
        }
    }

    public function test_three_and_five_shortcuts_can_be_saved_and_published(): void
    {
        $service = app(MiniHomeSettings::class);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $data = $service->defaults();
        $data['shortcuts'] = array_slice($data['shortcuts'], 0, 3);
        $service->publish($admin, $data, 0, 0);
        $this->assertCount(3, app(MiniHomepage::class)->payload()['shortcuts']);
        $data['shortcuts'][] = ['title' => '图库', 'target' => 'M02', 'enabled' => true];
        $data['shortcuts'][] = ['title' => '专题', 'target' => 'M04', 'enabled' => true];
        $service->publish($admin, $data, 1, 1);
        $this->assertCount(5, app(MiniHomepage::class)->payload()['shortcuts']);
    }

    public function test_all_menu_stays_last_and_latest_photos_are_default_even_without_an_all_menu(): void
    {
        $root = Category::create(['name' => '生涯阶段', 'slug' => 'career-stage', 'visibility' => 'public']);
        $child = Category::create(['name' => '纽维尔老男孩', 'slug' => 'newells', 'visibility' => 'public', 'parent_id' => $root->id]);
        $photo = Photo::create(['title' => '最新公开照片', 'status' => 'published', 'published_at' => now(), 'display_key' => 'variants/display.webp']);
        $config = app(MiniHomeSettings::class)->defaults();
        $config['menus'] = [['title' => '2003年之前', 'category_id' => $child->id, 'enabled' => true]];
        $home = app(MiniHomepage::class)->payload(preview: $config);
        $this->assertSame(0, $home['selected_category_id']);
        $this->assertSame('全部', array_last($home['menus'])['title']);
        $this->assertSame($photo->uuid, $home['photos']['data'][0]['id']);
        $filtered = app(MiniHomepage::class)->payload($child->id, preview: $config);
        $this->assertSame([], $filtered['photos']['data']);
    }

    public function test_category_choices_group_public_children_in_natural_order_without_root_options(): void
    {
        $root = Category::create(['name' => '年份', 'slug' => 'year', 'visibility' => 'public']);
        $ten = Category::create(['name' => '2010', 'slug' => '2010', 'visibility' => 'public', 'parent_id' => $root->id]);
        $two = Category::create(['name' => '2002', 'slug' => '2002', 'visibility' => 'public', 'parent_id' => $root->id]);
        $hidden = Category::create(['name' => '隐藏', 'slug' => 'hidden', 'visibility' => 'hidden', 'parent_id' => $root->id]);
        $options = app(MiniHomepage::class)->menuCategoryChoices();
        $this->assertSame([$two->id, $ten->id], array_keys($options['年份']));
        $this->assertSame('年份 / 2002', $options['年份'][$two->id]);
        $this->assertArrayNotHasKey($root->id, $options['年份']);
        $this->assertArrayNotHasKey($hidden->id, $options['年份']);
    }

    public function test_external_shortcut_publishes_only_valid_https_domain_targets(): void
    {
        $service = app(MiniHomeSettings::class);
        $config = $service->defaults();
        $config['shortcuts'][0] = ['title' => '外部站点', 'target' => 'WEB', 'external_url' => 'https://example.com/page?a=1', 'enabled' => true];
        $service->publish(User::factory()->create(['role' => 'admin', 'status' => 'active']), $config, 0, 0);
        $this->assertSame(['page' => 'WEB', 'url' => 'https://example.com/page?a=1'], app(MiniHomepage::class)->payload()['shortcuts'][0]['target']);
        foreach (['javascript:alert(1)', 'http://example.com', 'https://127.0.0.1/', 'https://user:pass@example.com/'] as $url) {
            $this->assertNull(app(MiniHomepage::class)->target('WEB', $url));
        }
    }

    public function test_photo_options_can_load_older_images_show_thumbnails_and_escape_titles(): void
    {
        for ($i = 0; $i < 55; $i++) {
            $photo = Photo::create(['title' => '<script>图片'.$i.'</script>', 'status' => 'published', 'published_at' => now(), 'display_key' => 'variants/display.webp', 'thumbnail_key' => 'variants/thumb.webp']);
            if ($i === 0) $oldest = $photo;
        }
        $choices = \App\Services\MiniAdminPhotoChoices::options();
        $this->assertCount(50, $choices);
        $this->assertArrayNotHasKey($oldest->uuid, $choices);
        $this->assertArrayHasKey($oldest->uuid, \App\Services\MiniAdminPhotoChoices::options('', 100));
        $label = \App\Services\MiniAdminPhotoChoices::label($oldest->uuid);
        $this->assertStringContainsString('<img ', $label);
        $this->assertStringContainsString('&lt;script&gt;', $label);
        $this->assertStringNotContainsString('<script>', $label);
        $this->assertStringNotContainsString('original', $label);
    }

    public function test_share_material_preview_follows_the_selected_draft_without_content_cover_masking_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $photo = Photo::create(['title' => '指定封面', 'status' => 'published', 'published_at' => now(), 'display_key' => 'variants/chosen.webp']);
        $page = \Livewire\Livewire::test(\App\Filament\Pages\MiniAppearanceShareSettings::class)
            ->set('data.defaults.photo.title', '备用素材新标题')->set('data.defaults.photo.cover', $photo->uuid)
            ->call('followMaterial', 'defaults.photo')->assertSet('previewType', 'photo')->assertSet('preview.title', '备用素材新标题');
        $this->assertStringContainsString('chosen.webp', $page->get('preview.image_url'));
        $this->assertDatabaseCount('mini_config_states', 0);
    }

    public function test_saving_dedicated_share_material_keeps_preview_on_the_same_content(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $photo = Photo::create(['title' => '公开照片', 'status' => 'published', 'published_at' => now(), 'display_key' => 'variants/chosen.webp']);
        $page = \Livewire\Livewire::test(\App\Filament\Pages\MiniAppearanceShareSettings::class)->fillForm(['overrides' => [
            ['enabled' => true, 'type' => 'photo', 'key' => $photo->uuid, 'title' => '正在编辑的专属素材', 'cover' => null, 'x' => 50, 'y' => 50],
        ]]);
        $key = array_key_first($page->get('data.overrides'));
        $page->call('followMaterial', 'overrides.'.$key)->call('save')->assertHasNoErrors()
            ->assertSet('preview.title', '正在编辑的专属素材')->assertSet('previewType', 'photo');
        $this->assertDatabaseCount('mini_config_versions', 0);
    }
}
