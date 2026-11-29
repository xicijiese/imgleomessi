<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mini_config_states', function (Blueprint $table): void {
            $table->string('scope', 40)->primary();
            $table->json('draft')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
            $table->unsignedInteger('published_version')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('mini_config_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 40);
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->json('payload');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['scope', 'version']);
        });
    }

    public function down(): void
    {
        if (DB::table('mini_config_versions')->exists()) {
            throw new RuntimeException('已有小程序发布历史，请停用入口并前滚修复，不自动删表回退。');
        }
        Schema::dropIfExists('mini_config_versions');
        Schema::dropIfExists('mini_config_states');
    }
};
