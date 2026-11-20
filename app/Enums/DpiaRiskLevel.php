<?php

namespace App\Enums;

/**
 * Risk bands for a likelihood (1-5) x severity (1-5) score.
 * 1-4 Low, 5-9 Medium, 10-16 High, 20-25 Critical (17-19 cannot occur on a 5x5 grid).
 */
enum DpiaRiskLevel: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score >= 17 => self::Critical,
            $score >= 10 => self::High,
            $score >= 5 => self::Medium,
            default => self::Low,
        };
    }

    /** @param  iterable<self|null>  $levels */
    public static function highest(iterable $levels): ?self
    {
        $highest = null;
        foreach ($levels as $level) {
            if ($level && (! $highest || $level->rank() > $highest->rank())) {
                $highest = $level;
            }
        }

        return $highest;
    }

    public function rank(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** High and Critical residual risks need an explicit acceptance before approval. */
    public function requiresAcceptance(): bool
    {
        return $this->rank() >= self::High->rank();
    }
}
