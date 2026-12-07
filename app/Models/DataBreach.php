<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasRegisterActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DataBreach extends Model
{
    use BelongsToTenant;
    use HasRegisterActivity;
    use SoftDeletes;

    public const STATUSES = ['open', 'contained', 'closed'];

    public const EDITABLE_STATUSES = ['open', 'contained'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'discovered_at' => 'datetime',
            'occurred_at' => 'datetime',
            'breach_types' => 'array',
            'data_categories' => 'array',
            'special_categories' => 'boolean',
            'individuals_affected' => 'integer',
            'regulator_notification_required' => 'boolean',
            'regulator_notified_at' => 'datetime',
            'subjects_notification_required' => 'boolean',
            'subjects_notified_at' => 'datetime',
            'contained_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    /** When the Data Protection Authority must have been notified by. */
    public function notificationDeadline(): CarbonInterface
    {
        return $this->discovered_at->copy()->addHours((int) config('privacy_registers.breaches.notification_hours'));
    }

    /** The regulator has not been told, and nobody has decided that they need not be. */
    public function notificationOutstanding(): bool
    {
        return $this->status !== 'closed'
            && $this->regulator_notified_at === null
            && $this->regulator_notification_required !== false;
    }

    public function notificationOverdue(): bool
    {
        return $this->notificationOutstanding() && $this->notificationDeadline()->isPast();
    }

    public function scopeNotificationOutstanding(Builder $query): Builder
    {
        return $query->where('status', '!=', 'closed')
            ->whereNull('regulator_notified_at')
            ->where(fn ($q) => $q->whereNull('regulator_notification_required')->orWhere('regulator_notification_required', true));
    }
}
