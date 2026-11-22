<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('level_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('level_id')->constrained('levels')->cascadeOnDelete();
            $table->string('player_name', 50);
            $table->unsignedInteger('duration_ms');
            $table->unsignedSmallInteger('moves_count')->default(0);
            $table->unsignedTinyInteger('coverage_pct');
            $table->unsignedTinyInteger('stars');
            $table->unsignedInteger('score');
            $table->json('submitted_paths');
            $table->string('verified_hash', 64)->index();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['level_id', 'score', 'duration_ms'], 'level_runs_leaderboard_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_runs');
    }
};
