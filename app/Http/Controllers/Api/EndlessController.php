<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EndlessSessionService;
use App\Services\FlowSolutionVerifier;
use App\Services\ProceduralLevelGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EndlessController extends Controller
{
    public function __construct(
        private readonly ProceduralLevelGenerator $generator,
        private readonly EndlessSessionService $sessionService,
        private readonly FlowSolutionVerifier $verifier,
    ) {}

    /**
     * POST /api/endless/next
     * Generates a fresh guaranteed-solvable procedural map for Level 13+ Endless Protocol.
     */
    public function next(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'grid_size' => ['nullable', 'integer', 'min:5', 'max:8'],
        ]);

        $stage = (int) ($validated['stage'] ?? 1);
        $preferredGrid = isset($validated['grid_size']) ? (int) $validated['grid_size'] : null;

        $generated = $this->generator->generate($stage, $preferredGrid);
        $tokens = $this->sessionService->issue($generated, (string) $request->ip());

        $board = $generated['board_config'];
        $shareCode = 'PF-INF-'.$stage;

        return response()->json([
            'level' => [
                'id' => null,
                'share_code' => $shareCode,
                'title' => 'Endless Protocol #'.$stage,
                'author_name' => 'Procedural Engine',
                'category' => 'endless',
                'difficulty' => $generated['difficulty'],
                'sort_order' => 13,
                'stage' => $stage,
                'grid_size' => $generated['grid_size'],
                'pairs_count' => count($board['pairs'] ?? []),
                'walls_count' => count($board['walls'] ?? []),
                'bridges_count' => count($board['bridges'] ?? []),
                'optimal_coverage' => $generated['optimal_coverage'],
                'attempts_count' => 0,
                'clears_count' => 0,
                'clear_rate' => 100.0,
                'best_time_ms' => null,
                'board_config' => $board,
            ],
            'endless_token' => $tokens['endless_token'],
            'hint_token' => $tokens['hint_token'],
            'issued_at_ms' => $tokens['issued_at_ms'],
            'generation_ms' => $generated['generation_ms'],
        ]);
    }

    /**
     * POST /api/endless/submit
     * Deterministically verifies an Endless run via HMAC endless_token + FlowSolutionVerifier.
     */
    public function submit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endless_token' => ['required', 'string', 'max:8192'],
            'player_name' => ['nullable', 'string', 'max:40'],
            'duration_ms' => ['required', 'integer', 'min:100', 'max:7200000'],
            'moves_count' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'used_hint' => ['nullable', 'boolean'],
            'paths' => ['required', 'array', 'min:2'],
        ]);

        $tokenCheck = $this->sessionService->verify($validated['endless_token']);
        if (! $tokenCheck['valid']) {
            Log::channel('packetflow_json')->warning('anticheat.token_rejected', [
                'event' => 'anticheat.token_rejected',
                'mode' => 'endless',
                'status' => 'TOKEN_REJECTED',
                'reason' => $tokenCheck['reason'],
                'path' => $request->path(),
                'ip_hash' => hash('sha256', (string) $request->ip().'|'.(string) config('app.key')),
            ]);

            return response()->json([
                'verified' => false,
                'status' => 'TOKEN_REJECTED',
                'message' => $tokenCheck['reason'],
                'token_verification' => $tokenCheck,
            ], 422);
        }

        $gridSize = (int) $tokenCheck['grid_size'];
        $boardConfig = (array) $tokenCheck['board_config'];
        $stage = (int) $tokenCheck['stage'];
        $optimalCoverage = (int) $tokenCheck['optimal_coverage'];

        $verification = $this->verifier->verify($gridSize, $boardConfig, $validated['paths']);
        if (! $verification['valid']) {
            $failedChecks = array_keys(array_filter(
                $verification['checks'],
                static fn (bool $passed): bool => ! $passed
            ));

            Log::channel('packetflow_json')->warning('anticheat.solution_rejected', [
                'event' => 'anticheat.solution_rejected',
                'mode' => 'endless',
                'stage' => $stage,
                'status' => 'SOLUTION_REJECTED',
                'failed_checks' => $failedChecks,
                'errors_count' => count($verification['errors']),
                'first_error' => $verification['errors'][0] ?? null,
                'path' => $request->path(),
                'ip_hash' => hash('sha256', (string) $request->ip().'|'.(string) config('app.key')),
            ]);

            return response()->json([
                'verified' => false,
                'status' => 'SOLUTION_REJECTED',
                'message' => $verification['errors'][0] ?? 'Solusi jalur Endless tidak valid.',
                'errors' => $verification['errors'],
                'checks' => $verification['checks'],
                'metrics' => $verification['metrics'],
            ], 422);
        }

        $serverElapsedMs = (int) $tokenCheck['server_elapsed_ms'];
        $clientDurationMs = (int) $validated['duration_ms'];
        $authoritativeDurationMs = max($clientDurationMs, max(250, $serverElapsedMs - 800));
        $timingClamped = $authoritativeDurationMs !== $clientDurationMs;

        $usedHint = (bool) ($validated['used_hint'] ?? false);
        $movesCount = (int) ($validated['moves_count'] ?? $verification['metrics']['total_pairs']);
        $playerName = trim((string) ($validated['player_name'] ?? '')) ?: 'Guest Router';

        $scoreResult = $this->verifier->calculateScore(
            $gridSize,
            $verification['metrics']['coverage_pct'],
            $optimalCoverage,
            $authoritativeDurationMs,
            $movesCount,
            $verification['metrics']['total_pairs'],
            $usedHint
        );

        // Stage streak multiplier bonus (+50 pts per endless stage)
        $streakBonus = ($stage - 1) * 50;
        $totalScore = $scoreResult['score'] + $streakBonus;

        return response()->json([
            'verified' => true,
            'status' => 'VERIFIED',
            'endless' => true,
            'stage' => $stage,
            'next_stage' => $stage + 1,
            'run' => [
                'id' => null,
                'rank' => null,
                'player_name' => mb_substr($playerName, 0, 40),
                'duration_ms' => $authoritativeDurationMs,
                'moves_count' => $movesCount,
                'coverage_pct' => $verification['metrics']['coverage_pct'],
                'stars' => $scoreResult['stars'],
                'score' => $totalScore,
                'verified_hash' => $verification['verified_hash'],
            ],
            'score_breakdown' => array_merge($scoreResult['breakdown'], [
                'stage_streak_bonus' => $streakBonus,
            ]),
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
        ], 200);
    }

    /**
     * POST /api/endless/hint
     * Decrypts opaque hint_token and reveals ONLY ONE color path.
     */
    public function hint(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hint_token' => ['required', 'string', 'max:16384'],
            'exclude_colors' => ['nullable', 'array'],
            'exclude_colors.*' => ['string', 'max:20'],
        ]);

        $res = $this->sessionService->extractOneHint(
            $validated['hint_token'],
            $validated['exclude_colors'] ?? []
        );

        if (! $res['valid']) {
            return response()->json([
                'message' => $res['reason'] ?? 'Hint tidak tersedia.',
            ], 422);
        }

        return response()->json([
            'hint' => [
                'color' => $res['color'],
                'path' => $res['path'],
            ],
            'note' => 'Menggunakan Hint akan menandai stage ini (skor x0.75, maks 2 bintang).',
        ]);
    }
}
