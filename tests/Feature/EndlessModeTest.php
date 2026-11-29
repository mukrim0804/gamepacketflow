<?php

namespace Tests\Feature;

use App\Services\FlowSolutionVerifier;
use App\Services\ProceduralLevelGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EndlessModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_procedural_generator_produces_30_valid_100_percent_coverage_maps(): void
    {
        $verifier = new FlowSolutionVerifier;
        $generator = new ProceduralLevelGenerator($verifier);

        for ($stage = 1; $stage <= 10; $stage++) {
            foreach ([null, 5, 6] as $gridChoice) {
                $generated = $generator->generate($stage, $gridChoice);
                $check = $verifier->verify(
                    $generated['grid_size'],
                    $generated['board_config'],
                    $generated['verified_solution']
                );

                $this->assertTrue(
                    $check['valid'],
                    "Generated endless map stage {$stage} (grid {$generated['grid_size']}) failed: ".implode('; ', $check['errors'])
                );
                $this->assertSame(100, $check['metrics']['coverage_pct']);
                $this->assertGreaterThanOrEqual(3, count($generated['board_config']['pairs']));
            }
        }
    }

    public function test_endless_api_next_hint_tamper_and_verified_submit_flow(): void
    {
        // 1. Request Endless Stage #1
        $nextRes = $this->postJson('/api/endless/next', ['stage' => 1, 'grid_size' => 6]);
        $nextRes->assertOk()
            ->assertJsonPath('level.category', 'endless')
            ->assertJsonPath('level.stage', 1)
            ->assertJsonPath('level.grid_size', 6)
            ->assertJsonStructure(['endless_token', 'hint_token', 'generation_ms', 'level' => ['board_config']])
            ->assertJsonMissingPath('level.verified_solution');

        $endlessToken = $nextRes->json('endless_token');
        $hintToken = $nextRes->json('hint_token');
        $pairs = $nextRes->json('level.board_config.pairs');

        // 2. Request hints one by one to reconstruct full valid solution (proving hint returns 1 path each)
        $reconstructedPaths = [];
        $excluded = [];
        foreach ($pairs as $_) {
            $hintRes = $this->postJson('/api/endless/hint', [
                'hint_token' => $hintToken,
                'exclude_colors' => $excluded,
            ]);
            $hintRes->assertOk()->assertJsonCount(2, 'hint');
            $color = $hintRes->json('hint.color');
            $reconstructedPaths[$color] = $hintRes->json('hint.path');
            $excluded[] = $color;
        }

        // 3. Forged endless_token must be rejected with HTTP 422
        $this->postJson('/api/endless/submit', [
            'endless_token' => $endlessToken.'forged',
            'player_name' => 'Cheater',
            'duration_ms' => 4000,
            'moves_count' => count($pairs),
            'paths' => $reconstructedPaths,
        ])->assertStatus(422)->assertJsonPath('status', 'TOKEN_REJECTED');

        // 4. Valid submission succeeds & returns next_stage = 2
        $submitRes = $this->postJson('/api/endless/submit', [
            'endless_token' => $endlessToken,
            'player_name' => 'Mukrim Endless',
            'duration_ms' => 8500,
            'moves_count' => count($pairs),
            'used_hint' => false,
            'paths' => $reconstructedPaths,
        ]);

        $submitRes->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('status', 'VERIFIED')
            ->assertJsonPath('stage', 1)
            ->assertJsonPath('next_stage', 2)
            ->assertJsonPath('run.stars', 3)
            ->assertJsonPath('run.coverage_pct', 100);
    }
}
