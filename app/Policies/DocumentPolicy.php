<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
use App\Policies\Concerns\HandlesPlatformAuthorization;
use App\Support\Permissions;

class DocumentPolicy
{
    use HandlesPlatformAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can(Permissions::MANAGE_DOCUMENTS);
    }

    public function view(User $user, Document $document): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permissions::MANAGE_DOCUMENTS);
    }

    public function update(User $user, Document $document): bool
    {
        return $user->can(Permissions::MANAGE_DOCUMENTS);
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->can(Permissions::MANAGE_DOCUMENTS);
    }
}
