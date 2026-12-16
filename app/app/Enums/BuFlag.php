<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** How likely a role is to meet the BU placement rules. */
enum BuFlag: string implements HasColor, HasLabel
{
    case Likely = 'likely';
    case Check = 'check';
    case Unlikely = 'unlikely';

    public function getLabel(): string
    {
        return match ($this) {
            self::Likely => 'Likely OK',
            self::Check => 'Check',
            self::Unlikely => 'Unlikely',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Likely => 'success',
            self::Check => 'warning',
            self::Unlikely => 'danger',
        };
    }
}
