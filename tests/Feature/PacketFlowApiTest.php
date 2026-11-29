<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Services\CampaignLevelCatalog;
use Database\Seeders\LevelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PacketFlowApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LevelSeeder::class);
    }

    public function test_can_list_campaign_levels_and_daily_without_leaking_solution(): void
    {
        $listRes = $this->getJson('/api/levels?category=campaign');
        $listRes->assertOk()
            ->assertJsonPath('count', 12)
            ->assertJsonStructure([
                'levels' => [
                    '*' => ['share_code', 'title', 'grid_size', 'difficulty', 'clear_rate'],
                ],
            ]);

        $detailRes = $this->getJson('/api/levels/PF-C001');
        $detailRes->assertOk()
            ->assertJsonPath('level.share_code', 'PF-C001')
            ->assertJsonMissingPath('level.verified_solution');

        $dailyRes = $this->getJson('/api/levels/daily');
        $dailyRes->assertOk()
            ->assertJsonStructure(['date', 'level' => ['share_code', 'board_config'], 'leaderboard'])
            ->assertJsonMissingPath('level.verified_solution');
    }

    public function test_full_start_submit_hint_and_replay_lifecycle(): void
    {
        $catalogLevel = CampaignLevelCatalog::campaignLevels()[3]; // Level 4 with bridge

        // 1. Start run to receive signed HMAC token
        $startRes = $this->postJson('/api/levels/PF-C004/start');
        $startRes->assertOk()->assertJsonStructure(['run_token', 'issued_at_ms']);
        $runToken = $startRes->json('run_token');

        // 2. Tampered token must be rejected
        $tamperedRes = $this->postJson('/api/levels/PF-C004/submit', [
            'run_token' => $runToken.'tampered',
            'player_name' => 'Cheater',
            'duration_ms' => 5000,
            'moves_count' => 5,
            'paths' => $catalogLevel['verified_solution'],
        ]);
        $tamperedRes->assertStatus(422)->assertJsonPath('status', 'TOKEN_REJECTED');

        // 3. Valid submission succeeds & computes server score/stars/hash
        $submitRes = $this->postJson('/api/levels/PF-C004/submit', [
            'run_token' => $runToken,
            'player_name' => 'Mukrim Tester',
            'duration_ms' => 9400,
            'moves_count' => 5,
            'used_hint' => false,
            'paths' => $catalogLevel['verified_solution'],
        ]);

        $submitRes->assertCreated()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('run.stars', 3)
            ->assertJsonPath('run.coverage_pct', 100);

        $runId = $submitRes->json('run.id');

        // 4. Hint returns ONLY 1 color path
        $hintRes = $this->postJson('/api/levels/PF-C004/hint', [
            'exclude_colors' => ['cyan'],
        ]);
        $hintRes->assertOk()
            ->assertJsonPath('hint.color', 'amber')
            ->assertJsonCount(2, 'hint');

        // 5. Watch Replay returns verified submitted_paths
        $replayRes = $this->getJson("/api/runs/{$runId}/replay");
        $replayRes->assertOk()
            ->assertJsonPath('run.player_name', 'Mukrim Tester')
            ->assertJsonStructure(['run' => ['submitted_paths', 'verified_hash'], 'level' => ['board_config']]);
    }

    public function test_level_builder_rejects_unsolvable_and_publishes_verified_level(): void
    {
        $board = [
            'pairs' => [
                ['color' => 'cyan', 'start' => [0, 0], 'end' => [0, 4]],
                ['color' => 'amber', 'start' => [2, 0], 'end' => [2, 4]],
            ],
            'walls' => [[0, 2]],
            'bridges' => [],
        ];

        // Impossible/invalid solution (tries to pass through wall [0,2])
        $badRes = $this->postJson('/api/levels', [
            'title' => 'Broken Wall Trap',
            'author_name' => 'Tester',
            'grid_size' => 5,
            'board_config' => $board,
            'solution_paths' => [
                'cyan' => [[0, 0], [0, 1], [0, 2], [0, 3], [0, 4]],
                'amber' => [[2, 0], [2, 1], [2, 2], [2, 3], [2, 4]],
            ],
        ]);
        $badRes->assertStatus(422)->assertJsonPath('status', 'UNSOLVABLE_LEVEL');

        // Valid detour around wall [0,2]
        $goodRes = $this->postJson('/api/levels', [
            'title' => 'Verified Detour',
            'author_name' => 'Mukrim',
            'grid_size' => 5,
            'board_config' => $board,
            'solution_paths' => [
                'cyan' => [[0, 0], [0, 1], [1, 1], [1, 2], [1, 3], [0, 3], [0, 4]],
                'amber' => [[2, 0], [2, 1], [2, 2], [2, 3], [2, 4]],
            ],
        ]);
        $goodRes->assertCreated()
            ->assertJsonPath('published', true)
            ->assertJsonPath('level.category', 'community');

        $shareCode = $goodRes->json('level.share_code');
        $this->assertTrue(Level::query()->where('share_code', $shareCode)->exists());
    }

    public function test_secret_reset_route_and_password_protected_reset_api(): void
    {
        config(['packetflow.reset_password' => 'super-secret-123']);

        // Secret /reset route renders app with openResetModal = true
        $this->get('/reset')
            ->assertOk()
            ->assertSee('"openResetModal":true', false);

        // Wrong password must return 403
        $this->postJson('/api/admin/reset', [
            'password' => 'wrong-pass',
            'scope' => 'runs_only',
        ])->assertStatus(403)->assertJsonPath('reset', false);

        // Valid password wipes all runs & resets attempt/clear counters
        $this->postJson('/api/admin/reset', [
            'password' => 'super-secret-123',
            'scope' => 'runs_only',
        ])->assertOk()->assertJsonPath('reset', true);

        $this->assertDatabaseCount('level_runs', 0);
        $this->assertSame(0, Level::query()->where('share_code', 'PF-C001')->value('clears_count'));

        // Factory reset re-seeds 12 campaign + 3 community + daily & demo runs
        $this->postJson('/api/admin/reset', [
            'password' => 'super-secret-123',
            'scope' => 'factory_reset',
        ])->assertOk()->assertJsonPath('reset', true);

        $this->assertGreaterThan(0, \App\Models\LevelRun::query()->count());
        $this->assertSame(12, Level::query()->where('category', 'campaign')->count());
    }
}
