<?php
namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniAccountTokens;
use Illuminate\Support\Facades\DB;
use App\Services\MiniProfileEmail;
use App\Services\MiniAvatarSafety;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

class MiniProfileCompletionTest extends \Tests\TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;
    protected function loginMini(User $user): void
    {
        config(['services.wechat_mini.email_binding_enabled' => true]);
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'profile-test-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1', 'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token']);
    }


    private function requestEmail(User $user, string $email): string
    {
        $this->postJson('/api/mini/v1/auth/profile/email', ['email'=>$email,'current_password'=>'password','profile_version'=>(int)$user->fresh()->profile_version])->assertOk()->assertJsonPath('data.delivery','local');
        $mail=Mail::mailer('array')->getSymfonyTransport()->messages()->last();
        preg_match('~https?://[^\s]+~',$mail->getOriginalMessage()->getTextBody(),$matches);
        return $matches[0];
    }
    public function test_reserved_email_feature_never_sends_or_replaces_existing_email(): void
    {
        $u = User::factory()->create(); $this->loginMini($u); $old = $u->email;
        config(['services.wechat_mini.email_binding_enabled' => false]);
        Mail::fake();
        $this->getJson('/api/mini/v1/auth/profile')->assertOk()->assertJsonPath('data.email_binding_enabled', false)->assertJsonPath('data.email', $old);
        $this->postJson('/api/mini/v1/auth/profile/email', ['email'=>'reserved@example.invalid','current_password'=>'password','profile_version'=>0])->assertServiceUnavailable();
        $this->assertSame($old, $u->fresh()->email); Mail::assertNothingSent();
        $this->assertFalse(\Illuminate\Support\Facades\Cache::has('mini:profile-email:'.$u->id));
    }
    public function test_email_link_get_does_not_change_account_post_confirms_once(): void
    {
        config(['mail.default'=>'array']); $u=User::factory()->create();$this->loginMini($u);$old=$u->email;
        $link=$this->requestEmail($u,'new@example.invalid');
        $this->assertSame($old,$u->fresh()->email);$this->getJson('/api/mini/v1/auth/profile')->assertJsonPath('data.pending_email','n***@example.invalid');
        $this->get($link)->assertOk()->assertSee('确认验证新邮箱');$this->assertSame($old,$u->fresh()->email);
        $this->post($link)->assertOk();$this->assertSame('new@example.invalid',$u->fresh()->email);$this->assertNotNull($u->fresh()->email_verified_at);
        $this->post($link)->assertStatus(410);$this->assertSame(1,(int)$u->fresh()->profile_version);
    }
    public function test_new_email_request_invalidates_old_link_and_expired_link_keeps_old_address(): void
    {
        config(['mail.default'=>'array']);$u=User::factory()->create();$this->loginMini($u);$old=$u->email;
        $first=$this->requestEmail($u,'first@example.invalid');$second=$this->requestEmail($u,'second@example.invalid');
        $this->post($first)->assertStatus(410);$this->travel(21)->minutes();$this->post($second)->assertStatus(410);$this->assertSame($old,$u->fresh()->email);
    }
    public function test_email_occupation_password_and_changed_session_never_replace_original_email(): void
    {
        config(['mail.default'=>'array']);$u=User::factory()->create();$other=User::factory()->create();$this->loginMini($u);$old=$u->email;
        $this->postJson('/api/mini/v1/auth/profile/email',['email'=>$other->email,'current_password'=>'password','profile_version'=>0])->assertUnprocessable();
        $this->postJson('/api/mini/v1/auth/profile/email',['email'=>'new@example.invalid','current_password'=>'wrong','profile_version'=>0])->assertUnprocessable();
        $link=$this->requestEmail($u,'new@example.invalid');$u->increment('session_version');$this->post($link)->assertStatus(410);$this->assertSame($old,$u->fresh()->email);
    }
    public function test_avatar_upload_is_checked_before_publishing_and_uses_server_extension(): void
    {
        Storage::fake('public');$u=User::factory()->create();$this->loginMini($u);
        $this->mock(MiniAvatarSafety::class)->shouldReceive('inspect')->once();
        $source=UploadedFile::fake()->image('valid.png',128,128);
        $file=new UploadedFile($source->getPathname(),'renamed.jpeg','image/png',null,true);
        $this->postJson('/api/mini/v1/auth/profile/avatar',['name'=>'新昵称','profile_bio'=>'简介','profile_public'=>'1','profile_version'=>0,'avatar'=>$file])
            ->assertOk()->assertJsonPath('data.has_avatar',true)->assertJsonPath('data.profile_version',1);
        $this->assertStringEndsWith('.png',$u->fresh()->avatar_url);Storage::disk('public')->assertExists($u->fresh()->avatar_url);
    }
    public function test_avatar_invalid_or_unconfigured_safety_keeps_old_avatar(): void
    {
        Storage::fake('public');Storage::disk('public')->put('avatars/old.png','old');$u=User::factory()->create(['avatar_url'=>'avatars/old.png']);$this->loginMini($u);
        $base=['name'=>'名字','profile_public'=>false,'profile_version'=>0];
        $this->postJson('/api/mini/v1/auth/profile/avatar',$base+['avatar'=>UploadedFile::fake()->image('small.png',32,32)])->assertUnprocessable();
        $this->postJson('/api/mini/v1/auth/profile/avatar',$base+['avatar'=>UploadedFile::fake()->image('valid.png',128,128)])->assertServiceUnavailable();
        $this->assertSame('avatars/old.png',$u->fresh()->avatar_url);Storage::disk('public')->assertExists('avatars/old.png');$this->assertSame(0,(int)$u->fresh()->profile_version);
    }

    public function test_real_multipart_fields_accept_valid_avatar_and_report_specific_failures_in_chinese(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(); $this->loginMini($user);
        $this->mock(MiniAvatarSafety::class)->shouldReceive('inspect')->once();
        $base = ['name' => '头像测试', 'profile_bio' => '', 'profile_public' => '1', 'profile_version' => '0', 'remove_avatar' => '0'];
        $this->post('/api/mini/v1/auth/profile/avatar', $base + ['avatar' => UploadedFile::fake()->image('wx-avatar.jpg', 256, 256)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.has_avatar', true);
        $old = $user->fresh()->avatar_url;
        $base['profile_version'] = '1';
        $this->post('/api/mini/v1/auth/profile/avatar', $base + ['avatar' => UploadedFile::fake()->image('small.png', 32, 32)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.avatar.0', '头像宽和高均须为64—2048像素，请调整图片尺寸后重试。');
        $base['name'] = '';
        $this->post('/api/mini/v1/auth/profile/avatar', $base + ['avatar' => UploadedFile::fake()->image('valid.png', 128, 128)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('errors.name.0', '昵称不能为空，请填写昵称后保存。');
        $this->assertSame($old, $user->fresh()->avatar_url);
        $this->assertSame(1, (int) $user->fresh()->profile_version);
    }

    public function test_content_rejection_keeps_old_avatar_profile_and_returns_explicit_reason(): void
    {
        Storage::fake('public'); Storage::disk('public')->put('avatars/old.png', 'old');
        $user = User::factory()->create(['avatar_url' => 'avatars/old.png']); $this->loginMini($user);
        $this->mock(MiniAvatarSafety::class)->shouldReceive('inspect')->once()->andThrow(new \Symfony\Component\HttpKernel\Exception\HttpException(422, '图片未通过内容检查，请选择其他头像。'));
        $this->post('/api/mini/v1/auth/profile/avatar', ['name' => '不应保存', 'profile_public' => '0', 'profile_version' => '0', 'remove_avatar' => '0',
            'avatar' => UploadedFile::fake()->image('avatar.png', 128, 128)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('message', '图片未通过内容检查，请选择其他头像。');
        $this->assertSame('avatars/old.png', $user->fresh()->avatar_url);
        $this->assertSame(0, (int) $user->fresh()->profile_version);
        $this->assertSame(['avatars/old.png'], Storage::disk('public')->allFiles('avatars'));
    }
}
