<?php

namespace App\Models;

use App\Enums\DpiaRiskLevel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DpiaRisk extends Model
{
    protected $guarded = ['id'];

    protected $appends = ['inherent_score', 'inherent_level', 'residual_score', 'residual_level'];

    protected function casts(): array
    {
        return [
            'likelihood' => 'integer',
            'severity' => 'integer',
            'residual_likelihood' => 'integer',
            'residual_severity' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function dpia(): BelongsTo
    {
        return $this->belongsTo(Dpia::class);
    }

    public function getInherentScoreAttribute(): int
    {
        return (int) $this->likelihood * (int) $this->severity;
    }

    public function getInherentLevelAttribute(): string
    {
        return DpiaRiskLevel::fromScore($this->inherent_score)->value;
    }

    public function getResidualScoreAttribute(): ?int
    {
        return $this->residual_likelihood && $this->residual_severity ? $this->residual_likelihood * $this->residual_severity : null;
    }

    /** Until residual ratings are entered, the inherent level still applies. */
    public function getResidualLevelAttribute(): string
    {
        return DpiaRiskLevel::fromScore($this->residual_score ?? $this->inherent_score)->value;
    }
}
