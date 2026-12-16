<?php

namespace App\Filament\Resources\HourLogs\Pages;

use App\Filament\Resources\HourLogs\HourLogResource;
use App\Filament\Resources\HourLogs\Widgets\PlacementProgress;
use Filament\Resources\Pages\ManageRecords;

class ManageHourLogs extends ManageRecords
{
    protected static string $resource = HourLogResource::class;

    protected function getHeaderWidgets(): array
    {
        return [PlacementProgress::class];
    }
}
