<?php

namespace App\Filament\Resources\Placements\Pages;

use App\Filament\Resources\ManageSimpleRecords;
use App\Filament\Resources\Placements\PlacementResource;
use App\Models\Placement;
use Filament\Actions\CreateAction;

class ManagePlacements extends ManageSimpleRecords
{
    protected static string $resource = PlacementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->after(fn (Placement $record) => PlacementResource::cvSaved($record)),
        ];
    }
}
