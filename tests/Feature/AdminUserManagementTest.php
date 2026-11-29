<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminAuditLogs\AdminAuditLogResource;
use App\Filament\Resources\UserLoginHistories\UserLoginHistoryResource;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\AdminUserManagementService;
use App\Services\UserAvatarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_list_displays_profile_avatars_for_local_and_cos_storage(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $user = User::factory()->create(['avatar_url' => 'avatars/list-user.png']);
        Storage::disk('public')->put($user->avatar_url, 'avatar');

        $this->actingAs($admin)->get('/admin/users')->assertOk()
            ->assertSee(url('/storage/avatars/list-user.png'));

        Storage::disk('public')->delete($user->avatar_url);
        app(\App\Services\StorageSettings::class)->save(['mode' => 'cos', 'cos' => [
            'secret_id' => 'test-id', 'secret_key' => 'test-key', 'region' => 'ap-guangzhou',
            'bucket' => 'test-1250000000', 'cdn_url' => 'https://cdn.example.com',
        ]]);
        $this->get('/admin/users')->assertOk()
            ->assertSee('https://cdn.example.com/avatars/list-user.png');
    }

    public function test_admin_audit_page_displays_complete_result_snapshots_without_splitting_values(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin);
        $snapshot = ['id' => $admin->id, 'name' => '审核员', 'enabled' => false, 'details' => ['role' => 'editor'], 'note' => null];
        $log = AdminAuditLog::create([
            'actor_user_id' => $admin->id,
            'action' => 'user.profile_updated',
            'after_state' => $snapshot,
        ]);
        AdminAuditLog::create(['action' => 'empty.result', 'after_state' => null]);
        AdminAuditLog::create(['action' => 'empty.array', 'after_state' => []]);

        $this->get(AdminAuditLogResource::getUrl())
            ->assertOk()
            ->assertSee(json_encode($log->fresh()->after_state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
            ->assertSee('empty.result')
            ->assertSee('empty.array');

        $this->assertEquals($snapshot, $log->fresh()->after_state);
        $this->assertDatabaseCount('admin_audit_logs', 3);
    }

    public function test_admin_avatar_is_shared_by_profile_navigation_and_filament_for_local_and_cos(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->patch(route('profile.update'), ['profile_version' => (int) $admin->fresh()->profile_version, 'name' => $admin->name, 'email' => $admin->email,
            'avatar' => UploadedFile::fake()->image('admin-avatar.png', 256, 256)])->assertRedirect(route('profile.edit'));
        $admin = $admin->fresh();
        $url = '/storage/'.$admin->avatar_url;
        $this->assertSame($url, $admin->getFilamentAvatarUrl());
        $this->get('/settings/profile')->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('settingsCenter.user.avatar', $url)->where('auth.user.avatar', $url));
        $this->get('/me')->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('me.user.avatar', $url));
        $this->get('/admin')->assertOk()->assertSee($url);
        app(\App\Services\StorageSettings::class)->save(['mode' => 'cos', 'cos' => [
            'secret_id' => 'test-id', 'secret_key' => 'test-key', 'region' => 'ap-guangzhou',
            'bucket' => 'test-1250000000', 'cdn_url' => 'https://cdn.example.com',
        ]]);
        $admin->forceFill(['avatar_url' => 'avatars/admin/cos-avatar.png'])->save();
        $this->assertSame('https://cdn.example.com/avatars/admin/cos-avatar.png', $admin->getFilamentAvatarUrl());
        $admin->forceFill(['avatar_url' => null])->save();
        $this->assertSame('http://localhost/images/default-avatar.png', $admin->getFilamentAvatarUrl());
    }

    public function test_user_can_upload_and_remove_a_public_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create([
            'profile_public' => true,
        ]);

        $this->actingAs($user)
            ->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->image('portrait.png', 256, 256),
            ])
            ->assertRedirect(route('profile.edit'));

        $user = $user->fresh();
        $this->assertNotNull($user->avatar_url);
        Storage::disk('public')->assertExists($user->avatar_url);
        $this->assertSame('/storage/'.$user->avatar_url, $user->avatar);
        $this->assertArrayNotHasKey('avatar_url', $user->toArray());
        $this->assertSame($user->avatar, $user->toArray()['avatar']);

        $oldPath = $user->avatar_url;
        $this->actingAs($user)
            ->patch(route('profile.update'), ['profile_version' => (int) $user->fresh()->profile_version,
                'name' => $user->name,
                'email' => $user->email,
                'remove_avatar' => true,
            ])
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->fresh()->avatar_url);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_admin_user_management_records_role_status_and_session_actions(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $target = User::factory()->create(['role' => 'user', 'status' => 'active']);
        $service = app(AdminUserManagementService::class);

        $service->changeRole($target, $admin, 'editor');
        $service->disable($target->fresh(), $admin);
        $service->enable($target->fresh(), $admin);
        $service->revokeSessions($target->fresh(), $admin);

        $target = $target->fresh();
        $this->assertSame('editor', $target->role);
        $this->assertSame('active', $target->status);
        $this->assertSame(3, $target->session_version);
        $this->assertDatabaseCount('admin_audit_logs', 4);
        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'target_user_id' => $target->id,
            'action' => 'user.role_changed',
        ]);
    }

    public function test_admin_can_reset_a_users_password_without_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $target = User::factory()->create([
            'role' => 'user',
            'status' => 'active',
            'password' => 'old-password',
        ]);

        app(AdminUserManagementService::class)->resetPassword($target, $admin, 'new-password');

        $target = $target->fresh();

        $this->assertTrue(Hash::check('new-password', $target->password));
        $this->assertFalse(Hash::check('old-password', $target->password));
        $this->assertSame(2, $target->session_version);
        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'target_user_id' => $target->id,
            'action' => 'user.password_reset_by_admin',
        ]);
    }

    public function test_role_change_is_blocked_while_contributor_profile_is_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $target = User::factory()->create(['role' => 'editor', 'status' => 'active']);
        $target->contributorProfile()->create([
            'display_name' => '档案共建者',
            'is_public' => false,
            'granted_by' => $admin->id,
            'granted_at' => now(),
        ]);

        $this->expectException(ValidationException::class);
        app(AdminUserManagementService::class)->changeRole($target, $admin, 'user');
    }

    public function test_last_active_admin_cannot_be_demoted(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'disabled']);
        $operator = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->expectException(ValidationException::class);
        app(AdminUserManagementService::class)->changeRole($admin, $operator, 'editor');
    }

    public function test_admin_can_open_login_history_and_audit_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)
            ->get(AdminAuditLogResource::getUrl())
            ->assertOk();
        $this->actingAs($admin)
            ->get(UserLoginHistoryResource::getUrl())
            ->assertOk();
    }

    public function test_avatar_service_removes_an_existing_avatar_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $service = app(UserAvatarService::class);
        $service->replace($user, UploadedFile::fake()->image('first.jpg'));
        $oldPath = $user->fresh()->avatar_url;

        $service->remove($user->fresh());

        Storage::disk('public')->assertMissing($oldPath);
        $this->assertNull($user->fresh()->avatar_url);
    }
}
