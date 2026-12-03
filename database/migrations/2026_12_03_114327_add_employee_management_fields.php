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
        Schema::create('departments', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->index();
        });

        Schema::table('employee_profiles', function (Blueprint $table): void {
            $table->string('gender', 20)->nullable();
            $table->text('address')->nullable();
            $table->string('employment_status', 32)->default('tetap');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
        });

        DB::table('employee_profiles')
            ->whereNotNull('department')
            ->distinct()
            ->pluck('department')
            ->each(function (string $departmentName): void {
                $departmentId = DB::table('departments')->insertGetId([
                    'name' => $departmentName,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('employee_profiles')
                    ->where('department', $departmentName)
                    ->update(['department_id' => $departmentId]);
            });

        Schema::table('employee_profiles', function (Blueprint $table): void {
            $table->dropColumn('department');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_profiles', function (Blueprint $table): void {
            $table->string('department')->nullable();
        });

        DB::table('employee_profiles')
            ->join('departments', 'departments.id', '=', 'employee_profiles.department_id')
            ->update(['employee_profiles.department' => DB::raw('departments.name')]);

        Schema::table('employee_profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['gender', 'address', 'employment_status']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_active']);
            $table->dropColumn('is_active');
        });

        Schema::dropIfExists('departments');
    }
};
