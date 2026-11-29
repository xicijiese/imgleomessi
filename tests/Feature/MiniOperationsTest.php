<?php
namespace Tests\Feature;
use App\Models\Photo;use App\Models\Setting;use App\Models\User;
use App\Services\MiniHomeSettings;use App\Services\MiniShares;
use App\Filament\Pages\MiniHomepageSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;use Illuminate\Support\Facades\DB;use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;use Livewire\Livewire;use Tests\TestCase;
class MiniOperationsTest extends TestCase
{
 use RefreshDatabase;
 public function test_notice_date_error_returns_to_uuid_field_without_losing_admin_input(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);
  Livewire::test(MiniHomepageSettings::class)->set('data.notices', ['notice-row' => ['title'=>'公告','body'=>'正文','enabled'=>true,'start'=>'invalid-date']])
   ->call('publish')->assertHasErrors(['data.notices.notice-row.start'])->assertSet('data.notices.notice-row.start','invalid-date');
  $this->assertDatabaseCount('mini_config_versions',0);
 }
 public function test_banner_order_disable_and_empty_output_follow_published_configuration(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$one=$this->photo();$two=$this->photo();$service=app(MiniHomeSettings::class);$config=$service->defaults();
  $config['banners']=[['photo_id'=>$two->id,'title'=>'第二张排前','target'=>'M03','enabled'=>true],['photo_id'=>$one->id,'title'=>'第一张排后','target'=>'M04','enabled'=>true]];
  $service->publish($admin,$config,0,0);$this->getJson('/api/mini/v1/home')->assertJsonCount(2,'data.banners')->assertJsonPath('data.banners.0.title','第二张排前')->assertJsonPath('data.banners.0.target.page','M03')->assertJsonPath('data.banners.1.target.page','M04');
  $config['banners'][0]['enabled']=false;$service->publish($admin,$config,1,1);$this->getJson('/api/mini/v1/home')->assertJsonCount(1,'data.banners')->assertJsonPath('data.banners.0.title','第一张排后');
  $config['banners'][1]['enabled']=false;$service->publish($admin,$config,2,2);$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners');
 }
 public function test_admin_invalid_banner_target_is_reported_at_its_field_and_keeps_input(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);$photo=$this->photo();
  $config=app(MiniHomeSettings::class)->defaults();$config['banners']=[['photo_id'=>$photo->id,'target'=>'M06','resource'=>'missing-photo','enabled'=>true]];
  Livewire::test(MiniHomepageSettings::class)->fillForm($config)->call('publish')->assertHasErrors(['data.banners.0.resource'])->assertSet('data.banners.0.resource','missing-photo');
  $this->assertDatabaseCount('mini_config_versions',0);
 }
 public function test_banner_without_navigation_stays_visible_but_cannot_hide_an_invalid_target(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$photo=$this->photo();$service=app(MiniHomeSettings::class);
  $config=$service->defaults();$config['banners']=[['photo_id'=>$photo->id,'enabled'=>true]];
  $service->publish($admin,$config,0,0);
  $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(1,'data.banners')->assertJsonMissingPath('data.banners.0.target');
  $config['banners'][0]['resource']=$photo->uuid;
  try{$service->publish($admin,$config,1,1);$this->fail('不跳转不能保留隐藏关联');}catch(ValidationException){$this->assertSame(1,$service->state()['published_version']);}
  $photo->update(['copyright_status'=>'restricted']);$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners');
 }
 public function test_admin_upload_control_processes_file_before_publishing_and_keeps_web_settings(): void
 {
  Storage::fake('public');$admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);
  $before=Setting::query()->get()->toArray();$config=app(MiniHomeSettings::class)->defaults();
  $config['banners']=[['image_key'=>[\Illuminate\Http\UploadedFile::fake()->image('运营.png',900,600)],'target'=>'M02','enabled'=>true]];
  Livewire::test(MiniHomepageSettings::class)->fillForm($config)->call('publish')->assertHasNoErrors();
  $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(1,'data.banners');
  $key=app(MiniHomeSettings::class)->state()['config']['banners'][0]['image_key'];
  Storage::disk('public')->assertExists($key);$this->assertDatabaseCount('photos',0);$this->assertSame($before,Setting::query()->get()->toArray());
 }
 public function test_dedicated_banner_upload_publish_remove_and_restore_preserve_gallery_and_history(): void
 {
  Storage::fake('public');$admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);
  $photo=$this->photo();Storage::disk('public')->put($photo->original_key,'图库原件');
  $key=app(\App\Services\MiniBannerMedia::class)->upload($admin,\Illuminate\Http\UploadedFile::fake()->image('banner.png',2400,1200));
  $this->assertStringStartsWith('settings/mini-banners/',$key);$this->assertDatabaseCount('photos',1);
  $info=getimagesizefromstring(Storage::disk('public')->get($key));$this->assertSame([2048,1024,'image/webp'],[$info[0],$info[1],$info['mime']]);
  $service=app(MiniHomeSettings::class);$config=$service->defaults();$config['banners']=[['image_key'=>$key,'target'=>'M06','resource'=>$photo->uuid,'enabled'=>true]];
  $form=$config;$form['banners'][0]['image_key']=['existing'=>$key];
  Livewire::test(MiniHomepageSettings::class)->fillForm($form)->call('publish')->assertHasNoErrors();
  $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(1,'data.banners')->assertJsonPath('data.banners.0.image_url',url('/storage/'.$key));
  $service->publish($admin,$service->defaults(),1,1);$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners');
  Storage::disk('public')->assertExists([$key,$photo->original_key]);
  $restored=$service->restorePrevious($admin,2,2);$service->publish($admin,$restored['config'],$restored['revision'],2);
  $this->getJson('/api/mini/v1/home')->assertJsonCount(1,'data.banners');
  $photo->update(['copyright_status'=>'restricted']);$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners');
  Storage::disk('public')->assertExists([$key,$photo->original_key]);
 }
 public function test_banner_upload_rejects_non_admin_invalid_content_and_oversized_images(): void
 {
  Storage::fake('public');$media=app(\App\Services\MiniBannerMedia::class);$admin=User::factory()->create(['role'=>'admin','status'=>'active']);
  foreach ([\Illuminate\Http\UploadedFile::fake()->createWithContent('fake.jpg','<script>invalid</script>'),\Illuminate\Http\UploadedFile::fake()->image('large.jpg',4097,10),\Illuminate\Http\UploadedFile::fake()->image('large-file.jpg')->size(5121)] as $file) {
   try{$media->upload($admin,$file);$this->fail('非法图片不能上传');}catch(ValidationException){}
  }
  $this->assertSame([],Storage::disk('public')->allFiles());
  $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
  $media->upload(User::factory()->create(),\Illuminate\Http\UploadedFile::fake()->image('banner.jpg'));
 }
 public function test_dedicated_banner_cannot_reference_gallery_paths_missing_files_or_two_sources(): void
 {
  Storage::fake('public');$admin=User::factory()->create(['role'=>'admin','status'=>'active']);$photo=$this->photo();$service=app(MiniHomeSettings::class);
  $key=app(\App\Services\MiniBannerMedia::class)->upload($admin,\Illuminate\Http\UploadedFile::fake()->image('banner.jpg'));
  foreach ([['image_key'=>$photo->original_key],['image_key'=>'settings/mini-banners/00000000-0000-0000-0000-000000000000.webp'],['image_key'=>$key,'photo_id'=>$photo->id]] as $source) {
   $config=$service->defaults();$config['banners']=[array_merge($source,['target'=>'M02','enabled'=>true])];
   try{$service->publish($admin,$config,0,0);$this->fail('无效来源不能发布');}catch(ValidationException){$this->assertSame(0,$service->state()['published_version']);}
  }
 }
 private function photo(): Photo {return Photo::create(['title'=>'联验图','status'=>'published','published_at'=>now(),'original_key'=>'private/operations-original.jpg','thumbnail_key'=>'photos/test/thumb.webp','display_key'=>'photos/test/display.webp']);}
 public function test_actual_admin_publish_controls_home_quantities_and_carousel_without_changing_web(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$this->actingAs($admin);for($i=0;$i<12;$i++)$this->photo();
  $items=[];$topics=[];for($i=0;$i<5;$i++){$items[]=['title'=>'专题'.$i,'url'=>'/topics/topic'.$i,'enabled'=>true];$topics[]=['slug'=>'topic'.$i,'enabled'=>true];}Setting::setValue('home','topic_module',['items'=>$items]);
  $config=app(MiniHomeSettings::class)->defaults();$config['topics']=$topics;$config['display']=['photos'=>3,'topics'=>2,'autoplay'=>false,'interval'=>3000];
  $before=Setting::query()->get()->toArray();$page=Livewire::test(MiniHomepageSettings::class)->fillForm($config)->call('publish')->assertHasNoErrors();
  $this->getJson('/api/mini/v1/home')->assertOk()->assertJsonCount(3,'data.photos.data')->assertJsonCount(2,'data.topics')->assertJsonPath('data.carousel.autoplay',false)->assertJsonPath('data.carousel.interval',3000);
  $page->set('data.display.photos',6)->call('save')->assertHasNoErrors();$this->getJson('/api/mini/v1/home')->assertJsonCount(3,'data.photos.data');
  $page->call('publish')->assertHasNoErrors();$this->getJson('/api/mini/v1/home')->assertJsonCount(6,'data.photos.data');$this->assertSame($before,Setting::query()->get()->toArray());
 }
 public function test_old_home_snapshot_gets_bounded_defaults_and_invalid_limits_cannot_publish(): void
 {
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniHomeSettings::class);$config=$service->defaults();$service->publish($admin,$config,0,0);
  unset($config['display']);DB::table('mini_config_versions')->where('scope','home')->update(['payload'=>json_encode($config)]);
  $this->assertSame(8,$service->published()['config']['display']['photos']);$this->assertSame(4,$service->published()['config']['display']['topics']);
  foreach([['photos',0],['photos',25],['topics',0],['topics',13],['interval',15001]] as [$field,$value]){
   $bad=$service->defaults();$bad['display'][$field]=$value;try{$service->publish($admin,$bad,1,1);$this->fail();}catch(ValidationException){$this->assertSame(1,$service->state()['published_version']);}
  }
 }
 public function test_banner_shanghai_window_and_focal_apply_then_takedown_invalidates_home_and_old_share(): void
 {
  config(['services.wechat_mini.app_id'=>'wx-ops-test','services.wechat_mini.share_environment'=>'develop']);
  $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-24 04:00:00','UTC'));$photo=$this->photo();$admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniHomeSettings::class);
  $config=$service->defaults();$config['banners']=[['photo_id'=>$photo->id,'target'=>'M06','resource'=>$photo->uuid,'enabled'=>true,'x'=>20,'y'=>80,'start'=>'2026-11-24T12:00','end'=>'2026-11-24T12:01']];$service->publish($admin,$config,0,0);
  $this->getJson('/api/mini/v1/home')->assertJsonCount(1,'data.banners')->assertJsonPath('data.banners.0.focal.x',20)->assertJsonPath('data.banners.0.focal.y',80);
  $share=app(MiniShares::class)->create(null,'photo',$photo->uuid);Storage::fake('public');Storage::disk('public')->put($photo->original_key,'保留原件');
  $photo->update(['copyright_status'=>'restricted']);$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners')->assertJsonCount(0,'data.photos.data');$this->getJson('/api/mini/v1/shares/'.$share['code'])->assertNotFound();Storage::disk('public')->assertExists($photo->original_key);
  $photo->update(['copyright_status'=>'unknown']);$this->travel(1)->minutes();$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners');
 }

 public function test_deleted_photo_invalidates_album_and_share_and_history_cannot_republish_it(): void
 {
  config(['services.wechat_mini.app_id'=>'wx-delete-test','services.wechat_mini.share_environment'=>'develop']);
  $photo=$this->photo();$album=\App\Models\Album::create(['title'=>'删除联验相册','slug'=>'delete-check','status'=>'published']);$album->photos()->attach($photo);
  $photoShare=app(MiniShares::class)->create(null,'photo',$photo->uuid);$albumShare=app(MiniShares::class)->create(null,'album',$album->slug);
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniHomeSettings::class);$one=$service->defaults();$one['banners']=[['photo_id'=>$photo->id,'target'=>'M06','resource'=>$photo->uuid,'enabled'=>true]];
  $service->publish($admin,$one,0,0);$service->publish($admin,$service->defaults(),1,1);
  $photo->delete();$this->getJson('/api/mini/v1/home')->assertJsonCount(0,'data.banners')->assertJsonCount(0,'data.photos.data');
  $this->getJson('/api/mini/v1/albums/delete-check')->assertNotFound();
  foreach([$photoShare,$albumShare] as $share)$this->getJson('/api/mini/v1/shares/'.$share['code'])->assertNotFound();
  $state=$service->restorePrevious($admin,2,2);$this->assertSame(2,$state['published_version']);
  try{$service->publish($admin,$state['config'],$state['revision'],2);$this->fail('已删除轮播不能重新发布');}catch(ValidationException){$this->assertSame(2,$service->state()['published_version']);}
 }
 public function test_removing_banner_reference_never_deletes_shared_image_files(): void
 {
  Storage::fake('public');$photo=$this->photo();Storage::disk('public')->put($photo->original_key,'共享原件');Storage::disk('public')->put($photo->display_key,'共享展示图');
  $admin=User::factory()->create(['role'=>'admin','status'=>'active']);$service=app(MiniHomeSettings::class);$config=$service->defaults();$config['banners']=[['photo_id'=>$photo->id,'target'=>'M06','resource'=>$photo->uuid,'enabled'=>true]];
  $service->publish($admin,$config,0,0);$service->publish($admin,$service->defaults(),1,1);
  Storage::disk('public')->assertExists($photo->original_key);Storage::disk('public')->assertExists($photo->display_key);$this->assertDatabaseHas('photos',['id'=>$photo->id,'status'=>'published']);
 }
}
