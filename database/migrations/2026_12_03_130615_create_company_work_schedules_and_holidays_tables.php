<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->date('effective_from')->unique();
            $table->json('work_days');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('company_holidays', function (Blueprint $table): void {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->text('description')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['holiday_date', 'type']);
        });

        DB::table('company_work_schedules')->insertOrIgnore([
            'effective_from' => now('Asia/Jakarta')->toDateString(),
            'work_days' => json_encode([1, 2, 3, 4, 5], JSON_THROW_ON_ERROR),
            'created_by_user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

    }

    public function down(): void
    {
        Schema::dropIfExists('company_holidays');
        Schema::dropIfExists('company_work_schedules');
    }
};
