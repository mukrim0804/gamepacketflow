<?php

namespace App\Services;

class ProceduralLevelGenerator
{
    public function __construct(
        private readonly FlowSolutionVerifier $verifier,
    ) {}

    /**
     * Procedurally generate a 100%-solvable, 100%-coverage Flow puzzle using
     * solution-first partitioning + Warnsdorff-guided random walks + bridge seeding,
     * self-audited by FlowSolutionVerifier.
     *
     * @return array{
     *   stage: int,
     *   grid_size: int,
     *   difficulty: string,
     *   board_config: array<string, mixed>,
     *   verified_solution: array<string, array<int, array{0: int, 1: int}>>,
     *   optimal_coverage: int,
     *   verified_hash: string,
     *   generation_ms: float
     * }
     */
    public function generate(int $stage = 1, ?int $preferredGridSize = null): array
    {
        $started = microtime(true);
        $stage = max(1, min(9999, $stage));

        $gridSize = $this->resolveGridSize($stage, $preferredGridSize);
        $profile = $this->difficultyProfile($stage, $gridSize);

        for ($attempt = 0; $attempt < 45; $attempt++) {
            $candidate = $this->attemptPartition($gridSize, $profile);
            if ($candidate === null) {
                continue;
            }

            $check = $this->verifier->verify($gridSize, $candidate['board_config'], $candidate['solution']);
            if ($check['valid'] && $check['metrics']['coverage_pct'] === 100) {
                return [
                    'stage' => $stage,
                    'grid_size' => $gridSize,
                    'difficulty' => $profile['difficulty'],
                    'board_config' => $candidate['board_config'],
                    'verified_solution' => $check['normalized_paths'],
                    'optimal_coverage' => 100,
                    'verified_hash' => (string) $check['verified_hash'],
                    'generation_ms' => round((microtime(true) - $started) * 1000, 2),
                ];
            }
        }

        // Guaranteed mathematically valid fallback (random rotation + reflection + color permutation)
        return $this->transformedFallback($stage, $gridSize, $started);
    }

    private function resolveGridSize(int $stage, ?int $preferred): int
    {
        if ($preferred !== null && $preferred >= 5 && $preferred <= 8) {
            return $preferred;
        }

        if ($stage <= 2) {
            return 6;
        }
        if ($stage <= 5) {
            return 7;
        }

        return 8;
    }

    /**
     * @return array{difficulty: string, target_bridges: int, max_walls: int, min_pairs: int, max_pairs: int, max_path_len: int}
     */
    private function difficultyProfile(int $stage, int $gridSize): array
    {
        return match ($gridSize) {
            5 => [
                'difficulty' => 'easy',
                'target_bridges' => ($stage % 2 === 0) ? 1 : 0,
                'max_walls' => 3,
                'min_pairs' => 3,
                'max_pairs' => 5,
                'max_path_len' => 9,
            ],
            6 => [
                'difficulty' => 'medium',
                'target_bridges' => 1,
                'max_walls' => 4,
                'min_pairs' => 4,
                'max_pairs' => 6,
                'max_path_len' => 11,
            ],
            7 => [
                'difficulty' => $stage >= 4 ? 'hard' : 'medium',
                'target_bridges' => ($stage >= 4) ? 2 : 1,
                'max_walls' => 5,
                'min_pairs' => 5,
                'max_pairs' => 7,
                'max_path_len' => 12,
            ],
            default => [
                'difficulty' => 'hard',
                'target_bridges' => 2,
                'max_walls' => 6,
                'min_pairs' => 6,
                'max_pairs' => 8,
                'max_path_len' => 14,
            ],
        };
    }

