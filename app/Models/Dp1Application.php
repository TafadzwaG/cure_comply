<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dp1Application extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer', 'content_revision' => 'integer', 'reviewed_at' => 'datetime', 'submitted_at' => 'date'];
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Dp1Attachment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Dp1Event::class);
    }

    public function editable(): bool
    {
        return in_array($this->status, ['draft', 'changes_requested'], true);
    }
}
