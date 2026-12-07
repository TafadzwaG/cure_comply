<?php

namespace App\Policies;

use App\Support\Permissions;

class DataSubjectRequestPolicy extends RegisterPolicy
{
    protected function permission(): string
    {
        return Permissions::MANAGE_SUBJECT_REQUESTS;
    }
}