    /**
     * @param  array{difficulty: string, target_bridges: int, max_walls: int, min_pairs: int, max_pairs: int, max_path_len: int}  $profile
     * @return array{board_config: array<string, mixed>, solution: array<string, array<int, array{0: int, 1: int}>>}|null
     */
    private function attemptPartition(int $n, array $profile): ?array
    {
        $colors = FlowSolutionVerifier::DEFAULT_ALLOWED_COLORS;
        shuffle($colors);

        $occupied = []; // cellKey => true (occupied by non-bridge path cell or wall)
        $bridgeSet = []; // cellKey => true
        $walls = [];
        $bridges = [];
        $paths = []; // color => [[r, c], ...]
        $colorIdx = 0;

        // 1. Seed perpendicular bridges on interior cells first
        $interior = [];
        for ($r = 1; $r <= $n - 2; $r++) {
            for ($c = 1; $c <= $n - 2; $c++) {
                $interior[] = [$r, $c];
            }
        }
        shuffle($interior);

        foreach ($interior as [$br, $bc]) {
            if (count($bridges) >= $profile['target_bridges']) {
                break;
            }
            if ($colorIdx + 2 > $profile['max_pairs']) {
                break;
            }

            $needed = [
                [$br, $bc],
                [$br, $bc - 1],
                [$br, $bc + 1],
                [$br - 1, $bc],
                [$br + 1, $bc],
            ];

            $canPlace = true;
            foreach ($needed as [$nr, $nc]) {
                $k = $this->key($nr, $nc);
                if (isset($occupied[$k]) || isset($bridgeSet[$k])) {
                    $canPlace = false;
                    break;
                }
            }
            if (! $canPlace) {
                continue;
            }

            $bKey = $this->key($br, $bc);
            $bridgeSet[$bKey] = true;
            $bridges[] = [$br, $bc];

            $colorH = $colors[$colorIdx++];
            $colorV = $colors[$colorIdx++];

            $paths[$colorH] = [[$br, $bc - 1], [$br, $bc], [$br, $bc + 1]];
            $paths[$colorV] = [[$br - 1, $bc], [$br, $bc], [$br + 1, $bc]];

            foreach ([[$br, $bc - 1], [$br, $bc + 1], [$br - 1, $bc], [$br + 1, $bc]] as [$ar, $ac]) {
                $occupied[$this->key($ar, $ac)] = true;
            }
        }

        // Extend both arms of every seeded bridge path to make routes wind organically
        foreach ($paths as $color => $coords) {
            $maxExtra = random_int(2, max(3, (int) floor($profile['max_path_len'] / 2)));
            $coords = $this->extendEnd($coords, $n, $occupied, $bridgeSet, $maxExtra, true);
            $coords = $this->extendEnd($coords, $n, $occupied, $bridgeSet, $maxExtra, false);
            $paths[$color] = $coords;
        }

        // 2. Partition remaining unvisited cells into winding paths using Warnsdorff heuristic
        while ($colorIdx < $profile['max_pairs']) {
            $start = $this->pickBestUnvisitedStart($n, $occupied, $bridgeSet);
            if ($start === null) {
                break;
            }

            $walk = [$start];
            $occupied[$this->key($start[0], $start[1])] = true;
            $targetLen = random_int(4, $profile['max_path_len']);

            while (count($walk) < $targetLen) {
                $head = $walk[count($walk) - 1];
                $next = $this->pickNextWarnsdorffNeighbor($head, $n, $occupied, $bridgeSet);
                if ($next === null) {
                    break;
                }
                $walk[] = $next;
                $occupied[$this->key($next[0], $next[1])] = true;
            }

            if (count($walk) >= 3) {
                $color = $colors[$colorIdx++];
                $paths[$color] = $walk;
            } else {
                // Pocket too short for a standalone path: try absorbing into adjacent path endpoints, else wall
                foreach ($walk as $cell) {
                    unset($occupied[$this->key($cell[0], $cell[1])]);
                }
                $absorbedAny = false;
                foreach ($walk as $cell) {
                    if ($this->tryAbsorbCell($cell, $paths, $occupied, $bridgeSet)) {
                        $absorbedAny = true;
                    } else {
                        $occupied[$this->key($cell[0], $cell[1])] = true;
                        $walls[] = $cell;
                    }
                }
                if (! $absorbedAny && count($walls) > $profile['max_walls']) {
                    return null;
                }
            }
        }

        // 3. Sweep any remaining free cells: absorb into adjacent path endpoints, otherwise turn into walls
        $remaining = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                $k = $this->key($r, $c);
                if (! isset($occupied[$k]) && ! isset($bridgeSet[$k])) {
                    $remaining[] = [$r, $c];
                }
            }
        }

        // Iteratively absorb as many cells as possible before converting leftovers to walls
        $progress = true;
        while ($progress && count($remaining) > 0) {
            $progress = false;
            $stillFree = [];
            foreach ($remaining as $cell) {
                if ($this->tryAbsorbCell($cell, $paths, $occupied, $bridgeSet)) {
                    $progress = true;
                } else {
                    $stillFree[] = $cell;
                }
            }
            $remaining = $stillFree;
        }

        foreach ($remaining as $cell) {
            $occupied[$this->key($cell[0], $cell[1])] = true;
            $walls[] = $cell;
        }

        // 4. Quality checks: pair count, wall budget, non-trivial path lengths
        if (count($paths) < $profile['min_pairs'] || count($walls) > $profile['max_walls']) {
            return null;
        }

        $nonTrivialCount = 0;
        $pairs = [];
        foreach ($paths as $color => $coords) {
            if (count($coords) < 3) {
                return null;
            }
            $start = $coords[0];
            $end = $coords[count($coords) - 1];
            $manhattan = abs($start[0] - $end[0]) + abs($start[1] - $end[1]);
            if (count($coords) >= 4 || $manhattan >= 2) {
                $nonTrivialCount++;
            }
            $pairs[] = [
                'color' => $color,
                'start' => $start,
                'end' => $end,
            ];
        }

        if ($nonTrivialCount < max(2, (int) ceil(count($paths) * 0.65))) {
            return null;
        }

        return [
            'board_config' => [
                'pairs' => $pairs,
                'walls' => $walls,
                'bridges' => $bridges,
            ],
            'solution' => $paths,
        ];
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $coords
     * @param  array<string, bool>  $occupied
     * @param  array<string, bool>  $bridgeSet
     * @return array<int, array{0: int, 1: int}>
     */
    private function extendEnd(
        array $coords,
        int $n,
        array &$occupied,
        array $bridgeSet,
        int $maxSteps,
        bool $atTail
    ): array {
        for ($s = 0; $s < $maxSteps; $s++) {
            $anchor = $atTail ? $coords[count($coords) - 1] : $coords[0];
            $next = $this->pickNextWarnsdorffNeighbor($anchor, $n, $occupied, $bridgeSet);
            if ($next === null) {
                break;
            }
            $occupied[$this->key($next[0], $next[1])] = true;
            if ($atTail) {
                $coords[] = $next;
            } else {
                array_unshift($coords, $next);
            }
        }

        return $coords;
    }

    /**
     * @param  array<string, bool>  $occupied
     * @param  array<string, bool>  $bridgeSet
     * @return array{0: int, 1: int}|null
     */
    private function pickBestUnvisitedStart(int $n, array $occupied, array $bridgeSet): ?array
    {
        $candidates = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                $k = $this->key($r, $c);
                if (isset($occupied[$k]) || isset($bridgeSet[$k])) {
                    continue;
                }
                $deg = $this->freeDegree($r, $c, $n, $occupied, $bridgeSet);
                $candidates[] = ['cell' => [$r, $c], 'deg' => $deg, 'rand' => random_int(0, 1000)];
            }
        }

        if (count($candidates) === 0) {
            return null;
        }

        // Prefer cells with degree >= 1 and smallest degree (corners/edges) so fewer pockets remain
        usort($candidates, static function (array $a, array $b): int {
            $aZero = $a['deg'] === 0 ? 1 : 0;
            $bZero = $b['deg'] === 0 ? 1 : 0;
            if ($aZero !== $bZero) {
                return $aZero <=> $bZero;
            }
            if ($a['deg'] !== $b['deg']) {
                return $a['deg'] <=> $b['deg'];
            }

            return $a['rand'] <=> $b['rand'];
        });

        return $candidates[0]['cell'];
    }

    /**
     * @param  array{0: int, 1: int}  $cell
     * @param  array<string, bool>  $occupied
     * @param  array<string, bool>  $bridgeSet
     * @return array{0: int, 1: int}|null
     */
    private function pickNextWarnsdorffNeighbor(array $cell, int $n, array $occupied, array $bridgeSet): ?array
    {
        $dirs = [[-1, 0], [1, 0], [0, -1], [0, 1]];
        $options = [];

        foreach ($dirs as [$dr, $dc]) {
            $nr = $cell[0] + $dr;
            $nc = $cell[1] + $dc;
            if ($nr < 0 || $nr >= $n || $nc < 0 || $nc >= $n) {
                continue;
            }
            $k = $this->key($nr, $nc);
            if (isset($occupied[$k]) || isset($bridgeSet[$k])) {
                continue;
            }
            $deg = $this->freeDegree($nr, $nc, $n, $occupied, $bridgeSet);
            $options[] = ['cell' => [$nr, $nc], 'deg' => $deg, 'rand' => random_int(0, 1000)];
        }

        if (count($options) === 0) {
            return null;
        }

        // Warnsdorff bias with 20% playful randomness
        if (random_int(1, 100) <= 20) {
            return $options[array_rand($options)]['cell'];
        }

        usort($options, static function (array $a, array $b): int {
            if ($a['deg'] !== $b['deg']) {
                return $a['deg'] <=> $b['deg'];
            }

            return $a['rand'] <=> $b['rand'];
        });

        return $options[0]['cell'];
    }

    /**
     * @param  array{0: int, 1: int}  $cell
     * @param  array<string, array<int, array{0: int, 1: int}>>  $paths
     * @param  array<string, bool>  $occupied
     * @param  array<string, bool>  $bridgeSet
     */
    private function tryAbsorbCell(array $cell, array &$paths, array &$occupied, array $bridgeSet): bool
    {
        $colorKeys = array_keys($paths);
        shuffle($colorKeys);

        foreach ($colorKeys as $color) {
            $coords = $paths[$color];
            if (count($coords) >= 16) {
                continue;
            }
            $head = $coords[0];
            $tail = $coords[count($coords) - 1];

            if (abs($tail[0] - $cell[0]) + abs($tail[1] - $cell[1]) === 1 && ! isset($bridgeSet[$this->key($tail[0], $tail[1])])) {
                $paths[$color][] = $cell;
                $occupied[$this->key($cell[0], $cell[1])] = true;

                return true;
            }
            if (abs($head[0] - $cell[0]) + abs($head[1] - $cell[1]) === 1 && ! isset($bridgeSet[$this->key($head[0], $head[1])])) {
                array_unshift($paths[$color], $cell);
                $occupied[$this->key($cell[0], $cell[1])] = true;

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, bool>  $occupied
     * @param  array<string, bool>  $bridgeSet
     */
    private function freeDegree(int $r, int $c, int $n, array $occupied, array $bridgeSet): int
    {
        $count = 0;
        foreach ([[-1, 0], [1, 0], [0, -1], [0, 1]] as [$dr, $dc]) {
            $nr = $r + $dr;
            $nc = $c + $dc;
            if ($nr < 0 || $nr >= $n || $nc < 0 || $nc >= $n) {
                continue;
            }
            $k = $this->key($nr, $nc);
            if (! isset($occupied[$k]) && ! isset($bridgeSet[$k])) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Guaranteed valid fallback using random rotation, mirror, and color permutation.
     *
     * @return array<string, mixed>
     */
    private function transformedFallback(int $stage, int $gridSize, float $started): array
    {
        $pool = array_values(array_filter(
            CampaignLevelCatalog::campaignLevels(),
            static fn (array $lvl): bool => $lvl['grid_size'] === $gridSize
        ));
        if (count($pool) === 0) {
            $pool = CampaignLevelCatalog::campaignLevels();
        }

        $base = $pool[array_rand($pool)];
        $n = $base['grid_size'];
        $rotation = random_int(0, 3);
        $mirror = (bool) random_int(0, 1);

        $palette = FlowSolutionVerifier::DEFAULT_ALLOWED_COLORS;
        shuffle($palette);
        $colorMap = [];
        foreach ($base['board_config']['pairs'] as $idx => $pair) {
            $colorMap[$pair['color']] = $palette[$idx];
        }

        $transform = static function (array $coord) use ($n, $rotation, $mirror): array {
            [$r, $c] = $coord;
            for ($i = 0; $i < $rotation; $i++) {
                [$r, $c] = [$c, $n - 1 - $r];
            }
            if ($mirror) {
                $c = $n - 1 - $c;
            }

            return [$r, $c];
        };

        $board = [
            'pairs' => array_map(static fn (array $p): array => [
                'color' => $colorMap[$p['color']],
                'start' => $transform($p['start']),
                'end' => $transform($p['end']),
            ], $base['board_config']['pairs']),
            'walls' => array_map($transform, $base['board_config']['walls']),
            'bridges' => array_map($transform, $base['board_config']['bridges']),
        ];

        $solution = [];
        foreach ($base['verified_solution'] as $c => $path) {
            $solution[$colorMap[$c]] = array_map($transform, $path);
        }

        $check = $this->verifier->verify($n, $board, $solution);

        return [
            'stage' => $stage,
            'grid_size' => $n,
            'difficulty' => $base['difficulty'],
            'board_config' => $board,
            'verified_solution' => $check['normalized_paths'],
            'optimal_coverage' => $check['metrics']['coverage_pct'],
            'verified_hash' => (string) $check['verified_hash'],
            'generation_ms' => round((microtime(true) - $started) * 1000, 2),
        ];
    }

    private function key(int $r, int $c): string
    {
        return $r.','.$c;
    }
}
