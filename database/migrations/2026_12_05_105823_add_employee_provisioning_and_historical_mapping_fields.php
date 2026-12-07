<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        $emailIsNullable = $driver === 'mysql'
            ? DB::selectOne("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email'")->IS_NULLABLE === 'YES'
            : false;

        if (! $emailIsNullable) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('email')->nullable()->change();
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'must_change_password')) {
                $table->boolean('must_change_password')->default(false)->after('is_active');
            }

            if (! Schema::hasColumn('users', 'activated_at')) {
                $table->timestamp('activated_at')->nullable()->after('must_change_password');
            }
        });

        Schema::table('employee_profiles', function (Blueprint $table): void {
            if (! Schema::hasColumn('employee_profiles', 'branch')) {
                $table->string('branch', 100)->nullable()->after('employee_number');
            }
        });

        if ($driver === 'mysql') {
            $employeeNumberCollation = DB::selectOne("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_profiles' AND COLUMN_NAME = 'employee_number'")->COLLATION_NAME;

            if ($employeeNumberCollation !== 'utf8mb4_bin') {
                Schema::table('employee_profiles', function (Blueprint $table): void {
                    $table->string('employee_number', 50)->nullable()->collation('utf8mb4_bin')->change();
                });
            }
        }

        Schema::table('monthly_attendance_summaries', function (Blueprint $table): void {
            if (! Schema::hasColumn('monthly_attendance_summaries', 'mapped_by_user_id')) {
                $table->foreignId('mapped_by_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('monthly_attendance_summaries', 'mapped_at')) {
                $table->timestamp('mapped_at')->nullable()->after('mapped_by_user_id');
            }
        });

        if (! Schema::hasTable('employee_account_audit_logs')) {
            Schema::create('employee_account_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('administrator_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 40);
                $table->json('details')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['user_id', 'created_at'], 'employee_account_audit_user_created_idx');
                $table->index(['administrator_user_id', 'created_at'], 'employee_account_audit_admin_created_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee_account_audit_logs');

        Schema::table('monthly_attendance_summaries', function (Blueprint $table): void {
            if (Schema::hasColumn('monthly_attendance_summaries', 'mapped_by_user_id')) {
                $table->dropConstrainedForeignId('mapped_by_user_id');
            }

            if (Schema::hasColumn('monthly_attendance_summaries', 'mapped_at')) {
                $table->dropColumn('mapped_at');
            }
        });

        Schema::table('employee_profiles', function (Blueprint $table): void {
            if (Schema::hasColumn('employee_profiles', 'branch')) {
                $table->dropColumn('branch');
            }
        });

        if (DB::connection()->getDriverName() === 'mysql') {
            $employeeNumberCollation = DB::selectOne("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_profiles' AND COLUMN_NAME = 'employee_number'")->COLLATION_NAME;

            if ($employeeNumberCollation !== 'utf8mb4_unicode_ci') {
                Schema::table('employee_profiles', function (Blueprint $table): void {
                    $table->string('employee_number', 50)->nullable()->collation('utf8mb4_unicode_ci')->change();
                });
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $columns = array_values(array_filter(['must_change_password', 'activated_at'], fn (string $column): bool => Schema::hasColumn('users', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
