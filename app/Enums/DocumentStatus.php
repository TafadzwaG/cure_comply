<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }

    public static function options(): array
    {
        return array_map(
            fn (self $status) => ['label' => $status->label(), 'value' => $status->value],
            self::cases(),
        );
    }
}
