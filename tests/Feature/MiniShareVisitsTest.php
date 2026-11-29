<?php
namespace Tests\Feature;

use App\Models\User;
use App\Models\ShareVisit;
use App\Services\MiniShares;
use App\Services\MiniShareVisits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MiniShareVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.wechat_mini.app_id'=>'wx-visit-test','services.wechat_mini.share_environment'=>'develop']);
    }

    private function finish(array $visit, string $device, ?User $visitor = null): array
    {
        for ($i=0;$i<5;$i++) {
            $this->travel(2)->seconds();
            $result=app(MiniShareVisits::class)->tick($visit['id'],$device,$visit['receipt'],true,$visitor);
            $visit['receipt']=$result['receipt'] ?? $visit['receipt'];
        }
        return $result;
    }

    public function test_continuous_ten_seconds_attributes_once_and_repeated_device_is_duplicate(): void
    {
        $owner=User::factory()->create(['status'=>'active']); $visitor=User::factory()->create(['status'=>'active']);
        $code=app(MiniShares::class)->create($owner,'home','home')['code']; $device=(string)Str::uuid();
        $service=app(MiniShareVisits::class); $visit=$service->start($code,$device,$visitor);
        $this->assertDatabaseCount('share_referrals',0);
        $this->assertSame('valid',$this->finish($visit,$device,$visitor)['status']);
        $this->assertSame('duplicate',$this->finish($service->start($code,$device,$visitor),$device,$visitor)['status']);
        $this->assertDatabaseCount('share_referrals',1);
    }

    public function test_self_and_guest_shares_never_generate_rewards(): void
    {
        $owner=User::factory()->create(['status'=>'active']); $service=app(MiniShareVisits::class);
        foreach ([$owner,null] as $actor) {
            $code=app(MiniShares::class)->create($actor,'home','home')['code']; $device=(string)Str::uuid();
            $this->assertSame('excluded',$this->finish($service->start($code,$device,$actor),$device,$actor)['status']);
        }
        $this->assertDatabaseCount('share_referrals',0);
    }

    public function test_hidden_or_long_gap_does_not_accumulate_and_replay_is_rejected(): void
    {
        $code=app(MiniShares::class)->create(null,'home','home')['code']; $device=(string)Str::uuid();
        $visit=$this->postJson('/api/mini/v1/share-visits',['code'=>$code,'device'=>$device])->assertOk()->json('data');
        $url='/api/mini/v1/share-visits/'.$visit['id'].'/tick';
        $this->travel(20)->seconds();
        $result=$this->postJson($url,['device'=>$device,'receipt'=>$visit['receipt'],'visible'=>true])->assertOk()->assertJsonPath('data.seconds',0)->json('data');
        $this->postJson($url,['device'=>$device,'receipt'=>$visit['receipt'],'visible'=>true])->assertConflict();
        $this->travel(2)->seconds();
        $next=$this->postJson($url,['device'=>$device,'receipt'=>$result['receipt'],'visible'=>false])->assertOk()->assertJsonPath('data.seconds',0)->json('data');
        $this->postJson($url,['device'=>(string)Str::uuid(),'receipt'=>$next['receipt'],'visible'=>true])->assertForbidden();
        $this->assertSame(0,ShareVisit::findOrFail($visit['id'])->visible_seconds);
    }

    public function test_different_devices_on_same_account_follow_global_first_attribution(): void
    {
        $owner=User::factory()->create(['status'=>'active']); $visitor=User::factory()->create(['status'=>'active']);
        $code=app(MiniShares::class)->create($owner,'home','home')['code']; $service=app(MiniShareVisits::class);
        foreach ([1,2] as $n) { $device=(string)Str::uuid(); $result=$this->finish($service->start($code,$device,$visitor),$device,$visitor); $this->assertSame($n===1?'valid':'duplicate',$result['status']); }
        $this->assertDatabaseCount('share_referrals',1);
    }

    public function test_login_merge_requires_receipt_preserves_first_attribution_and_excludes_self(): void
    {
        $owner=User::factory()->create(['status'=>'active']); $service=app(MiniShareVisits::class);
        $code=app(MiniShares::class)->create($owner,'home','home')['code']; $device=(string)Str::uuid();
        $visit=$service->start($code,$device,null); $done=$this->finish($visit,$device);
        $this->assertSame('valid',$done['status']);
        $service->merge($visit['id'],$device,$done['receipt'],$owner);
        $this->assertDatabaseHas('share_referrals',['user_id'=>$owner->id,'status'=>'revoked']);
        $service->merge($visit['id'],$device,$done['receipt'],$owner);
        $this->assertDatabaseCount('share_referrals',1);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->merge($visit['id'],(string)Str::uuid(),$done['receipt'],$owner);
    }

    public function test_login_merge_coalesces_two_devices_without_changing_first_owner(): void
    {
        $first=User::factory()->create(['status'=>'active']); $second=User::factory()->create(['status'=>'active']); $visitor=User::factory()->create(['status'=>'active']);
        $service=app(MiniShareVisits::class); $visits=[];
        foreach ([$first,$second] as $owner) {
            $device=(string)Str::uuid();$code=app(MiniShares::class)->create($owner,'home','home')['code'];
            $visit=$service->start($code,$device,null);$done=$this->finish($visit,$device);$visits[]=[$visit['id'],$device,$done['receipt']];
        }
        foreach ($visits as [$id,$device,$receipt]) $service->merge($id,$device,$receipt,$visitor);
        $this->assertDatabaseHas('share_referrals',['user_id'=>$first->id,'status'=>'valid']);
        $this->assertDatabaseHas('share_referrals',['user_id'=>$second->id,'status'=>'merged']);
        $this->assertSame(1,\App\Models\ShareReferral::where('status','valid')->count());
    }

    public function test_fiftieth_valid_visitor_awards_once_and_later_stat_correction_does_not_revoke_badge(): void
    {
        $owner=User::factory()->create(['status'=>'active']); $service=app(MiniShareVisits::class);
        $badge=\App\Models\Badge::create(['name'=>'推广共建','slug'=>'mini-referral-test','rule_type'=>'referrals_count','rule_threshold'=>50,'is_active'=>true]);
        $code=app(MiniShares::class)->create($owner,'home','home')['code'];
        for($i=0;$i<51;$i++) { $device=(string)Str::uuid(); $this->finish($service->start($code,$device,null),$device); }
        $this->assertSame(51,\App\Models\ShareReferral::where('user_id',$owner->id)->where('status','valid')->count());
        $this->assertSame(1,\App\Models\UserBadge::where('user_id',$owner->id)->where('badge_id',$badge->id)->count());
        \App\Models\ShareReferral::where('user_id',$owner->id)->update(['status'=>'revoked']);
        app(\App\Services\BadgeService::class)->evaluate($owner);
        $this->assertDatabaseHas('user_badges',['user_id'=>$owner->id,'badge_id'=>$badge->id,'status'=>'earned']);
    }
}
