<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Level;
use App\Models\LevelRun;
use App\Services\CampaignLevelCatalog;
use App\Services\FlowSolutionVerifier;
use App\Services\RunTokenService;
use Database\Seeders\LevelSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LevelController extends Controller
{
    public function __construct(
        private readonly FlowSolutionVerifier $verifier,
        private readonly RunTokenService $tokenService,
    ) {}

    /**
     * GET /api/levels?category=campaign|community|daily
     */
    public function index(Request $request): JsonResponse
    {
        $category = (string) $request->query('category', 'campaign');
        if (! in_array($category, ['campaign', 'community', 'daily', 'all'], true)) {
            $category = 'campaign';
        }

        $query = Level::query()->where('is_published', true);

        if ($category !== 'all') {
            $query->where('category', $category);
        }

        if ($category === 'campaign') {
            $query->orderBy('sort_order')->orderBy('id');
        } else {
            $query->orderByDesc('created_at')->orderByDesc('id');
        }

        $levels = $query->limit(60)->get()->map(
            static fn (Level $level): array => $level->toPublicSummary()
        );

        return response()->json([
            'category' => $category,
            'count' => $levels->count(),
            'levels' => $levels->values(),
        ]);
    }

    /**
     * GET /api/levels/daily
     */
    public function daily(): JsonResponse
    {
        $today = Carbon::today()->format('Y-m-d');

        $level = Level::query()
            ->where('category', 'daily')
            ->whereDate('daily_date', $today)
            ->first();

        if (! $level) {
            $template = CampaignLevelCatalog::dailyTemplateForDate($today);

            // Avoid rare share_code collision if repeated across years
            $shareCode = $template['share_code'];
            if (Level::query()->where('share_code', $shareCode)->exists()) {
                $shareCode = $this->generateUniqueShareCode('PF-D');
            }
            $template['share_code'] = $shareCode;

            $level = Level::query()->create($template);
        }

        return response()->json([
            'date' => $today,
            'level' => $level->toPlayablePayload(),
            'leaderboard' => $this->topLeaderboard($level),
        ]);
    }

    /**
     * GET /api/levels/{shareCode}
     */
    public function show(string $shareCode): JsonResponse
    {
        $level = Level::query()
            ->where('share_code', strtoupper(trim($shareCode)))
            ->where('is_published', true)
            ->firstOrFail();

        return response()->json([
            'level' => $level->toPlayablePayload(),
            'leaderboard' => $this->topLeaderboard($level),
        ]);
    }

    /**
     * POST /api/levels/{shareCode}/start
     */
    public function start(Request $request, string $shareCode): JsonResponse
    {
        $level = Level::query()
            ->where('share_code', strtoupper(trim($shareCode)))
            ->where('is_published', true)
            ->firstOrFail();

        $level->increment('attempts_count');
        $level->refresh();

        $tokenPayload = $this->tokenService->issue($level->share_code, (string) $request->ip());

        return response()->json([
            'share_code' => $level->share_code,
            'run_token' => $tokenPayload['run_token'],
            'issued_at_ms' => $tokenPayload['issued_at_ms'],
            'expires_in_seconds' => $tokenPayload['expires_in_seconds'],
            'attempts_count' => $level->attempts_count,
            'clear_rate' => $level->clear_rate,
        ]);
    }

    /**
     * POST /api/levels/{shareCode}/submit
     */
    public function submit(Request $request, string $shareCode): JsonResponse
    {
        $level = Level::query()
            ->where('share_code', strtoupper(trim($shareCode)))
            ->where('is_published', true)
            ->firstOrFail();

        $validated = $request->validate([
            'run_token' => ['required', 'string', 'max:512'],
            'player_name' => ['nullable', 'string', 'max:40'],
            'duration_ms' => ['required', 'integer', 'min:100', 'max:7200000'],
            'moves_count' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'used_hint' => ['nullable', 'boolean'],
            'paths' => ['required', 'array', 'min:2'],
        ]);

        // 1. Verify HMAC run token
        $tokenCheck = $this->tokenService->verify($validated['run_token'], $level->share_code);
        if (! $tokenCheck['valid']) {
            $this->logAntiCheatRejection('anticheat.token_rejected', $request, [
                'mode' => 'level',
                'share_code' => $level->share_code,
                'status' => 'TOKEN_REJECTED',
                'reason' => $tokenCheck['reason'],
                'client_duration_ms' => (int) $validated['duration_ms'],
            ]);

            return response()->json([
                'verified' => false,
                'status' => 'TOKEN_REJECTED',
                'message' => $tokenCheck['reason'],
                'token_verification' => $tokenCheck,
            ], 422);
        }

        // 2. Deterministic board & path verification
        $verification = $this->verifier->verify(
            $level->grid_size,
            $level->board_config,
            $validated['paths']
        );

        if (! $verification['valid']) {
            $failedChecks = array_keys(array_filter(
                $verification['checks'],
                static fn (bool $passed): bool => ! $passed
            ));

            $this->logAntiCheatRejection('anticheat.solution_rejected', $request, [
                'mode' => 'level',
                'share_code' => $level->share_code,
                'status' => 'SOLUTION_REJECTED',
                'failed_checks' => $failedChecks,
                'errors_count' => count($verification['errors']),
                'first_error' => $verification['errors'][0] ?? null,
                'client_duration_ms' => (int) $validated['duration_ms'],
            ]);

            return response()->json([
                'verified' => false,
                'status' => 'SOLUTION_REJECTED',
                'message' => $verification['errors'][0] ?? 'Solusi jalur tidak valid.',
                'errors' => $verification['errors'],
                'checks' => $verification['checks'],
                'metrics' => $verification['metrics'],
                'token_verification' => $tokenCheck,
            ], 422);
        }

        // 3. Anti-cheat timing bound: prevent claiming faster than server elapsed time - 800ms grace
        $serverElapsedMs = (int) $tokenCheck['server_elapsed_ms'];
        $clientDurationMs = (int) $validated['duration_ms'];
        $authoritativeDurationMs = max($clientDurationMs, max(250, $serverElapsedMs - 800));
        $timingClamped = $authoritativeDurationMs !== $clientDurationMs;

        $usedHint = (bool) ($validated['used_hint'] ?? false);
        $movesCount = (int) ($validated['moves_count'] ?? $verification['metrics']['total_pairs']);
        $playerName = trim((string) ($validated['player_name'] ?? ''));
        if ($playerName === '') {
            $playerName = 'Guest Router';
        }
        $playerName = mb_substr($playerName, 0, 40);

        $scoreResult = $this->verifier->calculateScore(
            $level->grid_size,
            $verification['metrics']['coverage_pct'],
            $level->optimal_coverage,
            $authoritativeDurationMs,
            $movesCount,
            $verification['metrics']['total_pairs'],
            $usedHint
        );

        $ipHash = hash('sha256', (string) $request->ip().'|'.(string) config('app.key'));

        $run = DB::transaction(function () use (
            $level,
            $playerName,
            $authoritativeDurationMs,
            $movesCount,
            $verification,
            $scoreResult,
            $ipHash
        ): LevelRun {
            $createdRun = LevelRun::query()->create([
                'level_id' => $level->id,
                'player_name' => $playerName,
                'duration_ms' => $authoritativeDurationMs,
                'moves_count' => $movesCount,
                'coverage_pct' => $verification['metrics']['coverage_pct'],
                'stars' => $scoreResult['stars'],
                'score' => $scoreResult['score'],
                'submitted_paths' => $verification['normalized_paths'],
                'verified_hash' => (string) $verification['verified_hash'],
                'ip_hash' => $ipHash,
                'created_at' => now(),
            ]);

            $level->clears_count = $level->clears_count + 1;
            if ($level->attempts_count < $level->clears_count) {
                $level->attempts_count = $level->clears_count;
            }
            if ($level->best_time_ms === null || $authoritativeDurationMs < $level->best_time_ms) {
                $level->best_time_ms = $authoritativeDurationMs;
            }
            $level->save();

            return $createdRun;
        });

        $leaderboard = $this->topLeaderboard($level);
        $rank = null;
        foreach ($leaderboard as $entry) {
            if ($entry['id'] === $run->id) {
                $rank = $entry['rank'];
                break;
            }
        }

        return response()->json([
            'verified' => true,
            'status' => 'VERIFIED',
            'run' => [
                'id' => $run->id,
                'rank' => $rank,
                'player_name' => $run->player_name,
                'duration_ms' => $run->duration_ms,
                'moves_count' => $run->moves_count,
                'coverage_pct' => $run->coverage_pct,
                'stars' => $run->stars,
                'score' => $run->score,
                'verified_hash' => $run->verified_hash,
            ],
            'score_breakdown' => $scoreResult['breakdown'],
            'verification' => [
                'checks' => $verification['checks'],
                'metrics' => $verification['metrics'],
                'verified_hash' => $verification['verified_hash'],
                'token_valid' => true,
                'token_nonce' => $tokenCheck['nonce'],
                'client_duration_ms' => $clientDurationMs,
                'server_elapsed_ms' => $serverElapsedMs,
                'authoritative_duration_ms' => $authoritativeDurationMs,
                'timing_clamped' => $timingClamped,
            ],
            'level_stats' => [
                'attempts_count' => $level->attempts_count,
                'clears_count' => $level->clears_count,
                'clear_rate' => $level->clear_rate,
                'best_time_ms' => $level->best_time_ms,
            ],
            'leaderboard' => $leaderboard,
        ], 201);
    }

    /**
     * POST /api/levels/{shareCode}/hint
     * Returns ONLY ONE color path from verified_solution to preserve challenge.
     */
    public function hint(Request $request, string $shareCode): JsonResponse
    {
        $level = Level::query()
            ->where('share_code', strtoupper(trim($shareCode)))
            ->where('is_published', true)
            ->firstOrFail();

        $validated = $request->validate([
            'exclude_colors' => ['nullable', 'array'],
            'exclude_colors.*' => ['string', 'max:20'],
        ]);

        $exclude = array_map('strtolower', $validated['exclude_colors'] ?? []);
        $solution = $level->verified_solution ?? [];

        $chosenColor = null;
        foreach (array_keys($solution) as $color) {
            if (! in_array(strtolower((string) $color), $exclude, true)) {
                $chosenColor = (string) $color;
                break;
            }
        }

        if ($chosenColor === null && count($solution) > 0) {
            $chosenColor = (string) array_key_first($solution);
        }

        if ($chosenColor === null) {
            return response()->json([
                'message' => 'Hint tidak tersedia untuk level ini.',
            ], 404);
        }

        return response()->json([
            'share_code' => $level->share_code,
            'hint' => [
                'color' => $chosenColor,
                'path' => $solution[$chosenColor],
            ],
            'note' => 'Menggunakan Hint akan menandai run ini (skor x0.75, maks 2 bintang).',
        ]);
    }

    /**
     * POST /api/levels
     * Publish a community level from Level Builder — MUST pass FlowSolutionVerifier!
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:80'],
            'author_name' => ['nullable', 'string', 'max:40'],
            'difficulty' => ['nullable', 'in:easy,medium,hard'],
            'grid_size' => ['required', 'integer', 'min:5', 'max:8'],
            'board_config' => ['required', 'array'],
            'board_config.pairs' => ['required', 'array', 'min:2', 'max:8'],
            'board_config.walls' => ['nullable', 'array'],
            'board_config.bridges' => ['nullable', 'array'],
            'solution_paths' => ['required', 'array', 'min:2'],
        ]);

        $gridSize = (int) $validated['grid_size'];
        $boardConfig = [
            'pairs' => $validated['board_config']['pairs'],
            'walls' => $validated['board_config']['walls'] ?? [],
            'bridges' => $validated['board_config']['bridges'] ?? [],
        ];

        $boardValidation = $this->verifier->validateBoardConfig($gridSize, $boardConfig);
        if (! $boardValidation['valid']) {
            return response()->json([
                'published' => false,
                'status' => 'INVALID_BOARD',
                'message' => $boardValidation['errors'][0] ?? 'Konfigurasi papan tidak valid.',
                'errors' => $boardValidation['errors'],
            ], 422);
        }

        $verification = $this->verifier->verify(
            $gridSize,
            $boardValidation['normalized_board'],
            $validated['solution_paths']
        );

        if (! $verification['valid']) {
            $failedChecks = array_keys(array_filter(
                $verification['checks'],
                static fn (bool $passed): bool => ! $passed
            ));

            $this->logAntiCheatRejection('anticheat.builder_unsolvable', $request, [
                'mode' => 'builder',
                'grid_size' => $gridSize,
                'status' => 'UNSOLVABLE_LEVEL',
                'failed_checks' => $failedChecks,
                'errors_count' => count($verification['errors']),
                'first_error' => $verification['errors'][0] ?? null,
            ]);

            return response()->json([
                'published' => false,
                'status' => 'UNSOLVABLE_LEVEL',
                'message' => 'Level ditolak: solusi uji Anda belum lolos verifikasi FlowSolutionVerifier.',
                'errors' => $verification['errors'],
                'checks' => $verification['checks'],
                'metrics' => $verification['metrics'],
            ], 422);
        }

        $difficulty = $validated['difficulty'] ?? $this->inferDifficulty(
            $gridSize,
            count($boardValidation['normalized_board']['bridges']),
            count($boardValidation['normalized_board']['walls'])
        );

        $authorName = trim((string) ($validated['author_name'] ?? ''));
        if ($authorName === '') {
            $authorName = 'Community Architect';
        }

        $level = Level::query()->create([
            'share_code' => $this->generateUniqueShareCode('PF-'),
            'title' => trim($validated['title']),
            'author_name' => mb_substr($authorName, 0, 40),
            'category' => 'community',
            'difficulty' => $difficulty,
            'sort_order' => 0,
            'grid_size' => $gridSize,
            'board_config' => $boardValidation['normalized_board'],
            'verified_solution' => $verification['normalized_paths'],
            'optimal_coverage' => max(60, $verification['metrics']['coverage_pct']),
            'attempts_count' => 1,
            'clears_count' => 1,
            'is_published' => true,
        ]);

        return response()->json([
            'published' => true,
            'status' => 'PUBLISHED',
            'level' => $level->toPlayablePayload(),
            'share_url' => url('/play/'.$level->share_code),
            'verification' => [
                'checks' => $verification['checks'],
                'metrics' => $verification['metrics'],
                'verified_hash' => $verification['verified_hash'],
            ],
        ], 201);
    }

    /**
     * GET /api/runs/{id}/replay
     */
    public function replay(int $id): JsonResponse
    {
        $run = LevelRun::query()
            ->with('level')
            ->findOrFail($id);

        return response()->json([
            'run' => [
                'id' => $run->id,
                'player_name' => $run->player_name,
                'duration_ms' => $run->duration_ms,
                'moves_count' => $run->moves_count,
                'coverage_pct' => $run->coverage_pct,
                'stars' => $run->stars,
                'score' => $run->score,
                'verified_hash' => $run->verified_hash,
                'submitted_paths' => $run->submitted_paths,
                'created_at' => $run->created_at?->toIso8601String(),
            ],
            'level' => $run->level?->toPlayablePayload(),
        ]);
    }

    /**
     * POST /api/admin/reset
     * Protected secret endpoint for /reset popup to wipe all player progress.
     */
    public function resetProgress(Request $request): JsonResponse
    {
        $configuredPassword = (string) config('packetflow.reset_password', '');
        if ($configuredPassword === '') {
            return response()->json([
                'reset' => false,
                'message' => 'PACKETFLOW_RESET_PASSWORD belum dikonfigurasi di file .env server.',
            ], 503);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'max:128'],
            'scope' => ['nullable', 'in:runs_only,factory_reset'],
        ]);

        if (! hash_equals($configuredPassword, $validated['password'])) {
            return response()->json([
                'reset' => false,
                'message' => 'Password salah. Akses reset ditolak.',
            ], 403);
        }

        $scope = (string) ($validated['scope'] ?? 'runs_only');

        $summary = DB::transaction(function () use ($scope): array {
            $deletedRuns = LevelRun::query()->count();
            LevelRun::query()->delete();

            $deletedCommunity = 0;
            if ($scope === 'factory_reset') {
                $deletedCommunity = Level::query()
                    ->whereIn('category', ['community', 'daily'])
                    ->delete();
                Level::query()->update([
                    'attempts_count' => 0,
                    'clears_count' => 0,
                    'best_time_ms' => null,
                ]);
                (new LevelSeeder)->run();
            } else {
                Level::query()->update([
                    'attempts_count' => 0,
                    'clears_count' => 0,
                    'best_time_ms' => null,
                ]);
            }

            return [
                'deleted_runs' => $deletedRuns,
                'deleted_custom_levels' => $deletedCommunity,
                'levels_count' => Level::query()->count(),
            ];
        });

        return response()->json([
            'reset' => true,
            'scope' => $scope,
            'summary' => $summary,
            'message' => $scope === 'factory_reset'
                ? 'Seluruh progres pemain dihapus dan database dikembalikan ke kondisi demo awal.'
                : 'Seluruh progres, skor leaderboard, dan statistik pemain berhasil dihapus bersih.',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topLeaderboard(Level $level): array
    {
        $runs = $level->runs()
            ->orderByDesc('score')
            ->orderBy('duration_ms')
            ->orderBy('id')
            ->limit(10)
            ->get();

        $entries = [];
        foreach ($runs as $idx => $run) {
            $entries[] = $run->toLeaderboardEntry($idx + 1);
        }

        return $entries;
    }

    private function generateUniqueShareCode(string $prefix = 'PF-'): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $suffixLen = max(4, 7 - strlen($prefix));

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < $suffixLen; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = $prefix.$suffix;
            if (! Level::query()->where('share_code', $code)->exists()) {
                return $code;
            }
        }

        return $prefix.strtoupper(bin2hex(random_bytes(3)));
    }

    private function inferDifficulty(int $gridSize, int $bridgeCount, int $wallCount): string
    {
        if ($gridSize >= 7 || $bridgeCount >= 2) {
            return 'hard';
        }
        if ($gridSize === 6 || $bridgeCount >= 1 || $wallCount >= 2) {
            return 'medium';
        }

        return 'easy';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logAntiCheatRejection(string $event, Request $request, array $context): void
    {
        Log::channel('packetflow_json')->warning($event, array_merge($context, [
            'event' => $event,
            'path' => $request->path(),
            'ip_hash' => hash('sha256', (string) $request->ip().'|'.(string) config('app.key')),
        ]));
    }
}
