<?php

namespace Database\Seeders;

use App\Models\Level;
use App\Models\LevelRun;
use App\Services\CampaignLevelCatalog;
use App\Services\FlowSolutionVerifier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

class LevelSeeder extends Seeder
{
    public function run(): void
    {
        $verifier = new FlowSolutionVerifier;

        // 1. Seed 12 Curated Campaign Levels
        foreach (CampaignLevelCatalog::campaignLevels() as $item) {
            $this->seedVerifiedLevel($verifier, $item, true);
        }

        // 2. Seed 3 Community Starter Levels
        foreach (CampaignLevelCatalog::communityStarterLevels() as $item) {
            $this->seedVerifiedLevel($verifier, $item, true);
        }

        // 3. Seed Today's Daily Challenge
        $today = Carbon::today()->format('Y-m-d');
        if (! Level::query()->where('category', 'daily')->whereDate('daily_date', $today)->exists()) {
            $daily = CampaignLevelCatalog::dailyTemplateForDate($today);
            $this->seedVerifiedLevel($verifier, $daily, true);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function seedVerifiedLevel(FlowSolutionVerifier $verifier, array $data, bool $seedDemoRuns = false): void
    {
        $check = $verifier->verify(
            (int) $data['grid_size'],
            $data['board_config'],
            $data['verified_solution']
        );

        if (! $check['valid']) {
            throw new RuntimeException(
                "Seeded level {$data['share_code']} ({$data['title']}) failed FlowSolutionVerifier: "
                .implode('; ', $check['errors'])
            );
        }

        $level = Level::query()->updateOrCreate(
            ['share_code' => $data['share_code']],
            [
                'title' => $data['title'],
                'author_name' => $data['author_name'],
                'category' => $data['category'],
                'difficulty' => $data['difficulty'],
                'sort_order' => $data['sort_order'] ?? 0,
                'grid_size' => $data['grid_size'],
                'board_config' => $data['board_config'],
                'verified_solution' => $check['normalized_paths'],
                'optimal_coverage' => $check['metrics']['coverage_pct'],
                'daily_date' => $data['daily_date'] ?? null,
                'is_published' => true,
            ]
        );

        if ($seedDemoRuns && $level->runs()->count() === 0) {
            $demoPlayers = [
                ['name' => 'Mukrim', 'factor' => 1.0, 'extra_moves' => 0],
                ['name' => 'Nadia.sys', 'factor' => 1.35, 'extra_moves' => 2],
                ['name' => 'Farhan_Net', 'factor' => 1.7, 'extra_moves' => 4],
            ];

            $baseMs = ($level->grid_size * 2600) + (count($level->board_config['bridges'] ?? []) * 2200);
            $bestTime = null;

            foreach ($demoPlayers as $idx => $player) {
                $durationMs = (int) round($baseMs * $player['factor']) + ($idx * 410);
                $moves = $check['metrics']['total_pairs'] + $player['extra_moves'];
                $scoreInfo = $verifier->calculateScore(
                    $level->grid_size,
                    $check['metrics']['coverage_pct'],
                    $level->optimal_coverage,
                    $durationMs,
                    $moves,
                    $check['metrics']['total_pairs'],
                    false
                );

                LevelRun::query()->create([
                    'level_id' => $level->id,
                    'player_name' => $player['name'],
                    'duration_ms' => $durationMs,
                    'moves_count' => $moves,
                    'coverage_pct' => $check['metrics']['coverage_pct'],
                    'stars' => $scoreInfo['stars'],
                    'score' => $scoreInfo['score'],
                    'submitted_paths' => $check['normalized_paths'],
                    'verified_hash' => (string) $check['verified_hash'],
                    'ip_hash' => hash('sha256', 'seed-run-'.$level->share_code.'-'.$idx),
                    'created_at' => now()->subMinutes(15 * ($idx + 1)),
                ]);

                if ($bestTime === null || $durationMs < $bestTime) {
                    $bestTime = $durationMs;
                }
            }

            $attempts = match ($level->difficulty) {
                'easy' => 12,
                'medium' => 18,
                default => 26,
            };

            $level->update([
                'attempts_count' => $attempts,
                'clears_count' => match ($level->difficulty) {
                    'easy' => 10,
                    'medium' => 11,
                    default => 9,
                },
                'best_time_ms' => $bestTime,
            ]);
        }
    }
}
