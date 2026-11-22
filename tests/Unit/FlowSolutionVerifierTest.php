<?php

namespace Tests\Unit;

use App\Services\CampaignLevelCatalog;
use App\Services\FlowSolutionVerifier;
use PHPUnit\Framework\TestCase;

class FlowSolutionVerifierTest extends TestCase
{
    private FlowSolutionVerifier $verifier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new FlowSolutionVerifier;
    }

    public function test_all_12_campaign_levels_pass_verifier_with_100_percent_coverage(): void
    {
        $levels = CampaignLevelCatalog::campaignLevels();
        $this->assertCount(12, $levels);

        foreach ($levels as $level) {
            $result = $this->verifier->verify(
                $level['grid_size'],
                $level['board_config'],
                $level['verified_solution']
            );

            $this->assertTrue(
                $result['valid'],
                "Campaign level {$level['share_code']} ({$level['title']}) failed: ".implode('; ', $result['errors'])
            );
            $this->assertSame(100, $result['metrics']['coverage_pct'], "Level {$level['share_code']} coverage should be 100%");
            $this->assertNotNull($result['verified_hash']);
            $this->assertSame(64, strlen($result['verified_hash']));
        }
    }

    public function test_community_starters_and_daily_transforms_pass_verifier(): void
    {
        foreach (CampaignLevelCatalog::communityStarterLevels() as $level) {
            $result = $this->verifier->verify(
                $level['grid_size'],
                $level['board_config'],
                $level['verified_solution']
            );
            $this->assertTrue($result['valid'], "Community level {$level['share_code']} failed: ".implode('; ', $result['errors']));
        }

        for ($day = 1; $day <= 14; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $daily = CampaignLevelCatalog::dailyTemplateForDate($date);
            $result = $this->verifier->verify(
                $daily['grid_size'],
                $daily['board_config'],
                $daily['verified_solution']
            );
            $this->assertTrue($result['valid'], "Daily template for {$date} failed: ".implode('; ', $result['errors']));
        }
    }

    public function test_accepts_reversed_path_direction_and_normalizes_hash(): void
    {
        $level = CampaignLevelCatalog::campaignLevels()[0];
        $forward = $this->verifier->verify($level['grid_size'], $level['board_config'], $level['verified_solution']);

        $reversedSolution = $level['verified_solution'];
        $reversedSolution['cyan'] = array_reverse($reversedSolution['cyan']);
        $reversed = $this->verifier->verify($level['grid_size'], $level['board_config'], $reversedSolution);

        $this->assertTrue($reversed['valid']);
        $this->assertSame($forward['verified_hash'], $reversed['verified_hash']);
    }

    public function test_rejects_wall_violation_collision_diagonal_and_bridge_turn(): void
    {
        // Wall violation on level 3 (wall at [1,2])
        $wallLevel = CampaignLevelCatalog::campaignLevels()[2];
        $badWallPaths = $wallLevel['verified_solution'];
        $badWallPaths['cyan'] = [[1, 0], [1, 1], [1, 2], [0, 2], [0, 3]];
        $wallRes = $this->verifier->verify($wallLevel['grid_size'], $wallLevel['board_config'], $badWallPaths);
        $this->assertFalse($wallRes['valid']);
        $this->assertFalse($wallRes['checks']['no_wall_violations']);

        // Diagonal jump on level 1
        $basicLevel = CampaignLevelCatalog::campaignLevels()[0];
        $diagonalPaths = $basicLevel['verified_solution'];
        $diagonalPaths['cyan'] = [[0, 0], [1, 1], [2, 2], [3, 2]];
        $diagRes = $this->verifier->verify($basicLevel['grid_size'], $basicLevel['board_config'], $diagonalPaths);
        $this->assertFalse($diagRes['valid']);
        $this->assertFalse($diagRes['checks']['orthogonal_steps']);

        // Turning 90 degrees inside bridge on level 4 (bridge at [2,2])
        $bridgeBoard = [
            'pairs' => [
                ['color' => 'cyan', 'start' => [2, 0], 'end' => [4, 2]],
                ['color' => 'amber', 'start' => [0, 0], 'end' => [0, 4]],
            ],
            'walls' => [],
            'bridges' => [[2, 2]],
        ];
        $turnInBridge = [
            'cyan' => [[2, 0], [2, 1], [2, 2], [3, 2], [4, 2]],
            'amber' => [[0, 0], [0, 1], [0, 2], [0, 3], [0, 4]],
        ];
        $bridgeRes = $this->verifier->verify(5, $bridgeBoard, $turnInBridge);
        $this->assertFalse($bridgeRes['valid']);
        $this->assertFalse($bridgeRes['checks']['valid_bridges']);
    }
}
