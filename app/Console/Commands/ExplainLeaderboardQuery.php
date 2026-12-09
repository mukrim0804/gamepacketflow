<?php

namespace App\Console\Commands;

use App\Models\Level;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExplainLeaderboardQuery extends Command
{
    protected $signature = 'packetflow:db:explain
        {--share-code=PF-C001 : Share code of the level to inspect}
        {--limit=10 : Leaderboard row limit}';

    protected $description = 'Run EXPLAIN (ANALYZE, BUFFERS) on core PacketFlow leaderboard and campaign level queries';

    public function handle(): int
    {
        $shareCode = strtoupper(trim((string) $this->option('share-code')));
        $limit = max(1, min(100, (int) $this->option('limit')));
        $driver = DB::connection()->getDriverName();

        $level = Level::query()->where('share_code', $shareCode)->first();
        if (! $level) {
            $this->error("Level {$shareCode} not found. Run migrations and seeders first.");

            return self::FAILURE;
        }

        $leaderboardSql = 'SELECT id, level_id, player_name, duration_ms, moves_count, coverage_pct, stars, score, verified_hash, created_at '
            .'FROM level_runs WHERE level_id = ? ORDER BY score DESC, duration_ms ASC, id ASC LIMIT ?';

        $campaignSql = 'SELECT id, share_code, title, category, difficulty, sort_order, grid_size '
            .'FROM levels WHERE is_published = ? AND category = ? ORDER BY sort_order ASC, id ASC LIMIT 60';

        $this->info("Database driver: {$driver}");
        $this->line("Target level: {$level->share_code} (id={$level->id})");
        $this->newLine();

        $this->renderExplain('Leaderboard Top-N Query', $driver, $leaderboardSql, [$level->id, $limit]);
        $this->newLine();
        $this->renderExplain('Campaign Listing Query', $driver, $campaignSql, [true, 'campaign']);

        return self::SUCCESS;
    }

    /**
     * @param  array<int, mixed>  $bindings
     */
    private function renderExplain(string $label, string $driver, string $sql, array $bindings): void
    {
        $this->info("=== {$label} ===");

        if ($driver === 'pgsql') {
            $rows = DB::select('EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) '.$sql, $bindings);
            foreach ($rows as $row) {
                $plan = (array) $row;
                $this->line((string) reset($plan));
            }

            return;
        }

        if ($driver === 'sqlite') {
            $rows = DB::select('EXPLAIN QUERY PLAN '.$sql, $bindings);
            foreach ($rows as $row) {
                $plan = (array) $row;
                $this->line(implode(' | ', array_map('strval', $plan)));
            }

            return;
        }

        $rows = DB::select('EXPLAIN '.$sql, $bindings);
        foreach ($rows as $row) {
            $this->line((string) json_encode($row, JSON_UNESCAPED_SLASHES));
        }
    }
}
