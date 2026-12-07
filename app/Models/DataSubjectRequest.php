<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasRegisterActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DataSubjectRequest extends Model
{
    use BelongsToTenant;
    use HasRegisterActivity;
    use SoftDeletes;

    public const STATUSES = ['received', 'in_progress', 'completed', 'refused', 'withdrawn'];

    public const OPEN_STATUSES = ['received', 'in_progress'];

    public const EDITABLE_STATUSES = self::OPEN_STATUSES;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'received_at' => 'date',
            'due_at' => 'date',
            'on_behalf_of_someone' => 'boolean',
            'identity_verified_at' => 'datetime',
            'responded_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function overdue(): bool
    {
        return $this->isOpen() && $this->due_at->endOfDay()->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }
}
