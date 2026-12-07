<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasRegisterActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProcessingActivity extends Model
{
    use BelongsToTenant;
    use HasRegisterActivity;
    use SoftDeletes;

    public const STATUSES = ['draft', 'active', 'retired'];

    public const EDITABLE_STATUSES = ['draft', 'active'];

    /** Fields that must be filled before an activity can go on the active register. */
    public const REQUIRED_FOR_ACTIVE = ['purpose', 'lawful_bases', 'subject_categories', 'data_categories', 'retention_period'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lawful_bases' => 'array',
            'subject_categories' => 'array',
            'data_categories' => 'array',
            'special_categories' => 'array',
            'cross_border_transfer' => 'boolean',
            'last_reviewed_at' => 'date',
            'next_review_at' => 'date',
            'last_reminded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function dpia(): BelongsTo
    {
        return $this->belongsTo(Dpia::class);
    }

    public function reviewOverdue(): bool
    {
        return $this->status === 'active' && $this->next_review_at !== null && $this->next_review_at->endOfDay()->isPast();
    }

    /** Required fields still empty, keyed by field so the form can show them. */
    public function missingForActive(): array
    {
        $labels = [
            'purpose' => 'Describe the purpose of the processing.',
            'lawful_bases' => 'Choose at least one lawful basis.',
            'subject_categories' => 'Choose at least one category of data subject.',
            'data_categories' => 'Choose at least one category of personal data.',
            'retention_period' => 'Say how long the data is kept.',
        ];

        return collect(self::REQUIRED_FOR_ACTIVE)
            ->filter(fn (string $field) => blank($this->{$field}))
            ->mapWithKeys(fn (string $field) => [$field => $labels[$field]])
            ->all();
    }
}
