<?php

namespace App\Policies;

use App\Support\Permissions;

class DataBreachPolicy extends RegisterPolicy
{
    protected function permission(): string
    {
        return Permissions::MANAGE_DATA_BREACHES;
    }
}
