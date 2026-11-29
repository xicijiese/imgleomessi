<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniBaseRuntimeSettings;
use App\Models\User;
use App\Services\MiniSiteInfo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniSiteInfoTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_is_private_and_publish_only_exposes_known_fields_without_touching_web(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $service = app(MiniSiteInfo::class); $admin = User::factory()->create(['role' => 'admin']);
        $data = array_replace($service->defaults(), ['lead' => '后台更新的档案简介', 'moderation_note' => '不得公开']);
        $service->write($admin, $data, 0);
        $this->getJson('/api/mini/v1/auth/site-info')->assertOk()->assertJsonPath('data.lead', $service->defaults()['lead'])->assertJsonMissing(['lead' => '后台更新的档案简介']);
        $service->write($admin, $data, 1, 0);
        $this->getJson('/api/mini/v1/auth/site-info')->assertOk()->assertJsonPath('data.lead', '后台更新的档案简介')->assertJsonMissing(['moderation_note' => '不得公开']);
        $this->assertDatabaseCount('settings', 0);
        $this->assertDatabaseHas('mini_config_versions', ['scope' => 'site_info', 'version' => 1]);
        $this->assertDatabaseCount('mini_agreement_versions', 0);
    }

    public function test_existing_nine_field_public_snapshot_gains_recruit_copy_without_republish(): void
    {
        $service = app(MiniSiteInfo::class); $admin = User::factory()->create(['role'=>'admin','status'=>'active']);
        $service->write($admin, $service->defaults(), 0, 0);
        $old = $service->defaults(); unset($old['recruit_intro'], $old['recruit_conditions']);
        DB::table('mini_config_versions')->where('scope','site_info')->update(['payload'=>json_encode($old)]);
        $value = $service->published();
        $this->assertSame($old['email'], $value['email']);
        $this->assertSame($service->defaults()['recruit_intro'], $value['recruit_intro']);
        $this->assertSame(1, $service->state()['version']);
    }
    public function test_stale_admin_or_invalid_contact_never_changes_published_info(): void
    {
        $service = app(MiniSiteInfo::class); $admin = User::factory()->create(['role' => 'admin']);
        $service->write($admin, $service->defaults(), 0, 0);
        try { $service->write($admin, array_replace($service->defaults(), ['email' => 'invalid']), 1, 1); $this->fail(); }
        catch (ValidationException $e) { $this->assertArrayHasKey('email', $e->errors()); }
        try { $service->write($admin, $service->defaults(), 0, 1); $this->fail(); }
        catch (ValidationException $e) { $this->assertArrayHasKey('info', $e->errors()); }
        $this->assertSame(1, $service->state()['revision']);
        $this->assertDatabaseCount('mini_config_versions', 1);
    }

    public function test_admin_page_saves_draft_and_publishes_description_independently_from_agreements(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $page = Livewire::test(MiniBaseRuntimeSettings::class);
        $page->assertSet('info.lead', app(MiniSiteInfo::class)->defaults()['lead']);
        $page->set('info.lead', '真实后台说明')->call('saveInfo')->assertHasNoErrors();
        $this->assertSame(0, app(MiniSiteInfo::class)->state()['version']);
        $page->call('saveInfo', true)->assertHasNoErrors();
        $this->assertSame('真实后台说明', app(MiniSiteInfo::class)->published()['lead']);
        $this->assertDatabaseCount('mini_agreement_versions', 0);
        $this->assertDatabaseCount('mini_agreement_consents', 0);
    }

    public function test_revoked_admin_cannot_publish_and_corrupt_public_payload_is_rejected(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $admin = User::factory()->create(['role' => 'admin']); $service = app(MiniSiteInfo::class);
        $service->write($admin, $service->defaults(), 0, 0);
        $admin->forceFill(['role' => 'user'])->save();
        try { $service->write($admin, $service->defaults(), 1, 1); $this->fail(); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        DB::table('mini_config_versions')->where('scope','site_info')->update(['payload' => '{}']);
        $this->getJson('/api/mini/v1/auth/site-info')->assertServiceUnavailable();
    }

    public function test_agreement_date_is_public_but_draft_metadata_and_review_notes_are_not(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        foreach (['terms','privacy'] as $type) DB::table('mini_agreement_versions')->insert(['channel'=>'mini','type'=>$type,'version'=>'v1','content'=>'隔离测试','content_sha256'=>hash('sha256','隔离测试'),'effective_on'=>'2026-11-01','published_at'=>now()]);
        $this->getJson('/api/mini/v1/auth/agreements')->assertOk()->assertJsonPath('data.0.effective_on','2026-11-01')->assertJsonMissingPath('data.0.draft_revision');
        config(['services.wechat_mini.auth_enabled' => false]);
        $this->getJson('/api/mini/v1/auth/agreements')->assertOk();
        $this->getJson('/api/mini/v1/auth/site-info')->assertOk();
        $this->postJson('/api/mini/v1/auth/wechat', ['code'=>'unused'])->assertServiceUnavailable();
    }
}
