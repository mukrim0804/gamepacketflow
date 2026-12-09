<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * GET /api/health
     * Lightweight liveness + database connectivity check (200 OK / 503 Service Unavailable).
     */
    public function __invoke(): JsonResponse
    {
        $startedAt = microtime(true);
        $databaseOk = false;

        try {
            DB::select('SELECT 1');
            $databaseOk = true;
        } catch (Throwable) {
            $databaseOk = false;
        }

        $latencyMs = round((microtime(true) - $startedAt) * 1000, 2);

        return response()->json([
            'status' => $databaseOk ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'checks' => [
                'database' => [
                    'ok' => $databaseOk,
                    'latency_ms' => $latencyMs,
                ],
            ],
        ], $databaseOk ? 200 : 503);
    }
}
