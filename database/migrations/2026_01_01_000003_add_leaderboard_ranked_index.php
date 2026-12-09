<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        // Mixed-direction composite index matching topLeaderboard():
        // WHERE level_id = ? ORDER BY score DESC, duration_ms ASC, id ASC LIMIT 10
        if (in_array($driver, ['pgsql', 'sqlite', 'mysql', 'mariadb'], true)) {
            DB::statement(
                'CREATE INDEX level_runs_leaderboard_ranked_idx ON level_runs (level_id, score DESC, duration_ms ASC, id ASC)'
            );

            return;
        }

        Schema::table('level_runs', function (Blueprint $table): void {
            $table->index(['level_id', 'score', 'duration_ms', 'id'], 'level_runs_leaderboard_ranked_idx');
        });
    }

    public function down(): void
    {
        Schema::table('level_runs', function (Blueprint $table): void {
            $table->dropIndex('level_runs_leaderboard_ranked_idx');
        });
    }
};
