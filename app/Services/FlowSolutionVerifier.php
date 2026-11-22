<?php

namespace App\Services;

class FlowSolutionVerifier
{
    public const MIN_GRID_SIZE = 5;

    public const MAX_GRID_SIZE = 8;

    public const DEFAULT_ALLOWED_COLORS = [
        'cyan', 'amber', 'rose', 'emerald', 'violet', 'orange', 'sky', 'pink',
    ];

    /**
     * Validate a board configuration before publishing or verifying solutions.
     *
     * @return array{valid: bool, errors: array<int, string>, normalized_board: array<string, mixed>}
     */
    public function validateBoardConfig(int $gridSize, array $boardConfig): array
    {
        $errors = [];
        $hasConfig = function_exists('app') && app()->bound('config');
        $minSize = $hasConfig ? (int) config('packetflow.min_grid_size', self::MIN_GRID_SIZE) : self::MIN_GRID_SIZE;
        $maxSize = $hasConfig ? (int) config('packetflow.max_grid_size', self::MAX_GRID_SIZE) : self::MAX_GRID_SIZE;
        $allowedColors = $hasConfig ? config('packetflow.allowed_colors', self::DEFAULT_ALLOWED_COLORS) : self::DEFAULT_ALLOWED_COLORS;

        if ($gridSize < $minSize || $gridSize > $maxSize) {
            $errors[] = "Grid size must be between {$minSize} and {$maxSize}.";
        }

        $pairs = $boardConfig['pairs'] ?? null;
        $walls = $boardConfig['walls'] ?? [];
        $bridges = $boardConfig['bridges'] ?? [];

        if (! is_array($pairs) || count($pairs) < 2 || count($pairs) > 8) {
            $errors[] = 'Board must contain between 2 and 8 color pairs.';
            $pairs = is_array($pairs) ? $pairs : [];
        }

        if (! is_array($walls)) {
            $errors[] = 'Walls must be an array of [row, col] coordinates.';
            $walls = [];
        }

        if (! is_array($bridges)) {
            $errors[] = 'Bridges must be an array of [row, col] coordinates.';
            $bridges = [];
        }

        $wallKeys = [];
        $normalizedWalls = [];
        foreach ($walls as $idx => $coord) {
            if (! $this->isValidCoord($coord, $gridSize)) {
                $errors[] = "Wall #{$idx} is outside grid bounds.";

                continue;
            }
            $r = (int) $coord[0];
            $c = (int) $coord[1];
            $key = $this->cellKey($r, $c);
            if (! isset($wallKeys[$key])) {
                $wallKeys[$key] = true;
                $normalizedWalls[] = [$r, $c];
            }
        }

        $bridgeKeys = [];
        $normalizedBridges = [];
        foreach ($bridges as $idx => $coord) {
            if (! $this->isValidCoord($coord, $gridSize)) {
                $errors[] = "Bridge #{$idx} is outside grid bounds.";

                continue;
            }
            $r = (int) $coord[0];
            $c = (int) $coord[1];
            $key = $this->cellKey($r, $c);
            if (isset($wallKeys[$key])) {
                $errors[] = "Bridge at [{$r},{$c}] conflicts with a wall.";

                continue;
            }
            if (! isset($bridgeKeys[$key])) {
                $bridgeKeys[$key] = true;
                $normalizedBridges[] = [$r, $c];
            }
        }

        $seenColors = [];
        $endpointKeys = [];
        $normalizedPairs = [];

        foreach ($pairs as $idx => $pair) {
            if (! is_array($pair)) {
                $errors[] = "Pair #{$idx} must be an object.";

                continue;
            }

            $color = isset($pair['color']) ? strtolower(trim((string) $pair['color'])) : '';
            if ($color === '' || ! in_array($color, $allowedColors, true)) {
                $errors[] = "Pair #{$idx} uses an unsupported color '{$color}'.";

                continue;
            }

            if (isset($seenColors[$color])) {
                $errors[] = "Duplicate color '{$color}' in board pairs.";

                continue;
            }
            $seenColors[$color] = true;

            $start = $pair['start'] ?? null;
            $end = $pair['end'] ?? null;

            if (! $this->isValidCoord($start, $gridSize) || ! $this->isValidCoord($end, $gridSize)) {
                $errors[] = "Pair '{$color}' has endpoints outside grid bounds.";

                continue;
            }

            $sr = (int) $start[0];
            $sc = (int) $start[1];
            $er = (int) $end[0];
            $ec = (int) $end[1];

            $startKey = $this->cellKey($sr, $sc);
            $endKey = $this->cellKey($er, $ec);

            if ($startKey === $endKey) {
                $errors[] = "Pair '{$color}' start and end cannot occupy the same cell.";

                continue;
            }

            foreach ([$startKey => [$sr, $sc], $endKey => [$er, $ec]] as $ek => $ep) {
                if (isset($wallKeys[$ek])) {
                    $errors[] = "Endpoint for '{$color}' at [{$ep[0]},{$ep[1]}] cannot be placed on a wall.";
                }
                if (isset($bridgeKeys[$ek])) {
                    $errors[] = "Endpoint for '{$color}' at [{$ep[0]},{$ep[1]}] cannot be placed on a bridge.";
                }
                if (isset($endpointKeys[$ek])) {
                    $errors[] = "Cell [{$ep[0]},{$ep[1]}] is already occupied by another endpoint.";
                }
                $endpointKeys[$ek] = $color;
            }

            $normalizedPairs[] = [
                'color' => $color,
                'start' => [$sr, $sc],
                'end' => [$er, $ec],
            ];
        }

        return [
            'valid' => count($errors) === 0,
            'errors' => $errors,
            'normalized_board' => [
                'pairs' => $normalizedPairs,
                'walls' => $normalizedWalls,
                'bridges' => $normalizedBridges,
            ],
        ];
    }

