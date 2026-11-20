<?php

namespace App\Policies;

use App\Models\PotrazAssessment;
use App\Models\User;
use App\Support\Permissions;

class PotrazAssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can(Permissions::MANAGE_POTRAZ_ASSESSMENTS);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && $user->can(Permissions::MANAGE_POTRAZ_ASSESSMENTS));
    }

    public function view(User $user, PotrazAssessment $assessment): bool
    {
        return $this->scope($user, $assessment) && $this->viewAny($user);
    }

    public function update(User $user, PotrazAssessment $assessment): bool
    {
        return $this->scope($user, $assessment) && $this->viewAny($user);
    }

    public function delete(User $user, PotrazAssessment $assessment): bool
    {
        return $this->update($user, $assessment) && $assessment->status === 'draft';
    }

    private function scope(User $user, PotrazAssessment $assessment): bool
    {
        return $user->isSuperAdmin() || ($user->tenant_id && (int) $user->tenant_id === (int) $assessment->tenant_id);
    }
}
