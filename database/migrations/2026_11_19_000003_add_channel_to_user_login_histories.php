<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_login_histories', fn (Blueprint $table) => $table->string('channel', 16)->nullable()->index());
    }

    public function down(): void
    {
        if (DB::table('user_login_histories')->whereNotNull('channel')->exists()) throw new RuntimeException('已有渠道历史，禁止删除；请前滚修复。');
        Schema::table('user_login_histories', fn (Blueprint $table) => $table->dropColumn('channel'));
    }
};
