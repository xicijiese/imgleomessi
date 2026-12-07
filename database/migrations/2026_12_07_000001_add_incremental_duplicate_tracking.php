<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('photo_analysis_results', function (Blueprint $table): void {
            $table->timestamp('duplicate_checked_at')->nullable()->index();
            $table->unsignedSmallInteger('duplicate_version')->default(0);
        });
        Schema::table('photo_governance_runs', function (Blueprint $table): void {
            $table->string('scan_mode')->default('full');
            $table->json('photo_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('photo_analysis_results', fn (Blueprint $table) => $table->dropColumn(['duplicate_checked_at', 'duplicate_version']));
        Schema::table('photo_governance_runs', fn (Blueprint $table) => $table->dropColumn(['scan_mode', 'photo_ids']));
    }
};
