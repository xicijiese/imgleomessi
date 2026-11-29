<?php

namespace Tests\Feature;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use App\Services\AdminUserManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PasswordByteCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_long_password_still_logs_in_without_rewriting_hash(): void
    {
        $password = str_repeat('a', 73);
        $user = User::factory()->withoutTwoFactor()->create(['password' => Hash::make($password)]);
        $hash = $user->password;
        $this->post('/login', ['email' => $user->email, 'password' => $password])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_web_registration_and_password_change_reject_overlong_new_password(): void
    {
        $password = str_repeat('a', 73);
        $this->post('/register', ['name' => '测试', 'email' => 'limit@example.com', 'phone' => '13800138000',
            'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('users', 0);
        $user = User::factory()->create();
        $hash = $user->password;
        $this->actingAs($user)->put(route('user-password.update'), ['current_password' => 'password',
            'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_reset_and_admin_reset_reject_overlong_password_without_changing_old_hash(): void
    {
        $user = User::factory()->create(); $hash = $user->password;
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $password = str_repeat('中', 25);
        foreach ([fn () => app(ResetUserPassword::class)->reset($user, ['password' => $password, 'password_confirmation' => $password]),
            fn () => app(AdminUserManagementService::class)->resetPassword($user, $admin, $password)] as $operation) {
            try { $operation(); $this->fail('新密码超过字节上限应拒绝'); }
            catch (ValidationException $error) { $this->assertArrayHasKey('password', $error->errors()); }
            $this->assertSame($hash, $user->fresh()->password);
        }
    }
}
