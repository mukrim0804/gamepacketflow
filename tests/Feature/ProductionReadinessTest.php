<?php

namespace Tests\Feature;

use App\Services\CampaignLevelCatalog;
use Database\Seeders\LevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok_with_database_latency(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonStructure([
                'status',
                'timestamp',
                'checks' => [
                    'database' => ['ok', 'latency_ms'],
                ],
            ]);

        $this->assertIsNumeric($response->json('checks.database.latency_ms'));
        $this->assertGreaterThanOrEqual(0, $response->json('checks.database.latency_ms'));
    }

    public function test_health_endpoint_returns_503_when_database_check_fails(): void
    {
        DB::partialMock()
            ->shouldReceive('select')
            ->once()
            ->with('SELECT 1')
            ->andThrow(new RuntimeException('Database unreachable'));

        $response = $this->getJson('/api/health');

        $response->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database.ok', false);
    }

    public function test_packetflow_json_channel_uses_monolog_json_formatter_and_logs_anticheat_rejections(): void
    {
        $this->seed(LevelSeeder::class);

        $this->assertSame(
            JsonFormatter::class,
            config('logging.channels.packetflow_json.formatter')
        );

        $catalogLevel = CampaignLevelCatalog::campaignLevels()[0];
        $startRes = $this->postJson('/api/levels/PF-C001/start');
        $startRes->assertOk();
        $runToken = (string) $startRes->json('run_token');

        $mockLogger = \Mockery::mock(LoggerInterface::class);
        $mockLogger->shouldReceive('warning')
            ->once()
            ->with('anticheat.token_rejected', \Mockery::on(function (array $context): bool {
                return ($context['mode'] ?? null) === 'level'
                    && ($context['share_code'] ?? null) === 'PF-C001'
                    && ($context['status'] ?? null) === 'TOKEN_REJECTED'
                    && isset($context['ip_hash']);
            }));
        $mockLogger->shouldReceive('warning')
            ->once()
            ->with('anticheat.solution_rejected', \Mockery::on(function (array $context): bool {
                return ($context['mode'] ?? null) === 'level'
                    && ($context['share_code'] ?? null) === 'PF-C001'
                    && ($context['status'] ?? null) === 'SOLUTION_REJECTED'
                    && in_array('orthogonal_steps', $context['failed_checks'] ?? [], true);
            }));

        Log::shouldReceive('channel')
            ->with('packetflow_json')
            ->twice()
            ->andReturn($mockLogger);

        // 1. Forged HMAC triggers structured warning without changing 422 response contract
        $this->postJson('/api/levels/PF-C001/submit', [
            'run_token' => $runToken.'forged',
            'player_name' => 'Bot',
            'duration_ms' => 1200,
            'moves_count' => 4,
            'paths' => $catalogLevel['verified_solution'],
        ])->assertStatus(422)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('status', 'TOKEN_REJECTED');

        // 2. Teleport path triggers structured geometric violation warning
        $forgedPaths = [];
        foreach ($catalogLevel['board_config']['pairs'] as $pair) {
            $forgedPaths[$pair['color']] = [$pair['start'], $pair['end']];
        }

        $this->postJson('/api/levels/PF-C001/submit', [
            'run_token' => $runToken,
            'player_name' => 'Bot',
            'duration_ms' => 1200,
            'moves_count' => 4,
            'paths' => $forgedPaths,
        ])->assertStatus(422)
            ->assertJsonPath('verified', false)
            ->assertJsonPath('status', 'SOLUTION_REJECTED')
            ->assertJsonPath('checks.orthogonal_steps', false);
    }

    public function test_explain_leaderboard_command_runs_successfully(): void
    {
        $this->seed(LevelSeeder::class);

        $this->artisan('packetflow:db:explain', ['--share-code' => 'PF-C001'])
            ->expectsOutputToContain('Leaderboard Top-N Query')
            ->expectsOutputToContain('Campaign Listing Query')
            ->assertExitCode(0);
    }
}
