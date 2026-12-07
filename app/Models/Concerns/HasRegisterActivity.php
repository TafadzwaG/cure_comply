<?php

namespace App\Models\Concerns;

use App\Models\RegisterAttachment;
use App\Models\RegisterEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Shared by the breach register, data subject requests and the processing register:
 * an owner, an activity history and supporting files.
 */
trait HasRegisterActivity
{
    public function events(): MorphMany
    {
        return $this->morphMany(RegisterEvent::class, 'record');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(RegisterAttachment::class, 'record');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editable(): bool
    {
        return in_array($this->status, static::EDITABLE_STATUSES, true);
    }
}
