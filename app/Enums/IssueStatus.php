<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum IssueStatus: string implements HasColor, HasLabel
{
    case Unresolved = 'unresolved';
    case Resolved = 'resolved';
    case Ignored = 'ignored';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unresolved => 'Unresolved',
            self::Resolved => 'Resolved',
            self::Ignored => 'Ignored',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unresolved => 'danger',
            self::Resolved => 'success',
            self::Ignored => 'gray',
        };
    }
}
