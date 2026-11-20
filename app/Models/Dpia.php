<?php

namespace App\Models;

use App\Enums\DpiaRiskLevel;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Dpia extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const STATUSES = ['screening', 'not_required', 'draft', 'in_review', 'returned', 'approved'];

    public const EDITABLE_STATUSES = ['draft', 'returned'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'screening' => 'array',
            'data' => 'array',
            'inherent_risk_level' => DpiaRiskLevel::class,
            'residual_risk_level' => DpiaRiskLevel::class,
            'regulator_consultation' => 'boolean',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'next_review_at' => 'date',
            'revision' => 'integer',
            'version' => 'integer',
        ];
    }

    public function risks(): HasMany
    {
        return $this->hasMany(DpiaRisk::class)->orderBy('sort_order')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DpiaEvent::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DpiaAttachment::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function editable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function reviewOverdue(): bool
    {
        return $this->status === 'approved' && $this->next_review_at !== null && $this->next_review_at->isPast();
    }
}
