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

    private function documents(): array
    {
        return collect(['terms', 'privacy'])->mapWithKeys(fn ($type) => [$type => ['version' => 'v1', 'content' => '仅隔离测试，不是正式条款 '.$type,
            'effective_on' => now('Asia/Shanghai')->toDateString(), 'reviewed' => false]])->all();
    }

    public function test_admin_saves_drafts_then_reviews_and_publishes_pair_without_web_changes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->get('/admin/mini-base-runtime-settings')->assertOk();
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->documents())->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('mini_agreement_versions', 2);
        $this->assertSame(0, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
        $page->call('publish')->assertHasFormErrors(['terms.reviewed']);
        $page->set('data.terms.reviewed', true)->set('data.privacy.reviewed', true)->call('publish')->assertHasNoFormErrors();
        $this->assertSame(2, DB::table('mini_agreement_versions')->whereNotNull('published_at')->count());
        $this->assertDatabaseCount('mini_config_states', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
    }

    public function test_missing_metadata_shows_preparation_message_and_does_not_auto_migrate(): void
    {
        Schema::table('mini_agreement_versions', fn (Blueprint $table) => $table->dropColumn('draft_revision'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->get('/admin/mini-base-runtime-settings')->assertOk()->assertSee('小程序账号数据尚未准备好');
        Livewire::test(MiniBaseRuntimeSettings::class)->call('save')->assertSet('ready', false);
        $this->assertFalse(Schema::hasColumn('mini_agreement_versions', 'draft_revision'));
    }

    public function test_editor_and_revoked_admin_cannot_use_admin_actions(): void
    {
        $editor = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $this->actingAs($editor);
        $this->get('/admin/mini-base-runtime-settings')->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $page = Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->documents());
        DB::table('users')->where('id', $admin->id)->update(['role' => 'user']);
        $page->call('save')->assertForbidden();
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }

    public function test_stale_admin_edit_cannot_overwrite_newer_draft_and_new_version_preserves_history(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($this->documents())->call('save');
        $old = Livewire::test(MiniBaseRuntimeSettings::class);
        $new = Livewire::test(MiniBaseRuntimeSettings::class);
        $new->set('data.terms.content', '较新的隔离草稿')->call('save')->assertHasNoFormErrors();
        $old->set('data.terms.content', '过期的覆盖')->call('save')->assertHasFormErrors(['terms.version']);
        $this->assertDatabaseHas('mini_agreement_versions', ['type' => 'terms', 'content' => '较新的隔离草稿']);
        $new->call('startNewVersions')->set('data.terms.version', 'v2')->set('data.privacy.version', 'v2')->call('save')->assertHasNoFormErrors();
        $this->assertDatabaseCount('mini_agreement_versions', 4);
    }

    public function test_future_date_publish_shows_form_error_and_rolls_back_both_drafts(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $data = $this->documents();
        foreach ($data as &$document) {
            $document['effective_on'] = now('Asia/Shanghai')->addDay()->toDateString();
            $document['reviewed'] = true;
        }
        unset($document);
        Livewire::test(MiniBaseRuntimeSettings::class)->fillForm($data)->call('publish')->assertHasFormErrors(['terms.version']);
        $this->assertDatabaseCount('mini_agreement_versions', 0);
        $this->assertSame(0, DB::table('admin_audit_logs')->where('action', 'mini.agreements.published')->count());
    }
}
