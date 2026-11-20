<?php

namespace App\Enums;

enum DocumentCategory: string
{
    case Act = 'act';
    case Regulation = 'regulation';
    case Form = 'form';
    case Guideline = 'guideline';
    case Template = 'template';
    case Report = 'report';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Act => 'Acts & Legislation',
            self::Regulation => 'Regulations',
            self::Form => 'Forms',
            self::Guideline => 'Guidelines',
            self::Template => 'Templates',
            self::Report => 'Reports & Research',
            self::Other => 'Other',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Act => 'Primary legislation governing cyber and data protection.',
            self::Regulation => 'Statutory instruments and subsidiary regulations.',
            self::Form => 'Official forms for registration, licensing, and notification.',
            self::Guideline => 'Regulator guidance and practical interpretation notes.',
            self::Template => 'Reusable starting points for policies and registers.',
            self::Report => 'Studies, baseline assessments, and published research.',
            self::Other => 'Supporting reference material.',
        };
    }

    public static function options(): array
    {
        return array_map(
            fn (self $category) => ['label' => $category->label(), 'value' => $category->value],
            self::cases(),
        );
    }
}
