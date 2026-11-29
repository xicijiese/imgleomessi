<?php
namespace Tests\Feature;
use App\Models\User;
use App\Models\ShareLink;
use App\Models\ShareReferral;
use App\Models\ShareEvent;
use App\Models\UserLoginHistory;
use App\Filament\Pages\SharePromotions;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Resources\UserLoginHistories\Pages\ManageUserLoginHistories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MiniChannelAdminTest extends TestCase
{
 use RefreshDatabase;
 private function admin(): void { $this->actingAs(User::factory()->create(['role'=>'admin','status'=>'active'])); }
 public function test_share_source_filters_metrics_links_attribution_and_audit_consistently(): void
 {
  $this->admin();$links=[];
  foreach(['copy_link','mini_friend','unrecorded'] as $channel){$link=ShareLink::create(['code'=>str_repeat(substr($channel,0,1),24),'reuse_key'=>hash('sha256',$channel),'target_type'=>'home','target_key'=>'home','channel'=>$channel]);$links[$channel]=$link;$ref=ShareReferral::create(['share_link_id'=>$link->id]);ShareEvent::create(['share_referral_id'=>$ref->id,'event'=>'merged','reason'=>'隔离审计']);}
  $page=Livewire::test(SharePromotions::class);$this->assertSame(3,$page->instance()->metrics()['links']);
  foreach(['mini'=>'mini_friend','web'=>'copy_link','unknown'=>'unrecorded'] as $source=>$channel){
   $page->set('source',$source);$metrics=$page->instance()->metrics();$this->assertSame(1,$metrics['links']);$this->assertSame(1,$metrics['effective']);$this->assertSame($channel,$metrics['channels'][0]['channel']);
   $page->call('selectTab','links')->assertCanSeeTableRecords([$links[$channel]])->assertCanNotSeeTableRecords(array_values(array_filter($links,fn($link)=>$link->id!==$links[$channel]->id)));
   $page->call('selectTab','visits')->assertCountTableRecords(1);
   $page->call('selectTab','events')->assertCountTableRecords(1);
  }
  $this->assertDatabaseCount('share_links',3);$this->assertDatabaseCount('share_referrals',3);
 }
 public function test_registration_source_filters_accounts_without_duplicating_bound_users(): void
 {
  $this->admin();$mini=User::factory()->create(['registration_channel'=>'mini']);$web=User::factory()->create(['registration_channel'=>'web']);$unknown=User::factory()->create(['registration_channel'=>null]);
  Livewire::test(ManageUsers::class)->filterTable('registration_channel','mini')->assertCanSeeTableRecords([$mini])->assertCanNotSeeTableRecords([$web,$unknown]);
  Livewire::test(ManageUsers::class)->filterTable('registration_channel','unknown')->assertCanSeeTableRecords([$unknown])->assertCanNotSeeTableRecords([$web,$mini]);
 }
 public function test_login_events_keep_one_account_and_history_unknown_is_not_assigned_to_web(): void
 {
  $this->admin();$user=User::factory()->create();$events=[];
  foreach(['mini','web','web_admin',null] as $channel)$events[]=UserLoginHistory::create(['user_id'=>$user->id,'channel'=>$channel,'logged_in_at'=>now()]);
  Livewire::test(ManageUserLoginHistories::class)->filterTable('channel','mini')->assertCanSeeTableRecords([$events[0]])->assertCanNotSeeTableRecords([$events[1],$events[2],$events[3]]);
  Livewire::test(ManageUserLoginHistories::class)->filterTable('channel','unknown')->assertCanSeeTableRecords([$events[3]])->assertCanNotSeeTableRecords([$events[0],$events[1],$events[2]]);
  $this->assertDatabaseCount('user_login_histories',4);
 }
 public function test_non_admin_cannot_view_sensitive_channel_statistics(): void
 {
  $this->actingAs(User::factory()->create(['role'=>'editor','status'=>'active']));
  $this->get('/admin/share-promotions')->assertForbidden();
  $this->get('/admin/user-login-histories')->assertForbidden();
 }
}
