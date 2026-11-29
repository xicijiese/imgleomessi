<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->string('submission_channel', 16)->nullable()->index();
            $table->char('mini_request_id', 36)->nullable();
            $table->unique(['user_id', 'mini_request_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('reports')->whereNotNull('submission_channel')->orWhereNotNull('mini_request_id')->exists()) throw new RuntimeException('已有举报来源或请求记录，禁止回退丢失历史；请前滚修复。');
        Schema::table('reports', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'mini_request_id']);
            $table->dropIndex(['submission_channel']);
            $table->dropColumn(['submission_channel', 'mini_request_id']);
        });
    }
};
