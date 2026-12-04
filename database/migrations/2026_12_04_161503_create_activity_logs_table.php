<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('daily_summary_id')->constrained('daily_activity_summaries')->cascadeOnDelete();
            $table->date('activity_date');
            $table->string('activity_type', 50);
            $table->string('title');
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->unsignedInteger('calories_burned')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'activity_date', 'started_at']);
            $table->index('daily_summary_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
