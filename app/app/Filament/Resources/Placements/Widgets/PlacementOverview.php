<?php

namespace App\Filament\Resources\Placements\Widgets;

use App\Models\Placement;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlacementOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Placements';

    protected function getStats(): array
    {
        return array_map(
            fn (array $stat): Stat => Stat::make($stat['label'], $stat['value'])
                ->description($stat['description'])
                ->color($stat['color']),
            Placement::stats(),
        );
    }
}
