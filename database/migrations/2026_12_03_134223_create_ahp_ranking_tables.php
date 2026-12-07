<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ahp_weight_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->json('pairwise_judgments');
            $table->json('comparison_matrix');
            $table->json('normalized_matrix');
            $table->json('priority_weights');
            $table->decimal('lambda_max', 24, 18);
            $table->decimal('consistency_index', 24, 18);
            $table->decimal('random_index', 8, 6);
            $table->decimal('consistency_ratio', 24, 18);
            $table->unsignedSmallInteger('iterations');
            $table->boolean('is_consistent');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_consistent', 'created_at']);
        });

        Schema::create('ahp_ranking_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('weight_profile_id')->constrained('ahp_weight_profiles')->restrictOnDelete();
            $table->foreignId('calculated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->date('period_start');
            $table->date('period_end');
            $table->dateTime('calculated_at');
            $table->json('comparison_matrix');
            $table->json('normalized_matrix');
            $table->json('priority_weights');
            $table->decimal('lambda_max', 24, 18);
            $table->decimal('consistency_index', 24, 18);
            $table->decimal('random_index', 8, 6);
            $table->decimal('consistency_ratio', 24, 18);
            $table->json('calendar_snapshot');
            $table->unsignedSmallInteger('period_workdays');
            $table->unsignedSmallInteger('period_holidays');
            $table->unsignedInteger('alternative_count');
            $table->unsignedInteger('excluded_count');
            $table->timestamps();

            $table->index(['period_year', 'period_month', 'calculated_at']);
        });

        Schema::create('ahp_ranking_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ranking_run_id')->constrained('ahp_ranking_runs')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('employee_number', 50)->nullable();
            $table->string('employee_name', 255);
            $table->string('department_name', 255)->nullable();
            $table->string('position', 255)->nullable();
            $table->date('hire_date')->nullable();
            $table->string('status', 32);
            $table->unsignedSmallInteger('workdays_count');
            $table->unsignedSmallInteger('holidays_count');
            $table->unsignedInteger('attendance_count');
            $table->unsignedInteger('late_events');
            $table->unsignedInteger('late_minutes');
            $table->json('raw_criteria');
            $table->json('normalized_values')->nullable();
            $table->json('weighted_contributions')->nullable();
            $table->decimal('final_score', 24, 18)->nullable();
            $table->unsignedInteger('rank_position')->nullable();
            $table->timestamps();

            $table->unique(['ranking_run_id', 'user_id']);
            $table->index(['ranking_run_id', 'rank_position']);
        });

        DB::table('ahp_weight_profiles')->insert([
            'name' => 'Preset demonstrasi ITCOMM',
            'pairwise_judgments' => json_encode([
                'C1_C2' => 1,
                'C1_C3' => 2,
                'C1_C4' => 2,
                'C2_C3' => 2,
                'C2_C4' => 2,
                'C3_C4' => 1,
            ], JSON_THROW_ON_ERROR),
            'comparison_matrix' => json_encode([
                [1, 1, 2, 2],
                [1, 1, 2, 2],
                [0.5, 0.5, 1, 1],
                [0.5, 0.5, 1, 1],
            ], JSON_THROW_ON_ERROR),
            'normalized_matrix' => json_encode([
                [1 / 3, 1 / 3, 1 / 3, 1 / 3],
                [1 / 3, 1 / 3, 1 / 3, 1 / 3],
                [1 / 6, 1 / 6, 1 / 6, 1 / 6],
                [1 / 6, 1 / 6, 1 / 6, 1 / 6],
            ], JSON_THROW_ON_ERROR),
            'priority_weights' => json_encode([
                'C1' => 1 / 3,
                'C2' => 1 / 3,
                'C3' => 1 / 6,
                'C4' => 1 / 6,
            ], JSON_THROW_ON_ERROR),
            'lambda_max' => 4,
            'consistency_index' => 0,
            'random_index' => 0.90,
            'consistency_ratio' => 0,
            'iterations' => 1,
            'is_consistent' => true,
            'created_by_user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ahp_ranking_details');
        Schema::dropIfExists('ahp_ranking_runs');
        Schema::dropIfExists('ahp_weight_profiles');
    }
};
