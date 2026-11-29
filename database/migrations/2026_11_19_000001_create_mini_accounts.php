<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('phone_verification_source', 32)->nullable();
            $table->unsignedInteger('profile_version')->default(0);
            $table->string('registration_channel', 16)->nullable();
        });
        Schema::create('wechat_mini_bindings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            foreach (['appid' => 32, 'openid' => 128, 'unionid' => 128] as $name => $length) {
                $column = $table->string($name, $length)->nullable($name === 'unionid');
                if (DB::getDriverName() === 'mysql') $column->charset('ascii')->collation('ascii_bin');
            }
            $table->timestamps();
            $table->unique(['appid', 'openid']);
            $table->unique(['appid', 'user_id']);
        });
        // 基础列取自本项目锁定的Sanctum 4.5.0官方迁移，只追加小程序绑定及版本。
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->foreignId('mini_binding_id')->nullable()->constrained('wechat_mini_bindings')->restrictOnDelete();
            $table->unsignedInteger('user_session_version')->default(1);
        });
        Schema::create('mini_agreement_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 16);
            $table->string('type', 32);
            $table->string('version', 32);
            $table->longText('content');
            $table->string('content_sha256', 64);
            $table->timestamp('published_at')->nullable();
            $table->unique(['channel', 'type', 'version']);
        });
        Schema::create('mini_agreement_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('agreement_version_id')->constrained('mini_agreement_versions')->restrictOnDelete();
            $table->timestamp('accepted_at');
            $table->string('source', 16);
            $table->unique(['user_id', 'agreement_version_id']);
        });
    }

    public function down(): void
    {
        foreach (['wechat_mini_bindings', 'personal_access_tokens', 'mini_agreement_versions', 'mini_agreement_consents'] as $table) {
            if (DB::table($table)->exists()) throw new RuntimeException('小程序账号结构已有数据，禁止自动删表回退；请关闭入口并前滚修复。');
        }
        if (DB::table('users')->whereNull('email')->orWhereNotNull('registration_channel')
            ->orWhereNotNull('phone_verified_at')->orWhereNotNull('phone_verification_source')->orWhere('profile_version', '!=', 0)->exists()) {
            throw new RuntimeException('用户已使用新增字段，禁止恢复邮箱非空或删除资料字段。');
        }
        Schema::dropIfExists('mini_agreement_consents');
        Schema::dropIfExists('mini_agreement_versions');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('wechat_mini_bindings');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['phone_verified_at', 'phone_verification_source', 'profile_version', 'registration_channel']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
