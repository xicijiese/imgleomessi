<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniBaseRuntimeSettings;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class MiniBaseRuntimeSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function document(): array
    {
        return ['version' => '1.0.0', 'content' => '仅隔离测试，不是正式条款',
            'effective_on' => now('Asia/Shanghai')->toDateString(), 'reviewed' => false];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
    }

    public function test_documents_save_and_publish_independently_and_login_still_needs_both(): void
    {
        $this->get('/admin/mini-base-runtime-settings')->assertOk();
        $page = Livewire::test(MiniBaseRuntimeSettings::class)
            ->fillForm($this->document(), 'termsForm')->call('save', 'terms')->assertHasNoErrors();
        $this->assertDatabaseCount('mini_agreement_versions', 1);
        $page->call('publish', 'terms')->assertHasErrors(['data.terms.reviewed']);
        $page->set('data.terms.reviewed', true)->call('publish', 'terms')->assertHasNoErrors();
        $this->assertSame(1, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
        $this->getJson('/api/mini/v1/auth/agreements')->assertStatus(503);
        $page->fillForm($this->document(), 'privacyForm')->set('data.privacy.reviewed', true)
            ->call('publish', 'privacy')->assertHasNoErrors();
        $this->getJson('/api/mini/v1/auth/agreements')->assertOk()->assertJsonCount(2, 'data');
        $this->assertDatabaseCount('mini_config_states', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
    }

    public function test_save_preserves_review_and_does_not_reload_other_unsaved_document(): void
    {
        $page = Livewire::test(MiniBaseRuntimeSettings::class)
            ->fillForm($this->document(), 'termsForm')->set('data.terms.reviewed', true)
            ->set('data.privacy.content', '隐私政策尚未保存的正文')->set('data.privacy.reviewed', true)
            ->call('save', 'terms')->assertHasNoErrors()
            ->assertSet('data.terms.reviewed', true)->assertSet('data.terms.version', '1.0.0')
            ->assertSet('data.privacy.content', '隐私政策尚未保存的正文')->assertSet('data.privacy.reviewed', true);
        $page->call('publish', 'terms')->assertHasNoErrors()->assertSet('data.terms.version', '1.0.0')
            ->assertSet('data.terms.content', $this->document()['content'])->assertSet('drafts.terms.published', true)
            ->assertSee('当前已发布版本：1.0.0');
        $this->assertSame(0, DB::table('mini_agreement_versions')->where('type', 'privacy')->count());
    }

    public function test_editing_reviewed_content_requires_fresh_review_before_publish(): void
    {
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->document(), 'termsForm')
            ->set('data.terms.reviewed', true)->call('save', 'terms')->assertHasNoErrors();
        $page->set('data.terms.content', '已经改过的隔离正文')->assertSet('data.terms.reviewed', false)
            ->call('publish', 'terms')->assertHasErrors(['data.terms.reviewed']);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
        $page->set('data.terms.reviewed', true)->call('publish', 'terms')->assertHasNoErrors();
        $this->assertDatabaseHas('mini_agreement_versions', ['type' => 'terms', 'content' => '已经改过的隔离正文']);
    }

    public function test_published_version_stays_visible_and_new_version_is_explicit_and_independent(): void
    {
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->document(), 'termsForm')
            ->set('data.terms.reviewed', true)->call('publish', 'terms')->assertHasNoErrors();
        $page->set('data.privacy.content', '另一份未保存的编辑')->call('startNewVersion', 'terms')
            ->assertSet('data.terms.version', '')->assertSet('data.terms.content', $this->document()['content'])
            ->assertSet('data.terms.reviewed', false)->assertSet('data.privacy.content', '另一份未保存的编辑');
        $page->set('data.terms.version', '1.0.1')->call('save', 'terms')->assertHasNoErrors();
        $this->assertDatabaseCount('mini_agreement_versions', 2);
        Livewire::test(MiniBaseRuntimeSettings::class)->assertSet('data.terms.version', '1.0.1')
            ->assertSet('published.terms.version', '1.0.0')->assertSee('当前已发布版本：1.0.0');
    }

    public function test_missing_and_invalid_fields_have_chinese_errors_on_the_selected_document_only(): void
    {
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->call('save', 'privacy')
            ->assertHasErrors(['data.privacy.version', 'data.privacy.content'])
            ->assertSee('隐私政策：请填写版本号。')->assertSee('隐私政策：请填写完整正文。')
            ->assertDontSee('validation.required');
        $this->assertFalse($page->instance()->getErrorBag()->has('data.terms.version'));
        $page->fillForm(array_replace($this->document(), ['version' => '版本 一']), 'privacyForm')->call('save', 'privacy')
            ->assertHasErrors(['data.privacy.version'])->assertSee('版本号只能包含英文字母');
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }

    public function test_duplicate_version_and_published_edit_are_rejected_on_correct_document(): void
    {
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->document(), 'privacyForm')
            ->set('data.privacy.reviewed', true)->call('publish', 'privacy')->assertHasNoErrors();
        $page->call('save', 'privacy')->assertHasErrors(['data.privacy.version']);
        $page->call('startNewVersion', 'privacy')->set('data.privacy.version', '1.0.0')->call('save', 'privacy')
            ->assertHasErrors(['data.privacy.version'])->assertSee('隐私政策：该协议版本号已存在，请另建版本。');
        $this->assertDatabaseCount('mini_agreement_versions', 1);
    }

    public function test_stale_edits_cannot_overwrite_or_publish_and_review_is_not_reused_after_reload(): void
    {
        Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->document(), 'privacyForm')->call('save', 'privacy');
        $old = Livewire::test(MiniBaseRuntimeSettings::class)->set('data.privacy.reviewed', true)->call('save', 'privacy');
        Livewire::test(MiniBaseRuntimeSettings::class)->set('data.privacy.content', '较新的隐私正文')->call('save', 'privacy');
        $old->call('publish', 'privacy')->assertHasErrors(['data.privacy.version'])
            ->call('reloadDrafts', 'privacy')->assertSet('data.privacy.reviewed', false)->assertSet('data.privacy.content', '较新的隐私正文');
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
    }

    public function test_future_effective_date_cannot_publish_or_leave_partial_saved_changes(): void
    {
        Livewire::test(MiniBaseRuntimeSettings::class)
            ->fillForm(array_replace($this->document(), ['effective_on' => now('Asia/Shanghai')->addDay()->toDateString(), 'reviewed' => true]), 'privacyForm')
            ->call('publish', 'privacy')->assertHasErrors(['data.privacy.version']);
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }

    public function test_missing_metadata_does_not_auto_migrate_and_invalid_document_type_is_rejected(): void
    {
        Livewire::test(MiniBaseRuntimeSettings::class)->call('save', 'web')->assertNotFound();
        Schema::table('mini_agreement_versions', fn (Blueprint $table) => $table->dropColumn('draft_revision'));
        Livewire::test(MiniBaseRuntimeSettings::class)->call('save', 'terms')->assertSet('ready', false);
        $this->assertFalse(Schema::hasColumn('mini_agreement_versions', 'draft_revision'));
    }

    public function test_editor_and_revoked_admin_cannot_save_or_publish(): void
    {
        $admin = auth()->user();
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->document(), 'termsForm');
        DB::table('users')->where('id', $admin->id)->update(['role' => 'user']);
        $page->call('save', 'terms')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'editor']));
        $this->get('/admin/mini-base-runtime-settings')->assertForbidden();
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }
}
