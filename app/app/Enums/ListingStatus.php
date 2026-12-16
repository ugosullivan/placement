<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ListingStatus: string implements HasColor, HasLabel
{
    case New = 'new';
    case Seen = 'seen';
    case Shortlisted = 'shortlisted';
    case Dismissed = 'dismissed';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Seen => 'gray',
            self::Shortlisted => 'success',
            self::Dismissed, self::Closed => 'danger',
        };
    }

    /** @return list<self> Still open and not yet decided on. */
    public static function open(): array
    {
        return [self::New, self::Seen];
    }
}
