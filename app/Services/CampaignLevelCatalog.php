<?php

namespace App\Services;

class CampaignLevelCatalog
{
    /**
     * 12 hand-crafted Campaign levels progressing from 5x5 Easy to 8x8 Hard with Walls & Bridges.
     * Every level includes a verified 100%-coverage solution validated by PHPUnit.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function campaignLevels(): array
    {
        return [
            // 1. 5x5 Easy — Pure routing basics
            [
                'share_code' => 'PF-C001',
                'title' => 'First Handshake',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'easy',
                'sort_order' => 1,
                'grid_size' => 5,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [3, 2]],
                        ['color' => 'amber', 'start' => [0, 3], 'end' => [4, 4]],
                        ['color' => 'rose', 'start' => [1, 1], 'end' => [4, 0]],
                        ['color' => 'emerald', 'start' => [2, 1], 'end' => [1, 3]],
                    ],
                    'walls' => [],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [0, 1], [0, 2], [1, 2], [2, 2], [3, 2]],
                    'amber' => [[0, 3], [0, 4], [1, 4], [2, 4], [3, 4], [4, 4]],
                    'rose' => [[1, 1], [1, 0], [2, 0], [3, 0], [4, 0]],
                    'emerald' => [[2, 1], [3, 1], [4, 1], [4, 2], [4, 3], [3, 3], [2, 3], [1, 3]],
                ],
            ],

            // 2. 5x5 Easy — Perimeter spiral
            [
                'share_code' => 'PF-C002',
                'title' => 'Spiral Router',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'easy',
                'sort_order' => 2,
                'grid_size' => 5,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [4, 3]],
                        ['color' => 'amber', 'start' => [3, 0], 'end' => [2, 2]],
                        ['color' => 'rose', 'start' => [1, 3], 'end' => [4, 2]],
                        ['color' => 'emerald', 'start' => [2, 1], 'end' => [4, 0]],
                    ],
                    'walls' => [],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [0, 1], [0, 2], [0, 3], [0, 4], [1, 4], [2, 4], [3, 4], [4, 4], [4, 3]],
                    'amber' => [[3, 0], [2, 0], [1, 0], [1, 1], [1, 2], [2, 2]],
                    'rose' => [[1, 3], [2, 3], [3, 3], [3, 2], [4, 2]],
                    'emerald' => [[2, 1], [3, 1], [4, 1], [4, 0]],
                ],
            ],

            // 3. 5x5 Easy — Introducing Firewall Walls
            [
                'share_code' => 'PF-C003',
                'title' => 'Firewall Bypass',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'easy',
                'sort_order' => 3,
                'grid_size' => 5,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [1, 0], 'end' => [0, 3]],
                        ['color' => 'amber', 'start' => [2, 2], 'end' => [0, 4]],
                        ['color' => 'rose', 'start' => [1, 1], 'end' => [4, 0]],
                        ['color' => 'violet', 'start' => [3, 1], 'end' => [3, 3]],
                        ['color' => 'emerald', 'start' => [2, 4], 'end' => [4, 4]],
                    ],
                    'walls' => [[1, 2], [3, 2]],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[1, 0], [0, 0], [0, 1], [0, 2], [0, 3]],
                    'amber' => [[2, 2], [2, 3], [1, 3], [1, 4], [0, 4]],
                    'rose' => [[1, 1], [2, 1], [2, 0], [3, 0], [4, 0]],
                    'violet' => [[3, 1], [4, 1], [4, 2], [4, 3], [3, 3]],
                    'emerald' => [[2, 4], [3, 4], [4, 4]],
                ],
            ],

            // 4. 5x5 Easy — Introducing Perpendicular Bridge
            [
                'share_code' => 'PF-C004',
                'title' => 'First Bridge',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'easy',
                'sort_order' => 4,
                'grid_size' => 5,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [1, 4]],
                        ['color' => 'amber', 'start' => [1, 1], 'end' => [4, 2]],
                        ['color' => 'rose', 'start' => [1, 3], 'end' => [0, 4]],
                        ['color' => 'emerald', 'start' => [3, 1], 'end' => [4, 1]],
                        ['color' => 'violet', 'start' => [3, 3], 'end' => [4, 3]],
                    ],
                    'walls' => [],
                    'bridges' => [[2, 2]],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [1, 0], [2, 0], [2, 1], [2, 2], [2, 3], [2, 4], [1, 4]],
                    'amber' => [[1, 1], [0, 1], [0, 2], [1, 2], [2, 2], [3, 2], [4, 2]],
                    'rose' => [[1, 3], [0, 3], [0, 4]],
                    'emerald' => [[3, 1], [3, 0], [4, 0], [4, 1]],
                    'violet' => [[3, 3], [3, 4], [4, 4], [4, 3]],
                ],
            ],

            // 5. 6x6 Easy — Expanded grid routing
            [
                'share_code' => 'PF-C005',
                'title' => 'Subnet Mesh',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'easy',
                'sort_order' => 5,
                'grid_size' => 6,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [3, 0], 'end' => [2, 2]],
                        ['color' => 'amber', 'start' => [3, 3], 'end' => [4, 5]],
                        ['color' => 'rose', 'start' => [1, 1], 'end' => [5, 3]],
                        ['color' => 'emerald', 'start' => [1, 4], 'end' => [5, 5]],
                        ['color' => 'violet', 'start' => [4, 1], 'end' => [5, 2]],
                    ],
                    'walls' => [],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[3, 0], [2, 0], [1, 0], [0, 0], [0, 1], [0, 2], [1, 2], [2, 2]],
                    'amber' => [[3, 3], [2, 3], [1, 3], [0, 3], [0, 4], [0, 5], [1, 5], [2, 5], [3, 5], [4, 5]],
                    'rose' => [[1, 1], [2, 1], [3, 1], [3, 2], [4, 2], [4, 3], [5, 3]],
                    'emerald' => [[1, 4], [2, 4], [3, 4], [4, 4], [5, 4], [5, 5]],
                    'violet' => [[4, 1], [4, 0], [5, 0], [5, 1], [5, 2]],
                ],
            ],

            // 6. 6x6 Medium — Three staggered firewalls
            [
                'share_code' => 'PF-C006',
                'title' => 'DMZ Corridor',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'medium',
                'sort_order' => 6,
                'grid_size' => 6,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [3, 0], 'end' => [2, 3]],
                        ['color' => 'amber', 'start' => [1, 4], 'end' => [4, 4]],
                        ['color' => 'rose', 'start' => [1, 1], 'end' => [3, 2]],
                        ['color' => 'emerald', 'start' => [3, 4], 'end' => [5, 5]],
                        ['color' => 'violet', 'start' => [3, 1], 'end' => [5, 2]],
                    ],
                    'walls' => [[1, 2], [2, 4], [4, 2]],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[3, 0], [2, 0], [1, 0], [0, 0], [0, 1], [0, 2], [0, 3], [1, 3], [2, 3]],
                    'amber' => [[1, 4], [0, 4], [0, 5], [1, 5], [2, 5], [3, 5], [4, 5], [4, 4]],
                    'rose' => [[1, 1], [2, 1], [2, 2], [3, 2]],
                    'emerald' => [[3, 4], [3, 3], [4, 3], [5, 3], [5, 4], [5, 5]],
                    'violet' => [[3, 1], [4, 1], [4, 0], [5, 0], [5, 1], [5, 2]],
                ],
            ],

            // 7. 6x6 Medium — Dual bridges with chained crossing
            [
                'share_code' => 'PF-C007',
                'title' => 'Twin Overpass',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'medium',
                'sort_order' => 7,
                'grid_size' => 6,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [1, 4]],
                        ['color' => 'amber', 'start' => [1, 1], 'end' => [4, 5]],
                        ['color' => 'rose', 'start' => [0, 3], 'end' => [5, 5]],
                        ['color' => 'emerald', 'start' => [3, 0], 'end' => [5, 3]],
                        ['color' => 'violet', 'start' => [3, 1], 'end' => [4, 3]],
                    ],
                    'walls' => [],
                    'bridges' => [[2, 2], [3, 4]],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [1, 0], [2, 0], [2, 1], [2, 2], [2, 3], [1, 3], [1, 4]],
                    'amber' => [[1, 1], [0, 1], [0, 2], [1, 2], [2, 2], [3, 2], [3, 3], [3, 4], [3, 5], [4, 5]],
                    'rose' => [[0, 3], [0, 4], [0, 5], [1, 5], [2, 5], [2, 4], [3, 4], [4, 4], [5, 4], [5, 5]],
                    'emerald' => [[3, 0], [4, 0], [5, 0], [5, 1], [5, 2], [5, 3]],
                    'violet' => [[3, 1], [4, 1], [4, 2], [4, 3]],
                ],
            ],

            // 8. 6x6 Medium — Combined Walls + Bridge
            [
                'share_code' => 'PF-C008',
                'title' => 'Bastion Gate',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'medium',
                'sort_order' => 8,
                'grid_size' => 6,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [1, 2], 'end' => [0, 4]],
                        ['color' => 'amber', 'start' => [0, 2], 'end' => [5, 3]],
                        ['color' => 'rose', 'start' => [0, 1], 'end' => [5, 1]],
                        ['color' => 'violet', 'start' => [3, 1], 'end' => [5, 2]],
                        ['color' => 'emerald', 'start' => [3, 4], 'end' => [5, 5]],
                    ],
                    'walls' => [[1, 4], [4, 1]],
                    'bridges' => [[2, 3]],
                ],
                'verified_solution' => [
                    'cyan' => [[1, 2], [1, 1], [2, 1], [2, 2], [2, 3], [2, 4], [2, 5], [1, 5], [0, 5], [0, 4]],
                    'amber' => [[0, 2], [0, 3], [1, 3], [2, 3], [3, 3], [4, 3], [5, 3]],
                    'rose' => [[0, 1], [0, 0], [1, 0], [2, 0], [3, 0], [4, 0], [5, 0], [5, 1]],
                    'violet' => [[3, 1], [3, 2], [4, 2], [5, 2]],
                    'emerald' => [[3, 4], [3, 5], [4, 5], [4, 4], [5, 4], [5, 5]],
                ],
            ],

            // 9. 7x7 Medium — Central bridge with vertical guard walls
            [
                'share_code' => 'PF-C009',
                'title' => 'Core Backbone',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'medium',
                'sort_order' => 9,
                'grid_size' => 7,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [2, 0], 'end' => [4, 6]],
                        ['color' => 'amber', 'start' => [1, 2], 'end' => [6, 4]],
                        ['color' => 'rose', 'start' => [2, 1], 'end' => [0, 6]],
                        ['color' => 'emerald', 'start' => [2, 4], 'end' => [2, 5]],
                        ['color' => 'violet', 'start' => [4, 2], 'end' => [6, 1]],
                        ['color' => 'orange', 'start' => [5, 1], 'end' => [6, 3]],
                        ['color' => 'sky', 'start' => [4, 5], 'end' => [6, 5]],
                    ],
                    'walls' => [[1, 3], [5, 3]],
                    'bridges' => [[3, 3]],
                ],
                'verified_solution' => [
                    'cyan' => [[2, 0], [3, 0], [3, 1], [3, 2], [3, 3], [3, 4], [3, 5], [3, 6], [4, 6]],
                    'amber' => [[1, 2], [2, 2], [2, 3], [3, 3], [4, 3], [4, 4], [5, 4], [6, 4]],
                    'rose' => [[2, 1], [1, 1], [1, 0], [0, 0], [0, 1], [0, 2], [0, 3], [0, 4], [0, 5], [0, 6]],
                    'emerald' => [[2, 4], [1, 4], [1, 5], [1, 6], [2, 6], [2, 5]],
                    'violet' => [[4, 2], [4, 1], [4, 0], [5, 0], [6, 0], [6, 1]],
                    'orange' => [[5, 1], [5, 2], [6, 2], [6, 3]],
                    'sky' => [[4, 5], [5, 5], [5, 6], [6, 6], [6, 5]],
                ],
            ],

            // 10. 7x7 Hard — Symmetric dual bridges & walls
            [
                'share_code' => 'PF-C010',
                'title' => 'Crossbar Switch',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'hard',
                'sort_order' => 10,
                'grid_size' => 7,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [0, 6]],
                        ['color' => 'amber', 'start' => [1, 1], 'end' => [4, 0]],
                        ['color' => 'emerald', 'start' => [1, 4], 'end' => [6, 4]],
                        ['color' => 'rose', 'start' => [3, 3], 'end' => [3, 6]],
                        ['color' => 'violet', 'start' => [4, 1], 'end' => [6, 1]],
                        ['color' => 'orange', 'start' => [5, 2], 'end' => [6, 2]],
                        ['color' => 'sky', 'start' => [5, 5], 'end' => [6, 5]],
                    ],
                    'walls' => [[2, 4], [4, 2]],
                    'bridges' => [[2, 2], [4, 4]],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [1, 0], [2, 0], [2, 1], [2, 2], [2, 3], [1, 3], [0, 3], [0, 4], [0, 5], [0, 6]],
                    'amber' => [[1, 1], [0, 1], [0, 2], [1, 2], [2, 2], [3, 2], [3, 1], [3, 0], [4, 0]],
                    'emerald' => [[1, 4], [1, 5], [1, 6], [2, 6], [2, 5], [3, 5], [3, 4], [4, 4], [5, 4], [6, 4]],
                    'rose' => [[3, 3], [4, 3], [4, 4], [4, 5], [4, 6], [3, 6]],
                    'violet' => [[4, 1], [5, 1], [5, 0], [6, 0], [6, 1]],
                    'orange' => [[5, 2], [5, 3], [6, 3], [6, 2]],
                    'sky' => [[5, 5], [5, 6], [6, 6], [6, 5]],
                ],
            ],

            // 11. 8x8 Hard — High-density 8-color datacenter routing
            [
                'share_code' => 'PF-C011',
                'title' => 'Datacenter Matrix',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'hard',
                'sort_order' => 11,
                'grid_size' => 8,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [3, 1], 'end' => [0, 7]],
                        ['color' => 'amber', 'start' => [0, 3], 'end' => [4, 4]],
                        ['color' => 'emerald', 'start' => [4, 2], 'end' => [7, 5]],
                        ['color' => 'rose', 'start' => [5, 1], 'end' => [3, 7]],
                        ['color' => 'violet', 'start' => [1, 2], 'end' => [1, 1]],
                        ['color' => 'orange', 'start' => [2, 0], 'end' => [7, 2]],
                        ['color' => 'sky', 'start' => [0, 5], 'end' => [1, 5]],
                        ['color' => 'pink', 'start' => [6, 5], 'end' => [5, 7]],
                    ],
                    'walls' => [[1, 3], [3, 6], [4, 1], [6, 4]],
                    'bridges' => [[2, 4], [5, 3]],
                ],
                'verified_solution' => [
                    'cyan' => [[3, 1], [2, 1], [2, 2], [2, 3], [2, 4], [2, 5], [2, 6], [2, 7], [1, 7], [0, 7]],
                    'amber' => [[0, 3], [0, 4], [1, 4], [2, 4], [3, 4], [3, 5], [4, 5], [4, 4]],
                    'emerald' => [[4, 2], [3, 2], [3, 3], [4, 3], [5, 3], [6, 3], [7, 3], [7, 4], [7, 5]],
                    'rose' => [[5, 1], [5, 2], [5, 3], [5, 4], [5, 5], [5, 6], [4, 6], [4, 7], [3, 7]],
                    'violet' => [[1, 2], [0, 2], [0, 1], [0, 0], [1, 0], [1, 1]],
                    'orange' => [[2, 0], [3, 0], [4, 0], [5, 0], [6, 0], [7, 0], [7, 1], [6, 1], [6, 2], [7, 2]],
                    'sky' => [[0, 5], [0, 6], [1, 6], [1, 5]],
                    'pink' => [[6, 5], [6, 6], [7, 6], [7, 7], [6, 7], [5, 7]],
                ],
            ],

            // 12. 8x8 Hard — Finale: Quad-bridge pinwheel around 2x2 central core
            [
                'share_code' => 'PF-C012',
                'title' => 'Quantum Core',
                'author_name' => 'PacketFlow Team',
                'category' => 'campaign',
                'difficulty' => 'hard',
                'sort_order' => 12,
                'grid_size' => 8,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [1, 6]],
                        ['color' => 'amber', 'start' => [1, 1], 'end' => [7, 0]],
                        ['color' => 'rose', 'start' => [0, 7], 'end' => [7, 7]],
                        ['color' => 'emerald', 'start' => [6, 1], 'end' => [6, 6]],
                        ['color' => 'orange', 'start' => [1, 3], 'end' => [1, 4]],
                        ['color' => 'violet', 'start' => [3, 1], 'end' => [4, 1]],
                        ['color' => 'sky', 'start' => [3, 6], 'end' => [4, 6]],
                        ['color' => 'pink', 'start' => [6, 3], 'end' => [6, 4]],
                    ],
                    'walls' => [[3, 3], [3, 4], [4, 3], [4, 4]],
                    'bridges' => [[2, 2], [2, 5], [5, 2], [5, 5]],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [1, 0], [2, 0], [2, 1], [2, 2], [2, 3], [2, 4], [2, 5], [2, 6], [2, 7], [1, 7], [1, 6]],
                    'amber' => [[1, 1], [0, 1], [0, 2], [1, 2], [2, 2], [3, 2], [4, 2], [5, 2], [6, 2], [7, 2], [7, 1], [7, 0]],
                    'rose' => [[0, 7], [0, 6], [0, 5], [1, 5], [2, 5], [3, 5], [4, 5], [5, 5], [6, 5], [7, 5], [7, 6], [7, 7]],
                    'emerald' => [[6, 1], [6, 0], [5, 0], [5, 1], [5, 2], [5, 3], [5, 4], [5, 5], [5, 6], [5, 7], [6, 7], [6, 6]],
                    'orange' => [[1, 3], [0, 3], [0, 4], [1, 4]],
                    'violet' => [[3, 1], [3, 0], [4, 0], [4, 1]],
                    'sky' => [[3, 6], [3, 7], [4, 7], [4, 6]],
                    'pink' => [[6, 3], [7, 3], [7, 4], [6, 4]],
                ],
            ],
        ];
    }

    /**
     * Curated community starter levels so the Community tab is immediately rich and playable.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function communityStarterLevels(): array
    {
        return [
            [
                'share_code' => 'PF-M7K2',
                'title' => 'Micro Gateway',
                'author_name' => 'Mukrim',
                'category' => 'community',
                'difficulty' => 'medium',
                'sort_order' => 1,
                'grid_size' => 5,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 0], 'end' => [4, 4]],
                        ['color' => 'amber', 'start' => [0, 1], 'end' => [4, 3]],
                        ['color' => 'rose', 'start' => [0, 3], 'end' => [1, 3]],
                        ['color' => 'emerald', 'start' => [3, 1], 'end' => [4, 1]],
                    ],
                    'walls' => [[0, 2], [4, 2]],
                    'bridges' => [[2, 2]],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 0], [1, 0], [2, 0], [2, 1], [2, 2], [2, 3], [2, 4], [3, 4], [4, 4]],
                    'amber' => [[0, 1], [1, 1], [1, 2], [2, 2], [3, 2], [3, 3], [4, 3]],
                    'rose' => [[0, 3], [0, 4], [1, 4], [1, 3]],
                    'emerald' => [[3, 1], [3, 0], [4, 0], [4, 1]],
                ],
            ],
            [
                'share_code' => 'PF-R4N9',
                'title' => 'Ring Buffer',
                'author_name' => 'Alya Dev',
                'category' => 'community',
                'difficulty' => 'medium',
                'sort_order' => 2,
                'grid_size' => 6,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [0, 2], 'end' => [5, 0]],
                        ['color' => 'amber', 'start' => [1, 2], 'end' => [4, 2]],
                        ['color' => 'rose', 'start' => [0, 3], 'end' => [5, 5]],
                        ['color' => 'emerald', 'start' => [1, 3], 'end' => [4, 3]],
                    ],
                    'walls' => [[2, 2], [2, 3], [3, 2], [3, 3]],
                    'bridges' => [],
                ],
                'verified_solution' => [
                    'cyan' => [[0, 2], [0, 1], [0, 0], [1, 0], [2, 0], [3, 0], [4, 0], [5, 0]],
                    'amber' => [[1, 2], [1, 1], [2, 1], [3, 1], [4, 1], [5, 1], [5, 2], [4, 2]],
                    'rose' => [[0, 3], [0, 4], [0, 5], [1, 5], [2, 5], [3, 5], [4, 5], [5, 5]],
                    'emerald' => [[1, 3], [1, 4], [2, 4], [3, 4], [4, 4], [5, 4], [5, 3], [4, 3]],
                ],
            ],
            [
                'share_code' => 'PF-X9Q3',
                'title' => 'Dual Fiber Cross',
                'author_name' => 'Rizky Net',
                'category' => 'community',
                'difficulty' => 'hard',
                'sort_order' => 3,
                'grid_size' => 7,
                'optimal_coverage' => 100,
                'board_config' => [
                    'pairs' => [
                        ['color' => 'cyan', 'start' => [2, 0], 'end' => [4, 6]],
                        ['color' => 'amber', 'start' => [1, 3], 'end' => [5, 3]],
                        ['color' => 'rose', 'start' => [0, 4], 'end' => [6, 4]],
                        ['color' => 'emerald', 'start' => [1, 2], 'end' => [2, 1]],
                        ['color' => 'violet', 'start' => [4, 1], 'end' => [6, 2]],
                        ['color' => 'orange', 'start' => [2, 5], 'end' => [2, 6]],
                        ['color' => 'sky', 'start' => [4, 5], 'end' => [6, 5]],
                    ],
                    'walls' => [[0, 3], [6, 3]],
                    'bridges' => [[3, 2], [3, 4]],
                ],
                'verified_solution' => [
                    'cyan' => [[2, 0], [3, 0], [3, 1], [3, 2], [3, 3], [3, 4], [3, 5], [3, 6], [4, 6]],
                    'amber' => [[1, 3], [2, 3], [2, 2], [3, 2], [4, 2], [4, 3], [5, 3]],
                    'rose' => [[0, 4], [1, 4], [2, 4], [3, 4], [4, 4], [5, 4], [6, 4]],
                    'emerald' => [[1, 2], [0, 2], [0, 1], [0, 0], [1, 0], [1, 1], [2, 1]],
                    'violet' => [[4, 1], [4, 0], [5, 0], [6, 0], [6, 1], [5, 1], [5, 2], [6, 2]],
                    'orange' => [[2, 5], [1, 5], [0, 5], [0, 6], [1, 6], [2, 6]],
                    'sky' => [[4, 5], [5, 5], [5, 6], [6, 6], [6, 5]],
                ],
            ],
        ];
    }

    /**
     * Build a deterministic Daily Challenge level template for a given date by rotating
     * and transforming verified base blueprints (rotation/reflection preserves 100% validity).
     *
     * @return array<string, mixed>
     */
    public static function dailyTemplateForDate(string $dateYmd): array
    {
        $pool = array_values(array_filter(
            self::campaignLevels(),
            static fn (array $lvl): bool => $lvl['grid_size'] >= 6
        ));

        $seed = abs(crc32('packetflow-daily-'.$dateYmd));
        $base = $pool[$seed % count($pool)];
        $rotation = ($seed >> 3) % 4; // 0, 90, 180, 270 degrees
        $mirror = (bool) (($seed >> 5) & 1);

        $n = $base['grid_size'];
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

        $pairs = array_map(static fn (array $p): array => [
            'color' => $p['color'],
            'start' => $transform($p['start']),
            'end' => $transform($p['end']),
        ], $base['board_config']['pairs']);

        $walls = array_map($transform, $base['board_config']['walls']);
        $bridges = array_map($transform, $base['board_config']['bridges']);

        $solution = [];
        foreach ($base['verified_solution'] as $color => $path) {
            $solution[$color] = array_map($transform, $path);
        }

        $shortDate = str_replace('-', '', substr($dateYmd, 5)); // MMDD
        $titles = [
            'Daily Packet Sprint',
            'Midnight Relay',
            'Zero-Jitter Circuit',
            'Fiber Optic Pulse',
            'Latency Breaker',
            'Switchboard Rush',
            'Photon Cascade',
        ];

        return [
            'share_code' => 'PF-D'.$shortDate,
            'title' => $titles[$seed % count($titles)].' · '.$dateYmd,
            'author_name' => 'PacketFlow Daily',
            'category' => 'daily',
            'difficulty' => $base['difficulty'],
            'sort_order' => 0,
            'grid_size' => $n,
            'optimal_coverage' => $base['optimal_coverage'],
            'daily_date' => $dateYmd,
            'board_config' => [
                'pairs' => $pairs,
                'walls' => $walls,
                'bridges' => $bridges,
            ],
            'verified_solution' => $solution,
        ];
    }
}
