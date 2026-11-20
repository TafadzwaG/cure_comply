<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PotrazAssessment extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const TYPES = ['voluntary' => 'Voluntary', 'routine' => 'Routine', 'ad_hoc' => 'Ad Hoc'];

    public const METHODS = ['onsite' => 'Onsite', 'offsite' => 'Offsite', 'virtual' => 'Virtual'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'findings' => 'array',
            'assessment_date' => 'date',
            'signed_on' => 'date',
            'completed_at' => 'datetime',
            'overall_score' => 'float',
            'version' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function editable(): bool
    {
        return $this->status === 'draft';
    }
}
