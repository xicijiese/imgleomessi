<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniAccountTokens;
use App\Services\UserAvatarService;
use App\Services\UserProfileUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MiniProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function loginMini(User $user): void
    {
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'profile-test-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1', 'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token']);
    }

    private function data(int $version = 0): array
    {
        return ['profile_version' => $version, 'name' => '新昵称', 'profile_bio' => '真实影像整理', 'profile_public' => true];
    }

    public function test_owner_reads_whitelisted_profile_and_guest_or_web_session_cannot_use_mini_endpoint(): void
    {
        config(['services.wechat_mini.auth_enabled' => true]);
        $user = User::factory()->create(['phone' => '13800138000']);
        $other = User::factory()->create(['phone' => '13900139000']);
        $this->getJson('/api/mini/v1/auth/profile')->assertUnauthorized();
        $this->actingAs($user)->getJson('/api/mini/v1/auth/profile')->assertUnauthorized();
        $this->loginMini($user);
        $r = $this->getJson('/api/mini/v1/auth/profile?user_id='.$other->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.phone', $user->phone)->assertJsonPath('data.profile_version', 0)->assertJsonPath('data.phone_verified', false);
        $this->assertSame(['name', 'avatar', 'has_avatar', 'profile_bio', 'profile_public', 'profile_version', 'phone', 'email', 'pending_email', 'email_binding_enabled', 'phone_verified', 'email_verified'], array_keys($r->json('data')));
        $this->assertStringNotContainsString($other->phone, $r->getContent());
    }

    public function test_save_changes_shared_profile_but_never_contact_security_or_other_users(): void
    {
        $user = User::factory()->create(['phone' => '13800138000']);
        $other = User::factory()->create(); $password = $user->password;
        $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile', $this->data() + ['user_id' => $other->id, 'email' => 'attacker@example.invalid', 'phone' => '13900139000', 'role' => 'admin', 'password' => 'not-accepted', 'avatar_url' => 'evil.png', 'phone_verified_at' => now()])
            ->assertOk()->assertJsonPath('data.name', '新昵称')->assertJsonPath('data.profile_version', 1);
        $user->refresh();
        $this->assertSame($password, $user->password); $this->assertSame('13800138000', $user->phone);
        $this->assertNull($user->phone_verified_at); $this->assertNull($user->avatar_url);
        $this->assertSame('user', $user->role); $this->assertNotSame('新昵称', $other->fresh()->name);
        $this->get('/users/'.$user->id)->assertOk()->assertInertia(fn ($page) => $page->where('profilePage.profile.user.name', '新昵称')->where('profilePage.profile.user.bio', '真实影像整理')->missing('profilePage.profile.user.phone')->missing('profilePage.profile.user.email'));
    }

    public function test_stale_mini_and_web_forms_cannot_overwrite_each_other(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        $this->actingAs($user)->patchJson(route('profile.update'), ['name' => '网站新昵称', 'email' => $user->email, 'profile_version' => 0])->assertRedirect();
        $this->putJson('/api/mini/v1/auth/profile', $this->data())->assertConflict();
        $this->getJson('/api/mini/v1/auth/profile')->assertJsonPath('data.name', '网站新昵称')->assertJsonPath('data.profile_version', 1);
        $this->putJson('/api/mini/v1/auth/profile', $this->data(1))->assertOk()->assertJsonPath('data.profile_version', 2);
        $this->patchJson(route('profile.update'), ['name' => '旧网站表单', 'email' => $user->email, 'profile_version' => 1])->assertConflict();
        $this->patchJson('/me/public-profile', ['profile_public' => false, 'profile_bio' => '旧简介', 'profile_version' => 1])->assertConflict();
        $this->from('/me')->patch('/me/public-profile', ['profile_public' => false, 'profile_version' => 1])->assertSessionHasErrors('profile_version');
        $this->assertSame('新昵称', $user->fresh()->name); $this->assertTrue($user->fresh()->profile_public);
        $this->assertSame(2, (int) $user->fresh()->profile_version);
    }

    public function test_invalid_or_missing_version_never_changes_profile(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        foreach ([['name' => '  '], ['name' => str_repeat('名', 256)], ['profile_bio' => str_repeat('字', 241)], ['profile_version' => -1], ['profile_public' => 'invalid']] as $bad) {
            $this->putJson('/api/mini/v1/auth/profile', array_replace($this->data(), $bad))->assertUnprocessable();
        }
        $this->actingAs($user)->patchJson(route('profile.update'), ['name' => '无版本', 'email' => $user->email])->assertUnprocessable();
        $this->assertSame($user->name, $user->fresh()->name); $this->assertSame(0, (int) $user->fresh()->profile_version);
    }

    public function test_agreement_or_session_changes_block_reads_and_writes(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        DB::table('mini_agreement_consents')->where('user_id', $user->id)->delete();
        $this->getJson('/api/mini/v1/auth/profile')->assertConflict();
        $this->putJson('/api/mini/v1/auth/profile', $this->data())->assertConflict();
        $user->increment('session_version');
        $this->getJson('/api/mini/v1/auth/profile')->assertUnauthorized();
        $this->putJson('/api/mini/v1/auth/profile', $this->data())->assertUnauthorized();
    }

    public function test_old_web_database_without_version_column_remains_editable_but_mini_refuses(): void
    {
        $user = User::factory()->create(); $this->loginMini($user);
        Schema::table('users', fn ($table) => $table->dropColumn('profile_version'));
        $this->actingAs($user)->patch(route('profile.update'), ['name' => '旧库正常', 'email' => $user->email])->assertSessionHasNoErrors()->assertRedirect();
        $this->getJson('/api/mini/v1/auth/profile')->assertServiceUnavailable();
        $this->putJson('/api/mini/v1/auth/profile', $this->data())->assertServiceUnavailable();
        $this->assertSame('旧库正常', $user->fresh()->name);
    }

    public function test_phone_change_requires_password_and_current_version_without_changing_public_profile_or_security(): void
    {
        $user = User::factory()->create(['phone' => '13800138000', 'profile_bio' => '原简介']);
        $user->forceFill(['phone_verified_at' => now(), 'phone_verification_source' => 'test', 'two_factor_secret' => 'preserved'])->save();
        $this->loginMini($user); $password = $user->password; $email = $user->email;
        $this->putJson('/api/mini/v1/auth/profile/phone', ['phone' => '13900139000', 'current_password' => 'password', 'profile_version' => 0, 'name' => '不可改名', 'email' => 'bad@example.invalid'])
            ->assertOk()->assertJsonPath('data.phone', '13900139000')->assertJsonPath('data.phone_verified', false)->assertJsonPath('data.profile_version', 1);
        $user->refresh(); $this->assertSame($password, $user->password); $this->assertSame($email, $user->email);
        $this->assertSame('原简介', $user->profile_bio); $this->assertSame('preserved', $user->two_factor_secret);
        $this->assertNull($user->phone_verification_source);
        $this->assertDatabaseHas('admin_audit_logs', ['target_user_id' => $user->id, 'action' => 'mini.profile.phone.changed']);
    }

    public function test_phone_failure_and_conflict_preserve_original_identifier(): void
    {
        $user = User::factory()->create(['phone' => '13800138000']); User::factory()->create(['phone' => '13900139000']); $this->loginMini($user);
        $base = ['phone' => '13700137000', 'current_password' => 'password', 'profile_version' => 0];
        $this->putJson('/api/mini/v1/auth/profile/phone', array_replace($base, ['phone' => '13900139000']))->assertUnprocessable();
        $this->putJson('/api/mini/v1/auth/profile/phone', array_replace($base, ['current_password' => 'wrong']))->assertUnprocessable();
        $this->putJson('/api/mini/v1/auth/profile/phone', array_replace($base, ['phone' => '']))->assertUnprocessable();
        $this->putJson('/api/mini/v1/auth/profile/phone', array_replace($base, ['profile_version' => 1]))->assertConflict();
        $this->assertSame('13800138000', $user->fresh()->phone); $this->assertSame(0, (int) $user->fresh()->profile_version);
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'mini.profile.phone.changed']);
    }

    public function test_mini_restore_default_avatar_requires_current_version_and_preserves_other_fields(): void
    {
        Storage::fake('public'); Storage::disk('public')->put('avatars/current.png', 'current');
        $user = User::factory()->create(['avatar_url' => 'avatars/current.png']); $this->loginMini($user);
        $this->getJson('/api/mini/v1/auth/profile')->assertJsonPath('data.has_avatar', true);
        $this->putJson('/api/mini/v1/auth/profile', $this->data(1) + ['remove_avatar' => true])->assertConflict();
        Storage::disk('public')->assertExists('avatars/current.png');
        $this->putJson('/api/mini/v1/auth/profile', $this->data() + ['remove_avatar' => true])->assertOk()
            ->assertJsonPath('data.has_avatar', false)->assertJsonPath('data.profile_version', 1);
        $this->assertNull($user->fresh()->avatar_url);
        Storage::disk('public')->assertMissing('avatars/current.png');
    }

    public function test_web_phone_change_does_not_transfer_old_number_verification(): void
    {
        $user = User::factory()->create(['phone' => '13800138000']);
        $user->forceFill(['phone_verified_at' => now(), 'phone_verification_source' => 'historical-test'])->save();
        $this->actingAs($user)->patch(route('profile.update'), ['profile_version' => 0, 'name' => $user->name, 'email' => $user->email, 'phone' => '13900139000'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('13900139000', $user->fresh()->phone);
        $this->assertNull($user->fresh()->phone_verified_at);
        $this->assertNull($user->fresh()->phone_verification_source);
    }

    public function test_stale_web_avatar_submission_cannot_replace_or_delete_current_file(): void
    {
        Storage::fake('public'); Storage::disk('public')->put('avatars/current.png', 'current');
        $user = User::factory()->create(['avatar_url' => 'avatars/current.png']); $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile', $this->data())->assertOk();
        $this->actingAs($user)->patchJson(route('profile.update'), ['profile_version' => 0, 'name' => '过期资料', 'email' => $user->email,
            'avatar' => \Illuminate\Http\UploadedFile::fake()->image('portrait.png', 256, 256)])->assertConflict();
        $this->assertSame(['avatars/current.png'], Storage::disk('public')->allFiles('avatars'));
        $this->assertSame('avatars/current.png', $user->fresh()->avatar_url);
        $this->assertSame('新昵称', $user->fresh()->name);
    }

    public function test_failed_web_avatar_write_rolls_back_text_and_profile_version(): void
    {
        $user = User::factory()->create(['avatar_url' => 'avatars/current.png']);
        $this->mock(UserAvatarService::class)->shouldReceive('replace')->once()->andThrow(new \RuntimeException('测试存储失败'));
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($user)->patch(route('profile.update'), ['profile_version' => 0, 'name' => '不应保存', 'email' => $user->email,
                'avatar' => \Illuminate\Http\UploadedFile::fake()->image('portrait.png', 256, 256)]);
            $this->fail('应返回存储失败');
        } catch (\RuntimeException $e) { $this->assertSame('测试存储失败', $e->getMessage()); }
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame(0, (int) $user->fresh()->profile_version);
        $this->assertSame('avatars/current.png', $user->fresh()->avatar_url);
    }

    public function test_profile_transaction_failure_preserves_old_avatar_and_version(): void
    {
        Storage::fake('public'); Storage::disk('public')->put('avatars/old.png', 'old');
        $user = User::factory()->create(['avatar_url' => 'avatars/old.png']);
        try {
            app(UserProfileUpdates::class)->update($user, 0, function (User $locked): void {
                $locked->name = '不应保存';
                app(UserAvatarService::class)->remove($locked);
                throw new \RuntimeException('隔离回滚测试');
            });
            $this->fail('应回滚');
        } catch (\RuntimeException $e) { $this->assertSame('隔离回滚测试', $e->getMessage()); }
        $this->assertSame($user->name, $user->fresh()->name); $this->assertSame(0, (int) $user->fresh()->profile_version);
        $this->assertSame('avatars/old.png', $user->fresh()->avatar_url); Storage::disk('public')->assertExists('avatars/old.png');
    }
    public function test_mini_phone_change_updates_web_login_identifier_and_preserves_two_factor(): void
    {
        $user = User::factory()->create(['phone' => '13800138000', 'status' => 'active',
            'two_factor_secret' => encrypt('synthetic-two-factor-secret'),
            'two_factor_recovery_codes' => encrypt('["synthetic-recovery-code"]'),
            'two_factor_confirmed_at' => now()])->fresh();
        $old = $user->getRawOriginal();
        $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile/phone', [
            'phone' => '13900139000', 'current_password' => 'password', 'profile_version' => 0,
        ])->assertOk()->assertJsonPath('data.phone', '13900139000')->assertJsonPath('data.phone_verified', false);
        $fresh = $user->fresh();
        foreach (['password', 'email', 'two_factor_secret', 'two_factor_recovery_codes', 'session_version'] as $field) {
            $this->assertSame($old[$field], $fresh->getRawOriginal($field));
        }
        $this->post('/login', ['email' => '13800138000', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => '13900139000', 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge')->assertSessionHas('login.id', $user->id);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('wechat_mini_bindings', 1);
    }

}
