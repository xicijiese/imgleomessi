<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MiniLoginChallenges;
use App\Services\MiniRegistration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class WebDualIdentifierTest extends TestCase
{
    use RefreshDatabase;

    public function test_mini_registered_user_logs_into_web_using_same_phone_password_and_user_id(): void
    {
        config(['cache.default' => 'array', 'services.wechat_mini.app_id' => 'wx-test']);
        Cache::flush();
        foreach (['terms', 'privacy'] as $type) {
            DB::table('mini_agreement_versions')->insert(['channel' => 'mini', 'type' => $type, 'version' => 'test',
                'content' => '仅测试', 'content_sha256' => hash('sha256', '仅测试'), 'published_at' => now()]);
        }
        $challenge = app(MiniLoginChallenges::class)->issue(['appid' => 'wx-test', 'openid' => 'open'], 'login')['challenge'];
        $result = app(MiniRegistration::class)->register($challenge, ['phone' => '13800138000', 'password' => 'same-password', 'password_confirmation' => 'same-password',
            'accepted' => true, 'agreement_ids' => DB::table('mini_agreement_versions')->pluck('id')->all()]);
        $user = User::findOrFail($result['user']['id']);
        $this->post('/login', ['email' => $user->phone, 'password' => 'same-password'])->assertSessionHasNoErrors()->assertRedirect(route('me.show', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertNull($user->fresh()->email);
    }

    public function test_email_and_phone_login_preserve_web_two_factor_challenge(): void
    {
        $user = User::factory()->create(['phone' => '13800138000', 'two_factor_secret' => encrypt('test-secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['test-recovery'])), 'two_factor_confirmed_at' => now()]);
        $this->post('/login', ['email' => $user->phone, 'password' => 'password'])->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['recovery_code' => 'test-recovery'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_phone_only_or_email_only_registration_is_allowed_but_both_missing_is_rejected(): void
    {
        $data = ['name' => '测试', 'password' => 'password', 'password_confirmation' => 'password'];
        $this->post('/register', $data)->assertSessionHasErrors(['email', 'phone']);
        $this->assertDatabaseCount('users', 0);
        $this->post('/register', $data + ['phone' => '13800138000'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $user = User::first();
        $this->assertNull($user->email);
        $this->assertNull($user->phone_verified_at);
        $this->assertSame('web', $user->registration_channel);
        $this->post('/logout');
        $this->post('/register', $data + ['email' => 'ONLY@EXAMPLE.COM'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'only@example.com', 'phone' => null]);
    }

    public function test_legacy_schema_rejects_phone_only_registration_gracefully(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('email')->nullable(false)->change());
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canRegisterWithPhoneOnly', false));
        $this->post('/register', ['name' => '测试', 'phone' => '13800138000', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_phone_login_wrong_password_or_unknown_identifier_has_same_failure_and_rate_limit(): void
    {
        User::factory()->withoutTwoFactor()->create(['phone' => '13800138000']);
        foreach (['13800138000', '13900139000'] as $phone) {
            $this->post('/login', ['email' => $phone, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => '账号或密码错误，请检查后重试。']);
        }
        for ($i = 0; $i < 5; $i++) {
            $last = $this->post('/login', ['email' => '13800138000', 'password' => 'wrong']);
        }
        $last->assertTooManyRequests();
        $this->assertGuest();
    }
}
