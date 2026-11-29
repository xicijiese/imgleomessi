<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class PhoneOnlyUserCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_only_user_can_open_and_save_web_profile_without_inventing_email(): void
    {
        $user = $this->phoneUser();
        $password = $user->password;
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/Profile')->where('settingsCenter.user.email', null));
        $this->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => '新昵称', 'email' => '', 'phone' => $user->phone])
            ->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->assertNull($user->fresh()->email);
        $this->assertSame('新昵称', $user->fresh()->name);
        $this->assertSame($password, $user->fresh()->password);
    }

    public function test_phone_only_user_cannot_remove_last_login_identifier_or_take_another_phone(): void
    {
        $user = $this->phoneUser();
        $other = User::factory()->create(['phone' => '13900139000']);
        $this->actingAs($user)->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => $user->name, 'email' => '', 'phone' => ''])
            ->assertSessionHasErrors('phone');
        $this->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => $user->name, 'email' => '', 'phone' => $other->phone])
            ->assertSessionHasErrors('phone');
        $this->assertSame('13800138000', $user->fresh()->phone);
    }

    public function test_optional_email_still_validates_uniqueness_and_resets_verification(): void
    {
        $user = $this->phoneUser();
        $other = User::factory()->create();
        $this->actingAs($user)->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => $user->name, 'email' => $other->email, 'phone' => $user->phone])
            ->assertSessionHasErrors('email');
        $this->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => $user->name, 'email' => 'added@example.com', 'phone' => $user->phone])
            ->assertSessionHasNoErrors();
        $this->assertSame('added@example.com', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_existing_email_user_keeps_required_email_rule(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version, 'name' => $user->name, 'email' => '', 'phone' => '13800138000'])
            ->assertSessionHasErrors('email');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_admin_can_edit_phone_only_user_but_cannot_clear_last_identifier(): void
    {
        $user = $this->phoneUser();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->get('/admin/users')->assertOk();
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($user), data: [
            'name' => '管理员更正', 'email' => null, 'phone' => $user->phone,
        ])->assertHasNoFormErrors();
        $this->assertSame('管理员更正', $user->fresh()->name);
        $this->assertNull($user->fresh()->email);
        Livewire::test(ManageUsers::class)->callAction(TestAction::make('edit')->table($user), data: [
            'name' => '不应保存', 'email' => null, 'phone' => null,
        ])->assertHasFormErrors(['phone' => 'required']);
        $this->assertSame('管理员更正', $user->fresh()->name);
    }

    private function phoneUser(): User
    {
        return User::factory()->create(['email' => null, 'email_verified_at' => null, 'phone' => '13800138000']);
    }
}
