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
        Schema::create('attendance_summary_imports', function (Blueprint $table): void {
            $table->id();
            $table->string('original_filename', 255);
            $table->string('stored_path', 500);
            $table->string('file_hash', 64)->index();
            $table->unsignedTinyInteger('month')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->foreignId('uploaded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('imported_at')->nullable();
            $table->string('status', 24)->default('preview')->index();
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->json('worksheet_summary')->nullable();
            $table->timestamps();

            $table->index(['year', 'month', 'status']);
        });

        Schema::create('monthly_attendance_summaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('employee_number_source', 50);
            $table->string('employee_name_snapshot', 255);
            $table->string('branch_snapshot', 100)->nullable();
            $table->string('department_snapshot', 255)->nullable();
            $table->string('position_snapshot', 255)->nullable();
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('late_minutes')->nullable();
            $table->decimal('sick_count', 8, 2)->nullable();
            $table->decimal('early_departure_count', 8, 2)->nullable();
            $table->decimal('late_count', 8, 2)->nullable();
            $table->decimal('alpha_count', 8, 2)->nullable();
            $table->decimal('annual_leave_count', 8, 2)->nullable();
            $table->decimal('business_trip_count', 8, 2)->nullable();
            $table->decimal('no_attendance_count', 8, 2)->nullable();
            $table->decimal('no_clock_out_count', 8, 2)->nullable();
            $table->decimal('no_clock_in_count', 8, 2)->nullable();
            $table->decimal('permission_count', 8, 2)->nullable();
            $table->decimal('special_leave_count', 8, 2)->nullable();
            $table->decimal('half_day_leave_count', 8, 2)->nullable();
            $table->decimal('manual_attendance_count', 8, 2)->nullable();
            $table->decimal('annual_leave_entitlement_snapshot', 8, 2)->nullable();
            $table->decimal('annual_leave_taken_ytd', 8, 2)->nullable();
            $table->decimal('annual_leave_balance_ytd', 8, 2)->nullable();
            $table->decimal('late_ytd_count', 8, 2)->nullable();
            $table->decimal('sick_ytd_count', 8, 2)->nullable();
            $table->string('cumulative_verification_status', 24)->default('unverified');
            $table->json('cumulative_verification_details')->nullable();
            $table->json('source_accumulation_snapshot')->nullable();
            $table->foreignId('source_import_id')->nullable()->constrained('attendance_summary_imports')->nullOnDelete();
            $table->timestamps();

            $table->unique(['year', 'month', 'employee_number_source'], 'monthly_attendance_period_code_unique');
            $table->unique(['year', 'month', 'user_id'], 'monthly_attendance_period_user_unique');
        });

        Schema::create('attendance_summary_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_id')->constrained('attendance_summary_imports')->cascadeOnDelete();
            $table->string('worksheet_name', 31);
            $table->unsignedInteger('source_row_number');
            $table->string('employee_number_source', 50)->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->json('parsed_data');
            $table->string('validation_status', 24)->index();
            $table->json('validation_messages')->nullable();
            $table->foreignId('mapped_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('monthly_attendance_summary_id')->nullable();
            $table->timestamps();

            $table->foreign('monthly_attendance_summary_id', 'summary_import_row_summary_fk')
                ->references('id')
                ->on('monthly_attendance_summaries')
                ->nullOnDelete();

            $table->unique(['import_id', 'worksheet_name', 'source_row_number'], 'attendance_summary_import_row_unique');
            $table->index(['import_id', 'validation_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_summary_import_rows');
        Schema::dropIfExists('monthly_attendance_summaries');
        Schema::dropIfExists('attendance_summary_imports');
    }
};
