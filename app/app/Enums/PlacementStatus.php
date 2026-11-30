<?php

namespace App\Enums;

use Filament\Support\Colors\Color;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PlacementStatus: string implements HasColor, HasLabel
{
    case Saved = 'saved';
    case Applied = 'applied';
    case Assessment = 'assessment';
    case Interview = 'interview';
    case Offer = 'offer';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string|array
    {
        return match ($this) {
            self::Saved, self::Withdrawn => 'gray',
            self::Applied => 'info',
            self::Assessment => 'warning',
            self::Interview => Color::Violet,
            self::Offer => 'success',
            self::Rejected => 'danger',
        };
    }

    /** The next step in the pipeline, or null once the placement is closed. */
    public function next(): ?self
    {
        return match ($this) {
            self::Saved => self::Applied,
            self::Applied => self::Assessment,
            self::Assessment => self::Interview,
            self::Interview => self::Offer,
            default => null,
        };
    }

    /** @return list<self> Statuses that still need attention. */
    public static function active(): array
    {
        return [self::Saved, self::Applied, self::Assessment, self::Interview, self::Offer];
    }
}
