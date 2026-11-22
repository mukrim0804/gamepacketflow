<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Level extends Model
{
    protected $fillable = [
        'share_code',
        'title',
        'author_name',
        'category',
        'difficulty',
        'sort_order',
        'grid_size',
        'board_config',
        'verified_solution',
        'optimal_coverage',
        'attempts_count',
        'clears_count',
        'best_time_ms',
        'daily_date',
        'is_published',
    ];

    protected $hidden = [
        'verified_solution',
    ];

    protected function casts(): array
    {
        return [
            'grid_size' => 'integer',
            'sort_order' => 'integer',
            'board_config' => 'array',
            'verified_solution' => 'array',
            'optimal_coverage' => 'integer',
            'attempts_count' => 'integer',
            'clears_count' => 'integer',
            'best_time_ms' => 'integer',
            'daily_date' => 'date:Y-m-d',
            'is_published' => 'boolean',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(LevelRun::class);
    }

    public function getClearRateAttribute(): float
    {
        if ($this->attempts_count <= 0) {
            return 0.0;
        }

        return round(($this->clears_count / $this->attempts_count) * 100, 1);
    }

    public function toPublicSummary(): array
    {
        $board = $this->board_config ?? [];

        return [
            'id' => $this->id,
            'share_code' => $this->share_code,
            'title' => $this->title,
            'author_name' => $this->author_name,
            'category' => $this->category,
            'difficulty' => $this->difficulty,
            'sort_order' => $this->sort_order,
            'grid_size' => $this->grid_size,
            'pairs_count' => count($board['pairs'] ?? []),
            'walls_count' => count($board['walls'] ?? []),
            'bridges_count' => count($board['bridges'] ?? []),
            'optimal_coverage' => $this->optimal_coverage,
            'attempts_count' => $this->attempts_count,
            'clears_count' => $this->clears_count,
            'clear_rate' => $this->clear_rate,
            'best_time_ms' => $this->best_time_ms,
            'daily_date' => $this->daily_date?->format('Y-m-d'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function toPlayablePayload(): array
    {
        return array_merge($this->toPublicSummary(), [
            'board_config' => $this->board_config,
        ]);
    }
}
