<?php

namespace App\Policies;

use App\Models\Dp1Application;
use App\Models\User;
use App\Support\Permissions;

class Dp1ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->create($user) || $user->can(Permissions::REVIEW_DP1_APPLICATIONS);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && $user->can(Permissions::MANAGE_DP1_APPLICATIONS));
    }

    public function view(User $user, Dp1Application $application): bool
    {
        return $this->scope($user, $application) && $this->viewAny($user);
    }

    public function update(User $user, Dp1Application $application): bool
    {
        return $this->scope($user, $application) && $this->create($user);
    }

    public function review(User $user, Dp1Application $application): bool
    {
        return $this->scope($user, $application) && ($user->isSuperAdmin() || $user->can(Permissions::REVIEW_DP1_APPLICATIONS));
    }

    private function scope(User $user, Dp1Application $application): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && (int) $user->tenant_id === (int) $application->tenant_id);
    }
}
