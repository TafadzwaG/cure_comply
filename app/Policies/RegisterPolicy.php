<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Tenant-scoped access for the privacy registers. Anyone holding the register's permission can
 * view and edit records in their own organisation; super admins can work across organisations.
 */
abstract class RegisterPolicy
{
    abstract protected function permission(): string;

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && $user->can($this->permission()));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->scope($user, $record) && $this->viewAny($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->update($user, $record);
    }

    private function scope(User $user, Model $record): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && (int) $user->tenant_id === (int) $record->tenant_id);
    }
}
