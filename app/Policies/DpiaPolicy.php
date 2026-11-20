<?php

namespace App\Policies;

use App\Models\Dpia;
use App\Models\User;
use App\Support\Permissions;

class DpiaPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->create($user) || $user->can(Permissions::REVIEW_DPIAS);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && $user->can(Permissions::MANAGE_DPIAS));
    }

    public function view(User $user, Dpia $dpia): bool
    {
        return $this->scope($user, $dpia) && $this->viewAny($user);
    }

    public function update(User $user, Dpia $dpia): bool
    {
        return $this->scope($user, $dpia) && $this->create($user);
    }

    public function delete(User $user, Dpia $dpia): bool
    {
        return $this->update($user, $dpia) && in_array($dpia->status, ['screening', 'not_required', 'draft'], true);
    }

    public function review(User $user, Dpia $dpia): bool
    {
        return $this->scope($user, $dpia) && ($user->isSuperAdmin() || $user->can(Permissions::REVIEW_DPIAS));
    }

    private function scope(User $user, Dpia $dpia): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && (int) $user->tenant_id === (int) $dpia->tenant_id);
    }
}
