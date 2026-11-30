<?php

namespace Tests\Feature;

use App\Filament\Pages\MiniAppearanceShareSettings;
use App\Jobs\GenerateMiniSharePoster;
use App\Models\Album;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\ShareLink;
use App\Models\User;
use App\Services\MiniAccountTokens;
use App\Services\MiniShareSettings;
use App\Services\MiniShares;
use App\Services\MiniWechatCode;
use App\Services\QueueWorkerStatus;
use App\Services\SharePromotion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MiniSharesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.wechat_mini.app_id' => 'wx-share-test', 'services.wechat_mini.app_secret' => 'isolated-secret',
            'services.wechat_mini.share_environment' => 'develop', 'services.wechat_mini.auth_enabled' => true]);
        Http::preventStrayRequests(); Cache::flush(); Storage::fake('public'); Storage::fake('local');
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(200, 160); ob_start(); imagepng($image); $png = ob_get_clean(); imagedestroy($image); return $png;
    }

    private function photo(array $data = []): Photo
    {
        Storage::disk('public')->put('photos/derived/share/display.png', $this->png());
        return Photo::create(array_replace(['title' => '真实照片', 'status' => 'published', 'published_at' => now(),
            'original_key' => 'private/never-original.png', 'display_key' => 'photos/derived/share/display.png'], $data));
    }

    private function create(string $type = 'home', string $key = 'home'): array
    {
        return $this->postJson('/api/mini/v1/shares', compact('type', 'key'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    }

    public function test_four_targets_resolve_to_the_correct_native_pages_without_exposing_private_metadata(): void
    {
        $photo = $this->photo(); $album = Album::create(['title' => '冠军相册', 'slug' => 'champion', 'status' => 'published']); $album->photos()->attach($photo);
        Setting::setValue('home', 'topic_module', ['items' => [['title' => '冠军专题', 'enabled' => true, 'url' => '/topics/champion']]]);
        foreach (['home' => 'home', 'photo' => $photo->uuid, 'album' => 'champion', 'topic' => 'champion'] as $type => $key) {
            $share = $this->create($type, $key);
            $expected = '/pages/'.$type.'/index'.($type === 'home' ? '' : ($type === 'photo' ? '?id=' : '?slug=').$key);
            $result = $this->getJson('/api/mini/v1/shares/'.$share['code'])->assertOk()->assertJsonPath('data.path', $expected);
            foreach (['poster_token', 'user_id', 'image_key', 'private/never-original'] as $secret) $this->assertStringNotContainsString($secret, $result->getContent());
            $this->assertSame('/pages/home/index?share='.$share['code'], $share['path']);
        }
        $this->assertDatabaseCount('share_referrals', 0);
        $this->assertDatabaseCount('share_visits', 0);
    }

    public function test_removed_content_and_environment_changes_invalidate_old_shares_without_affecting_web_links(): void
    {
        $photo = $this->photo(); $share = $this->create('photo', $photo->uuid);
        $this->get('/api/mini/v1/shares/'.$share['code'].'/cover')->assertOk()->assertHeader('Content-Type', 'image/png');
        $photo->update(['copyright_status' => 'restricted']);
        $this->getJson('/api/mini/v1/shares/'.$share['code'])->assertNotFound();
        $this->get('/api/mini/v1/shares/'.$share['code'].'/cover')->assertNotFound();
        $home = $this->create(); $web = app(SharePromotion::class)->link(null, 'home', 'home', 'copy_link');
        $this->getJson('/api/mini/v1/shares/'.$web->code)->assertNotFound();
        $this->get('/s/'.$home['code'])->assertNotFound();
        $this->get('/s/'.$web->code)->assertRedirect();
        config(['services.wechat_mini.share_environment' => 'trial']);
        $this->getJson('/api/mini/v1/shares/'.$home['code'])->assertGone();
        $this->assertNotSame($home['code'], $this->create()['code']);
    }

    public function test_guest_cannot_supply_an_owner_or_read_any_poster_without_its_private_capability(): void
    {
        $actor = User::factory()->create();
        $share = $this->postJson('/api/mini/v1/shares', ['type' => 'home', 'key' => 'home', 'user_id' => $actor->id])->assertOk()->json('data');
        $this->assertDatabaseHas('share_links', ['code' => $share['code'], 'user_id' => null]);
        $this->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=dark')->assertForbidden();
        $this->withHeader('X-Mini-Poster-Token', str_repeat('a', 48))->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=dark')->assertForbidden();
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token'])->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=dark')->assertOk()->assertJsonPath('data.status', 'expired');
        $this->travel(31)->minutes();
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token'])->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=dark')->assertForbidden();
    }

    public function test_logged_in_capability_requires_the_same_current_mini_account_not_just_a_web_cookie(): void
    {
        $actor = User::factory()->create(['status' => 'active']);
        $binding = DB::table('wechat_mini_bindings')->insertGetId(['appid' => 'wx-share-test', 'openid' => 'isolated-open', 'user_id' => $actor->id]);
        $token = app(MiniAccountTokens::class)->issue($actor, $binding, 1)['token'];
        $share = $this->withToken($token)->postJson('/api/mini/v1/shares', ['type' => 'home', 'key' => 'home'])->assertOk()->json('data');
        $this->assertDatabaseHas('share_links', ['code' => $share['code'], 'user_id' => $actor->id]);
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token'])->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=light')->assertOk();
        $this->withHeader('Authorization', '')->getJson('/api/mini/v1/shares/'.$share['code'].'/poster?theme=light')->assertForbidden();
        $this->withToken('invalid|token')->postJson('/api/mini/v1/shares', ['type' => 'home', 'key' => 'home'])->assertUnauthorized();
    }

    public function test_poster_is_queued_once_can_retry_failure_and_never_runs_in_the_http_request(): void
    {
        Queue::fake(); $this->mock(QueueWorkerStatus::class, function ($mock) { $mock->shouldReceive('available')->andReturn(true); $mock->shouldReceive('connection')->andReturn('database'); });
        $share = $this->create(); $this->withHeader('X-Mini-Poster-Token', $share['poster_token']);
        $url = '/api/mini/v1/shares/'.$share['code'].'/poster';
        $this->postJson($url, ['theme' => 'dark'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson($url, ['theme' => 'dark'])->assertOk();
        Queue::assertPushed(GenerateMiniSharePoster::class, 1); Http::assertNothingSent();
        ShareLink::where('code', $share['code'])->update(['poster_status' => 'failed']);
        $this->postJson($url, ['theme' => 'dark'])->assertOk()->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(GenerateMiniSharePoster::class, 2);
        $this->postJson($url, ['theme' => 'blue'])->assertUnprocessable();
        $this->assertDatabaseCount('share_referrals', 0);
    }

    public function test_unavailable_worker_returns_a_real_error_and_does_not_claim_generation_started(): void
    {
        Queue::fake(); $this->mock(QueueWorkerStatus::class, fn ($mock) => $mock->shouldReceive('available')->andReturn(false));
        $share = $this->create();
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token'])->postJson('/api/mini/v1/shares/'.$share['code'].'/poster', ['theme' => 'light'])->assertServiceUnavailable();
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('share_links', ['code' => $share['code'], 'poster_status' => 'none']);
    }

    public function test_materials_use_independent_fallbacks_and_ignore_hidden_custom_covers(): void
    {
        $photo = $this->photo(); $cover = $this->photo(['title' => '特殊封面']); $config = app(MiniShareSettings::class)->defaults();
        $config['overrides'][] = ['enabled' => true, 'type' => 'photo', 'key' => $photo->uuid, 'title' => '', 'cover' => $cover->uuid, 'x' => 80, 'y' => 20];
        $service = app(MiniShares::class); $value = $service->material('photo', $photo->uuid, $config);
        $this->assertSame($photo->title, $value['title']); $this->assertSame(80, $value['x']);
        $cover->update(['status' => 'draft']);
        $value = $service->material('photo', $photo->uuid, $config); $this->assertSame(50, $value['x']);
        $config['overrides'][0]['title'] = '定制标题'; $this->assertSame('定制标题', $service->material('photo', $photo->uuid, $config)['title']);
        $photo->update(['title' => '']); $config['overrides'] = [];
        $this->assertSame($config['defaults']['photo']['title'], $service->material('photo', $photo->uuid, $config)['title']);
    }

    public function test_real_renderer_uses_mocked_wechat_code_and_private_theme_specific_files_with_expiry_and_takedown_checks(): void
    {
        $photo = $this->photo(); $share = $this->create('photo', $photo->uuid); $link = ShareLink::where('code', $share['code'])->firstOrFail();
        $service = app(MiniShares::class); $target = $service->available($link);
        $fingerprint = GenerateMiniSharePoster::fingerprint($link, $target, 'dark');
        $link->update(['poster_fingerprint' => $fingerprint, 'poster_status' => 'pending', 'poster_requested_at' => now()]);
        Http::fake(['api.weixin.qq.com/cgi-bin/token*' => Http::response(['access_token' => 'isolated-access-token', 'expires_in' => 7200]),
            'api.weixin.qq.com/wxa/getwxacodeunlimit*' => Http::response($this->png(), 200, ['Content-Type' => 'image/png'])]);
        (new GenerateMiniSharePoster($link->id, $fingerprint, 'dark', $service->scope()))->handle($service, app(MiniWechatCode::class));
        $link->refresh(); $this->assertSame('ready', $link->poster_status);
        $image = imagecreatefromstring(Storage::disk('local')->get($link->poster_path));
        $this->assertSame(900, imagesx($image)); $this->assertSame(0x171717, imagecolorat($image, 0, 0)); imagedestroy($image);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/wxa/getwxacodeunlimit') && $request['scene'] === 's='.$link->code && $request['env_version'] === 'develop' && $request['page'] === 'pages/home/index');
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token']);
        $url = '/api/mini/v1/shares/'.$link->code.'/poster/image?theme=';
        $this->get($url.'dark')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url.'light')->assertGone();
        $photo->update(['status' => 'draft']); $this->get($url.'dark')->assertNotFound();
    }

    public function test_admin_draft_publish_conflict_restore_and_preview_preserve_web_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        Setting::setValue('sharing', 'defaults', ['title' => '网站原配置']);
        $this->actingAs($admin);
        Livewire::test(MiniAppearanceShareSettings::class)->assertSet('data.theme', 'dark')->set('data.theme', 'light')->call('save')->assertHasNoErrors();
        $this->getJson('/api/mini/v1/appearance')->assertJsonPath('data.theme', 'dark');
        $page = Livewire::test(MiniAppearanceShareSettings::class)->call('save', true)->assertHasNoErrors();
        $this->getJson('/api/mini/v1/appearance')->assertJsonPath('data.theme', 'light');
        $stale = Livewire::test(MiniAppearanceShareSettings::class);
        $page->set('data.theme', 'dark')->call('save', true)->assertHasNoErrors();
        $stale->call('save', true)->assertHasErrors(['data']);
        $page->call('restorePrevious')->assertHasNoErrors()->assertSet('data.theme', 'light');
        $this->getJson('/api/mini/v1/appearance')->assertJsonPath('data.theme', 'dark');
        $page->set('previewMode', 'actual')->call('refreshPreview')->assertHasNoErrors()->assertSet('preview.title', '球王影像');
        $this->assertSame('网站原配置', Setting::value('sharing', 'defaults')['title']);
        $this->actingAs(User::factory()->create(['role' => 'editor']))->get('/admin/mini-appearance-share-settings')->assertForbidden();
    }

    public function test_invalid_materials_and_revoked_admin_cannot_publish(): void
    {
        $admin = User::factory()->create(['role' => 'admin']); $service = app(MiniShareSettings::class); $data = $service->defaults();
        $data['defaults']['home']['cover'] = 'https://evil.example/original.png';
        try { $service->write($admin, $data, 0, 0); $this->fail(); } catch (ValidationException) { $this->assertDatabaseCount('mini_config_versions', 0); }
        $admin->update(['role' => 'user']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->write($admin, $service->defaults(), 0, 0);
    }

    public function test_old_queued_job_cannot_overwrite_new_theme_or_read_hidden_media(): void
    {
        $photo = $this->photo(); $share = $this->create('photo', $photo->uuid); $link = ShareLink::where('code', $share['code'])->firstOrFail();
        $service = app(MiniShares::class); $target = $service->available($link);
        $dark = GenerateMiniSharePoster::fingerprint($link, $target, 'dark');
        $light = GenerateMiniSharePoster::fingerprint($link, $target, 'light'); $this->assertNotSame($dark, $light);
        $link->update(['poster_status' => 'pending', 'poster_fingerprint' => $light, 'poster_requested_at' => now()]);
        (new GenerateMiniSharePoster($link->id, $dark, 'dark', $service->scope()))->handle($service, app(MiniWechatCode::class));
        $this->assertSame($light, $link->fresh()->poster_fingerprint); Http::assertNothingSent();
        $photo->update(['display_key' => $photo->original_key, 'thumbnail_key' => null]);
        $this->assertNull($service->material('photo', $photo->uuid)['image_key']);
        $this->get('/api/mini/v1/shares/'.$link->code.'/cover')->assertNotFound();
        $this->withHeader('X-Mini-Poster-Token', $share['poster_token']); $this->travel(31)->minutes();
        $this->getJson('/api/mini/v1/shares/'.$link->code.'/poster?theme=light')->assertForbidden();
    }

    public function test_wechat_expired_token_retries_once_but_errors_do_not_expose_credentials_or_fake_a_code(): void
    {
        $share = $this->create();
        Http::fake(['api.weixin.qq.com/cgi-bin/token*' => Http::sequence()->push(['access_token' => 'first-isolated-token'])->push(['access_token' => 'second-isolated-token']),
            'api.weixin.qq.com/wxa/getwxacodeunlimit*' => Http::sequence()->push(['errcode' => 40001, 'errmsg' => 'expired'])->push($this->png(), 200, ['Content-Type' => 'image/png'])]);
        $bytes = app(MiniWechatCode::class)->image($share['code']); $this->assertNotFalse(getimagesizefromstring($bytes)); Http::assertSentCount(4);
        Http::fake(['api.weixin.qq.com/wxa/getwxacodeunlimit*' => Http::response(['errcode' => 45009, 'errmsg' => 'sensitive-response'])]);
        try { app(MiniWechatCode::class)->image($share['code']); $this->fail(); }
        catch (\RuntimeException $e) { $this->assertSame('小程序码服务暂不可用，请稍后重试。', $e->getMessage()); $this->assertNull($e->getPrevious()); }
    }

    public function test_published_settings_fail_closed_and_disabled_stale_override_can_be_kept_as_draft(): void
    {
        $service = app(MiniShareSettings::class); $admin = User::factory()->create(['role' => 'admin']);
        $data = $service->defaults(); $data['overrides'][] = ['type' => 'photo', 'key' => 'missing', 'enabled' => false, 'title' => '', 'cover' => null, 'x' => 50, 'y' => 50];
        $service->write($admin, $data, 0, 0);
        $this->getJson('/api/mini/v1/appearance')->assertOk();
        $data['overrides'][0]['enabled'] = true;
        try { $service->write($admin, $data, 1, 1); $this->fail(); } catch (ValidationException $e) { $this->assertArrayHasKey('data.overrides', $e->errors()); }
        $this->assertSame(1, $service->state()['version']);
        DB::table('mini_config_versions')->where('scope', 'sharing')->update(['payload' => '{}']);
        $this->getJson('/api/mini/v1/appearance')->assertServiceUnavailable();
    }
    public function test_home_share_automatically_uses_public_home_photo_without_exposing_original(): void
    {
        $photo = $this->photo();
        $share = $this->create();
        $this->assertNotNull($share['image_url']);
        $this->get($share['image_url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $photo->update(['copyright_status' => 'restricted']);
        $this->assertNull(app(MiniShares::class)->material('home', 'home')['image_url']);
    }
}
