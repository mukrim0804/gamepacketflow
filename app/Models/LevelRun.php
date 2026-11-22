<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LevelRun extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'level_id',
        'player_name',
        'duration_ms',
        'moves_count',
        'coverage_pct',
        'stars',
        'score',
        'submitted_paths',
        'verified_hash',
        'ip_hash',
        'created_at',
    ];

    protected $hidden = [
        'ip_hash',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'moves_count' => 'integer',
            'coverage_pct' => 'integer',
            'stars' => 'integer',
            'score' => 'integer',
            'submitted_paths' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function toLeaderboardEntry(int $rank = 0): array
    {
        return [
            'id' => $this->id,
            'rank' => $rank,
            'player_name' => $this->player_name,
            'duration_ms' => $this->duration_ms,
            'moves_count' => $this->moves_count,
            'coverage_pct' => $this->coverage_pct,
            'stars' => $this->stars,
            'score' => $this->score,
            'verified_hash' => $this->verified_hash,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
