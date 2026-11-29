<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\MiniRuntimeSettings;
use App\Filament\Pages\MiniBaseRuntimeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MiniRuntimeTest extends TestCase
{
 use RefreshDatabase;
 public function test_draft_does_not_pause_content_but_published_maintenance_only_blocks_mini_business(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniRuntimeSettings::class);
  $config=['maintenance'=>true,'message'=>'小程序维护测试'];$service->write($admin,$config,0);
  $this->getJson('/api/mini/v1/home')->assertOk();$service->write($admin,$config,1,0);
  $this->getJson('/api/mini/v1/home')->assertStatus(503)->assertJsonPath('code','MINI_MAINTENANCE')->assertJsonPath('message','小程序维护测试');
  $this->getJson('/api/mini/v1/runtime')->assertOk()->assertJsonPath('data.maintenance',true);
  $this->getJson('/api/mini/v1/auth/site-info')->assertOk();
  $this->postJson('/api/mini/v1/auth/logout')->assertJsonMissing(['code'=>'MINI_MAINTENANCE']);
  $this->get('/login')->assertOk();$this->actingAs($admin)->get('/admin/mini-base-runtime-settings')->assertOk();
  $this->assertDatabaseCount('settings',0);
 }
 public function test_admin_can_restore_only_to_draft_and_stale_or_revoked_admin_cannot_publish(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);
  $page=Livewire::test(MiniBaseRuntimeSettings::class)->set('runtime.maintenance',true)->call('saveRuntime',true)->assertHasNoErrors();
  $stale=Livewire::test(MiniBaseRuntimeSettings::class);
  $page->set('runtime.maintenance',false)->call('saveRuntime',true)->assertHasNoErrors();
  $stale->call('saveRuntime',true)->assertHasErrors(['runtime']);
  $page->call('restoreRuntime')->assertHasNoErrors()->assertSet('runtime.maintenance',true);
  $this->assertFalse(app(MiniRuntimeSettings::class)->published()['maintenance']);
  DB::table('users')->where('id',$admin->id)->update(['role'=>'user']);$page->call('saveRuntime',true)->assertForbidden();
 }
 public function test_broken_published_runtime_fails_closed_without_affecting_admin_or_web_login(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniRuntimeSettings::class);$service->write($admin,$service->defaults(),0,0);
  DB::table('mini_config_versions')->where('scope','runtime')->update(['payload'=>'{}']);
  $this->getJson('/api/mini/v1/home')->assertStatus(503);$this->get('/login')->assertOk();
  $this->actingAs($admin)->get('/admin/mini-base-runtime-settings')->assertOk();
 }

 public function test_maintenance_does_not_block_real_mini_logout(): void
 {
  config(['services.wechat_mini.auth_enabled'=>true,'services.wechat_mini.app_id'=>'wx-runtime-test']);
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);
  $binding=DB::table('wechat_mini_bindings')->insertGetId(['user_id'=>$admin->id,'appid'=>'wx-runtime-test','openid'=>'logout-test']);
  $token=app(\App\Services\MiniAccountTokens::class)->issue($admin,$binding,1)['token'];
  app(MiniRuntimeSettings::class)->write($admin,['maintenance'=>true,'message'=>'维护测试'],0,0);
  $this->withToken($token)->postJson('/api/mini/v1/auth/logout')->assertNoContent();
  $this->assertDatabaseCount('personal_access_tokens',0);
 }
}
