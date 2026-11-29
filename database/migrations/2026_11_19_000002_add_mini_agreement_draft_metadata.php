<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mini_agreement_versions', function (Blueprint $table): void {
            $table->date('effective_on')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('mini_agreement_versions')->whereNotNull('effective_on')->orWhere('draft_revision', '>', 0)->exists()) {
            throw new RuntimeException('协议已使用日期或修订字段，请保留历史并前滚修复。');
        }
        Schema::table('mini_agreement_versions', function (Blueprint $table): void {
            $table->dropColumn(['effective_on', 'draft_revision']);
        });
    }
};
