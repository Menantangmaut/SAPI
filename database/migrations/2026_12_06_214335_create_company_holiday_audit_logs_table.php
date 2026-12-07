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
        Schema::create('company_holiday_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_holiday_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('administrator_user_id')->constrained('users')->restrictOnDelete();
            $table->date('holiday_date');
            $table->string('action', 20);
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->string('reason', 1000);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['holiday_date', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_holiday_audit_logs');
    }
};
