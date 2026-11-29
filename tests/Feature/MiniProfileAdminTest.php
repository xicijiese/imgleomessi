<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Services\MiniAccountTokens;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MiniProfileAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_edit_invalidates_old_mini_form_and_clears_changed_contact_verification(): void
    {
        $user = User::factory()->create(['phone' => '13800138000', 'phone_verified_at' => now(), 'phone_verification_source' => 'wechat']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($user), data: [
            'name' => '后台更正', 'email' => 'admin-changed@example.invalid', 'phone' => '13900139000',
        ])->assertHasNoFormErrors();
        $user->refresh();
        $this->assertSame(1, (int) $user->profile_version);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->phone_verified_at);
        $this->assertNull($user->phone_verification_source);
        $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile', ['profile_version' => 0, 'name' => '旧小程序', 'profile_bio' => '', 'profile_public' => false])->assertConflict();
        $this->getJson('/api/mini/v1/auth/profile')->assertOk()->assertJsonPath('data.name', '后台更正');
    }

    public function test_stale_admin_form_cannot_overwrite_saved_mini_profile(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $form = Livewire::test(ManageUsers::class)->mountAction(TestAction::make('edit')->table($user));
        $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile', ['profile_version' => 0, 'name' => '小程序新资料', 'profile_bio' => '', 'profile_public' => false])->assertOk();
        $this->actingAs($admin);
        $form->callMountedAction(['name' => '旧后台表单', 'email' => $user->email, 'phone' => null])->assertHasErrors(['profile_version']);
        $this->assertSame('小程序新资料', $user->fresh()->name);
        $this->assertSame(1, (int) $user->fresh()->profile_version);
    }

    public function test_stale_admin_avatar_removal_preserves_the_current_file_and_record(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $path = 'avatars/retained.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, 'synthetic');
        $user = User::factory()->create(['avatar_url' => $path]);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $form = Livewire::test(ManageUsers::class)->mountAction(TestAction::make('edit')->table($user));
        $this->loginMini($user);
        $this->putJson('/api/mini/v1/auth/profile', ['profile_version' => 0, 'name' => '保留头像', 'profile_bio' => '', 'profile_public' => false])->assertOk();
        $this->actingAs($admin);
        $form->callMountedAction(['name' => '旧资料', 'email' => $user->email, 'avatar_url' => null])->assertHasErrors(['profile_version']);
        $this->assertSame($path, $user->fresh()->avatar_url);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($path);
    }

    public function test_admin_profile_edit_remains_compatible_before_mini_schema_migration(): void
    {
        \Illuminate\Support\Facades\Schema::table('users', fn ($table) => $table->dropColumn(['profile_version', 'phone_verified_at', 'phone_verification_source']));
        $user = User::factory()->create(['phone' => '13800138000']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($user), data: [
            'name' => '旧库后台更正', 'email' => $user->email, 'phone' => '13900139000',
        ])->assertHasNoFormErrors();
        $this->assertSame('旧库后台更正', $user->fresh()->name);
        $this->assertSame('13900139000', $user->fresh()->phone);
    }

    private function loginMini(User $user): void
    {
        config(['services.wechat_mini.auth_enabled' => true, 'services.wechat_mini.app_id' => 'wx-test']);
        $binding = DB::table('wechat_mini_bindings')->insertGetId(['user_id' => $user->id, 'appid' => 'wx-test', 'openid' => 'admin-profile-'.$user->id]);
        foreach (['terms', 'privacy'] as $type) {
            $id = DB::table('mini_agreement_versions')->insertGetId(['channel' => 'mini', 'type' => $type, 'version' => 'v1', 'content' => '隔离测试', 'content_sha256' => hash('sha256', '隔离测试'), 'published_at' => now()]);
            DB::table('mini_agreement_consents')->insert(['user_id' => $user->id, 'agreement_version_id' => $id, 'accepted_at' => now(), 'source' => 'mini']);
        }
        $this->withToken(app(MiniAccountTokens::class)->issue($user->fresh(), $binding, (int) $user->fresh()->session_version)['token']);
    }
}