    /**
     * Deterministically verify a player's submitted paths against a board configuration.
     *
     * @return array{
     *   valid: bool,
     *   errors: array<int, string>,
     *   checks: array<string, bool>,
     *   metrics: array<string, int>,
     *   normalized_paths: array<string, array<int, array{0: int, 1: int}>>,
     *   verified_hash: ?string
     * }
     */
    public function verify(int $gridSize, array $boardConfig, array $submittedPaths): array
    {
        $boardCheck = $this->validateBoardConfig($gridSize, $boardConfig);
        $errors = $boardCheck['errors'];

        $checks = [
            'grid_bounds' => $boardCheck['valid'],
            'all_pairs_present' => true,
            'endpoints_matched' => true,
            'orthogonal_steps' => true,
            'no_wall_violations' => true,
            'no_collisions' => true,
            'valid_bridges' => true,
        ];

        $board = $boardCheck['normalized_board'];
        $pairs = $board['pairs'];
        $walls = $board['walls'];
        $bridges = $board['bridges'];

        $wallSet = [];
        foreach ($walls as [$r, $c]) {
            $wallSet[$this->cellKey($r, $c)] = true;
        }

        $bridgeSet = [];
        foreach ($bridges as [$r, $c]) {
            $bridgeSet[$this->cellKey($r, $c)] = true;
        }

        $expectedColors = [];
        foreach ($pairs as $pair) {
            $expectedColors[$pair['color']] = $pair;
        }

        // Check for unexpected colors
        foreach (array_keys($submittedPaths) as $submittedColor) {
            if (! isset($expectedColors[$submittedColor])) {
                $checks['all_pairs_present'] = false;
                $errors[] = "Unexpected path color '{$submittedColor}' not defined in level.";
            }
        }

        $normalOccupancy = []; // cellKey => color
        $bridgeOccupancy = []; // cellKey => ['H' => color, 'V' => color]
        $coveredCells = [];    // cellKey => true
        $normalizedPaths = [];
        $pairsConnected = 0;
        $totalPathLength = 0;

        foreach ($expectedColors as $color => $pair) {
            $rawPath = $submittedPaths[$color] ?? null;

            if (! is_array($rawPath) || count($rawPath) < 2) {
                $checks['all_pairs_present'] = false;
                $errors[] = "Missing or incomplete path for color '{$color}'.";

                continue;
            }

            // Validate coordinates & cast to int pairs
            $coords = [];
            $pathInBounds = true;
            foreach ($rawPath as $stepIdx => $coord) {
                if (! $this->isValidCoord($coord, $gridSize)) {
                    $checks['grid_bounds'] = false;
                    $pathInBounds = false;
                    $errors[] = "Path '{$color}' step #{$stepIdx} is out of grid bounds.";

                    break;
                }
                $coords[] = [(int) $coord[0], (int) $coord[1]];
            }

            if (! $pathInBounds) {
                continue;
            }

            // Check start & end (allow either direction, normalize to start -> end)
            $first = $coords[0];
            $last = $coords[count($coords) - 1];
            $start = $pair['start'];
            $end = $pair['end'];

            $matchesForward = ($first[0] === $start[0] && $first[1] === $start[1] && $last[0] === $end[0] && $last[1] === $end[1]);
            $matchesReverse = ($first[0] === $end[0] && $first[1] === $end[1] && $last[0] === $start[0] && $last[1] === $start[1]);

            if (! $matchesForward && ! $matchesReverse) {
                $checks['endpoints_matched'] = false;
                $errors[] = "Path '{$color}' must connect [{$start[0]},{$start[1]}] and [{$end[0]},{$end[1]}].";

                continue;
            }

            if ($matchesReverse) {
                $coords = array_reverse($coords);
            }

            $normalizedPaths[$color] = $coords;
            $seenInSelf = [];
            $pathValid = true;
            $len = count($coords);

            for ($i = 0; $i < $len; $i++) {
                [$r, $c] = $coords[$i];
                $key = $this->cellKey($r, $c);

                // Orthogonal adjacency check
                if ($i > 0) {
                    [$pr, $pc] = $coords[$i - 1];
                    $manhattan = abs($r - $pr) + abs($c - $pc);
                    if ($manhattan !== 1) {
                        $checks['orthogonal_steps'] = false;
                        $pathValid = false;
                        $errors[] = "Path '{$color}' has non-orthogonal jump from [{$pr},{$pc}] to [{$r},{$c}].";
                    }
                }

                // Self-overlap check
                if (isset($seenInSelf[$key])) {
                    $checks['no_collisions'] = false;
                    $pathValid = false;
                    $errors[] = "Path '{$color}' visits cell [{$r},{$c}] more than once.";
                }
                $seenInSelf[$key] = true;

                // Wall check
                if (isset($wallSet[$key])) {
                    $checks['no_wall_violations'] = false;
                    $pathValid = false;
                    $errors[] = "Path '{$color}' crosses a wall at [{$r},{$c}].";

                    continue;
                }

                // Bridge vs normal cell collision check
                if (isset($bridgeSet[$key])) {
                    if ($i === 0 || $i === $len - 1) {
                        $checks['valid_bridges'] = false;
                        $pathValid = false;
                        $errors[] = "Path '{$color}' cannot start or end on bridge [{$r},{$c}].";

                        continue;
                    }

                    [$pr, $pc] = $coords[$i - 1];
                    [$nr, $nc] = $coords[$i + 1];

                    $isHorizontal = ($pr === $r && $nr === $r && $pc !== $nc);
                    $isVertical = ($pc === $c && $nc === $c && $pr !== $nr);

                    if (! $isHorizontal && ! $isVertical) {
                        $checks['valid_bridges'] = false;
                        $pathValid = false;
                        $errors[] = "Path '{$color}' cannot turn inside bridge [{$r},{$c}]; crossings must go straight through.";

                        continue;
                    }

                    $axis = $isHorizontal ? 'H' : 'V';
                    if (isset($bridgeOccupancy[$key][$axis])) {
                        $other = $bridgeOccupancy[$key][$axis];
                        $checks['no_collisions'] = false;
                        $checks['valid_bridges'] = false;
                        $pathValid = false;
                        $errors[] = "Bridge [{$r},{$c}] already has a {$axis} path ('{$other}'); '{$color}' collides.";
                    } else {
                        $bridgeOccupancy[$key][$axis] = $color;
                    }
                } else {
                    if (isset($normalOccupancy[$key])) {
                        $other = $normalOccupancy[$key];
                        $checks['no_collisions'] = false;
                        $pathValid = false;
                        $errors[] = "Collision at [{$r},{$c}] between '{$other}' and '{$color}'.";
                    } else {
                        $normalOccupancy[$key] = $color;
                    }
                }

                $coveredCells[$key] = true;
            }

            if ($pathValid) {
                $pairsConnected++;
            }
            $totalPathLength += $len;
        }

        $totalPlayableCells = max(1, ($gridSize * $gridSize) - count($walls));
        $coveredCount = count($coveredCells);
        $coveragePct = min(100, (int) round(($coveredCount / $totalPlayableCells) * 100));

        $bridgesUsed = 0;
        foreach ($bridgeOccupancy as $axes) {
            if (isset($axes['H']) && isset($axes['V'])) {
                $bridgesUsed++;
            }
        }

        $isValid = count($errors) === 0
            && $pairsConnected === count($pairs)
            && ! in_array(false, $checks, true);

        ksort($normalizedPaths);
        $verifiedHash = $isValid
            ? hash('sha256', json_encode([
                'grid_size' => $gridSize,
                'board' => $board,
                'paths' => $normalizedPaths,
            ], JSON_UNESCAPED_SLASHES))
            : null;

        return [
            'valid' => $isValid,
            'errors' => $errors,
            'checks' => $checks,
            'metrics' => [
                'total_playable_cells' => $totalPlayableCells,
                'covered_cells' => $coveredCount,
                'coverage_pct' => $coveragePct,
                'pairs_connected' => $pairsConnected,
                'total_pairs' => count($pairs),
                'bridges_used' => $bridgesUsed,
                'total_path_length' => $totalPathLength,
            ],
            'normalized_paths' => $normalizedPaths,
            'verified_hash' => $verifiedHash,
        ];
    }

