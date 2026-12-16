<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Sections of the master CV, in the order they print. */
enum ProfileSection: string implements HasLabel
{
    case Education = 'education';
    case Experience = 'experience';
    case Project = 'project';
    case Skill = 'skill';
    case Certification = 'certification';

    public function getLabel(): string
    {
        return match ($this) {
            self::Education => 'Education',
            self::Experience => 'Experience',
            self::Project => 'Projects',
            self::Skill => 'Skills',
            self::Certification => 'Certifications',
        };
    }
}
