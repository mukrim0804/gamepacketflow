<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('levels', function (Blueprint $table): void {
            $table->id();
            $table->string('share_code', 16)->unique();
            $table->string('title', 100);
            $table->string('author_name', 60)->default('PacketFlow Team');
            $table->string('category', 20)->index(); // campaign | daily | community
            $table->string('difficulty', 16)->index(); // easy | medium | hard
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->unsignedTinyInteger('grid_size');
            $table->json('board_config');
            $table->json('verified_solution');
            $table->unsignedTinyInteger('optimal_coverage')->default(100);
            $table->unsignedInteger('attempts_count')->default(0);
            $table->unsignedInteger('clears_count')->default(0);
            $table->unsignedInteger('best_time_ms')->nullable();
            $table->date('daily_date')->nullable()->unique();
            $table->boolean('is_published')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('levels');
    }
};
