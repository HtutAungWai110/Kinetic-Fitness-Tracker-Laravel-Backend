<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_goal_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('daily_summary_id')->constrained('daily_activity_summaries')->cascadeOnDelete();
            $table->foreignId('goal_rule_id')->nullable()->constrained('user_calorie_goals')->nullOnDelete();
            $table->unsignedInteger('target_calories_snapshot');
            $table->string('goal_source_type', 20);
            $table->boolean('achieved')->default(false);
            $table->timestamp('achieved_at')->nullable();
            $table->timestamps();

            $table->unique(['daily_summary_id', 'target_calories_snapshot'], 'daily_goal_eval_summary_target_unique');
            $table->index(['daily_summary_id', 'achieved']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_goal_evaluations');
    }
};
