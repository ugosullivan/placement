<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TaskKind: string implements HasColor, HasLabel
{
    case Approval = 'approval';
    case Ilo = 'ilo';
    case Visa = 'visa';
    case Manager = 'manager';
    case Coursework = 'coursework';

    public function getLabel(): string
    {
        return match ($this) {
            self::Approval => 'BU approval',
            self::Ilo => 'ILO',
            self::Visa => 'Visa monitoring',
            self::Manager => 'Manager form',
            self::Coursework => 'Coursework',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Approval => 'danger',
            self::Ilo => 'info',
            self::Visa => 'warning',
            self::Manager => 'primary',
            self::Coursework => 'success',
        };
    }
}
