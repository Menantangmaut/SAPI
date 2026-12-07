<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attendance_summary_import_rows', function (Blueprint $table): void {
            $table->foreignId('mapped_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('mapping_history')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_summary_import_rows', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mapped_by_user_id');
            $table->dropColumn('mapping_history');
        });
    }
};