    /**
     * Server-authoritative score and star rating calculation.
     *
     * @return array{stars: int, score: int, breakdown: array<string, int|float>}
     */
    public function calculateScore(
        int $gridSize,
        int $coveragePct,
        int $optimalCoverage,
        int $durationMs,
        int $movesCount,
        int $pairCount,
        bool $usedHint = false
    ): array {
        $safeDurationMs = max(500, $durationMs);
        $safeMoves = max($pairCount, $movesCount);

        if ($coveragePct >= $optimalCoverage && ! $usedHint) {
            $stars = 3;
        } elseif ($coveragePct >= max(80, $optimalCoverage - 15)) {
            $stars = 2;
        } else {
            $stars = 1;
        }

        $baseScore = 1000 * max(1, $gridSize - 3);
        $coverageBonus = $coveragePct * 15;
        $speedBonus = max(0, 1500 - (int) floor($safeDurationMs / 120));
        $extraMoves = max(0, $safeMoves - $pairCount);
        $efficiencyBonus = max(0, 500 - ($extraMoves * 25));

        $rawTotal = $baseScore + $coverageBonus + $speedBonus + $efficiencyBonus;
        $hintMultiplier = $usedHint ? 0.75 : 1.0;
        $finalScore = (int) round($rawTotal * $hintMultiplier);

        return [
            'stars' => $stars,
            'score' => $finalScore,
            'breakdown' => [
                'base_score' => $baseScore,
                'coverage_bonus' => $coverageBonus,
                'speed_bonus' => $speedBonus,
                'efficiency_bonus' => $efficiencyBonus,
                'hint_multiplier' => $hintMultiplier,
            ],
        ];
    }

    private function isValidCoord(mixed $coord, int $gridSize): bool
    {
        if (! is_array($coord) || count($coord) !== 2) {
            return false;
        }

        if (! is_int($coord[0]) && ! ctype_digit((string) $coord[0])) {
            return false;
        }
        if (! is_int($coord[1]) && ! ctype_digit((string) $coord[1])) {
            return false;
        }

        $r = (int) $coord[0];
        $c = (int) $coord[1];

        return $r >= 0 && $r < $gridSize && $c >= 0 && $c < $gridSize;
    }

    private function cellKey(int $r, int $c): string
    {
        return $r.','.$c;
    }
}
