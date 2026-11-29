<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class MiniConfigRecoveryTest extends TestCase
{
 use RefreshDatabase;
 public function test_every_configuration_draft_is_repairable_without_mutating_published_data_or_revision(): void
 {
  foreach(['home'=>'MiniHomeSettings','lists'=>'MiniListSettings','recommendations'=>'MiniRecommendationSettings','sharing'=>'MiniShareSettings','site_info'=>'MiniSiteInfo','runtime'=>'MiniRuntimeSettings'] as $scope=>$name){
   $service=app('App\\Services\\'.$name);
   DB::table('mini_config_states')->insert(['scope'=>$scope,'draft_revision'=>9,'draft'=>'{broken','published_version'=>null]);
   $state=$service->state();$this->assertSame($service->defaults(),$state['config']);$this->assertSame(9,$state['revision']);
   $this->assertSame('{broken',DB::table('mini_config_states')->where('scope',$scope)->value('draft'));
  }
 }
 public function test_home_list_and_recommendation_public_reads_ignore_unknown_optional_fields_but_reject_future_schema(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);
  foreach(\App\Models\Category::ROOT_CATEGORIES as $slug=>$title) \App\Models\Category::create(['slug'=>$slug,'name'=>$title,'visibility'=>'public']);
  foreach(['home'=>'MiniHomeSettings','lists'=>'MiniListSettings','recommendations'=>'MiniRecommendationSettings'] as $scope=>$name){
   $service=app('App\\Services\\'.$name);$config=$service->defaults();$service->publish($admin,$config,0,0);
   DB::table('mini_config_versions')->where('scope',$scope)->update(['payload'=>json_encode($config+['future_optional'=>['private'=>'not-for-client']])]);
   $this->assertSame(1,$service->published()['version']);$this->assertArrayNotHasKey('future_optional',$service->published()['config']);
   DB::table('mini_config_versions')->where('scope',$scope)->update(['schema_version'=>99]);
   $this->assertSame(0,$service->published()['version']);$this->assertSame($service->defaults(),$service->published()['config']);
  }
 }
 public function test_stale_admin_object_cannot_write_any_legacy_configuration(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);DB::table('users')->where('id',$admin->id)->update(['role'=>'user']);
  foreach(['MiniHomeSettings','MiniListSettings','MiniRecommendationSettings'] as $name){
   $service=app('App\\Services\\'.$name);
   try{$service->save($admin,$service->defaults(),0);$this->fail('撤权后不应保存');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
  }
  $this->assertDatabaseCount('mini_config_states',0);
 }
 public function test_site_info_restore_stays_in_draft_and_history_ui_is_admin_only(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(\App\Services\MiniSiteInfo::class);$one=$service->defaults();$two=array_replace($one,['lead'=>'第二版说明']);
  $service->write($admin,$one,0,0);$service->write($admin,$two,1,1);$service->restore($admin,2,2);
  $this->assertSame($one['lead'],$service->state()['config']['lead']);$this->assertSame($two['lead'],$service->published()['lead']);$this->assertDatabaseCount('mini_config_versions',2);
  $this->actingAs($admin)->get('/admin/mini-base-runtime-settings')->assertOk()->assertSee('最近20条配置发布记录');
  $this->actingAs(User::factory()->create(['role'=>'editor']))->get('/admin/mini-base-runtime-settings')->assertForbidden();
 }

 public function test_corrupt_historical_payload_does_not_overwrite_draft_in_any_scope(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);
  foreach(\App\Models\Category::ROOT_CATEGORIES as $slug=>$title) \App\Models\Category::create(['slug'=>$slug,'name'=>$title,'visibility'=>'public']);
  foreach(['home'=>'MiniHomeSettings','lists'=>'MiniListSettings','recommendations'=>'MiniRecommendationSettings','sharing'=>'MiniShareSettings','site_info'=>'MiniSiteInfo','runtime'=>'MiniRuntimeSettings'] as $scope=>$name){
   $service=app('App\\Services\\'.$name);$method=in_array($scope,['home','lists','recommendations'])?'publish':'write';
   $service->$method($admin,$service->defaults(),0,0);$service->$method($admin,$service->defaults(),1,1);
   DB::table('mini_config_versions')->where('scope',$scope)->where('version',1)->update(['payload'=>'{broken']);
   $before=DB::table('mini_config_states')->where('scope',$scope)->first();
   try { if(in_array($scope,['home','lists','recommendations']))$service->restorePrevious($admin,2,2);else $service->restore($admin,2,2);$this->fail('坏快照不得恢复'); }
   catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('data',$e->errors());}
   $after=DB::table('mini_config_states')->where('scope',$scope)->first();$this->assertSame($before->draft,$after->draft);$this->assertSame((int)$before->draft_revision,(int)$after->draft_revision);$this->assertSame(2,(int)$after->published_version);
  }
 }
}
