<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table): void {
            $table->string('setting_key', 100)->primary();
            $table->string('value', 255);
            $table->timestamps();
        });

        DB::table('company_settings')->insert([
            'setting_key' => 'attendance_check_in_time',
            'value' => '08:30',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('attendance_date');
            $table->string('attendance_type', 16);
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('recorded_at');
            $table->boolean('is_late')->default(false);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'attendance_date']);
            $table->index(['attendance_date', 'attendance_type']);
            $table->index(['attendance_date', 'is_late']);
        });

        Schema::create('attendance_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->restrictOnDelete();
            $table->foreignId('admin_user_id')->constrained('users')->restrictOnDelete();
            $table->json('before_data');
            $table->json('after_data');
            $table->string('reason', 1000);
            $table->timestamps();

            $table->index(['attendance_id', 'created_at']);
            $table->index(['admin_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_audit_logs');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('company_settings');
    }
};
