<?php

namespace App\Policies;

use App\Support\Permissions;

class ProcessingActivityPolicy extends RegisterPolicy
{
    protected function permission(): string
    {
        return Permissions::MANAGE_PROCESSING_ACTIVITIES;
    }
}
