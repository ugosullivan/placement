<?php

namespace App\Filament\Resources\JobListings\Widgets;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Models\JobListing;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ListingOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Roles';

    protected function getStats(): array
    {
        $open = JobListing::query()->open()->count();
        $good = JobListing::query()->open()->goodFit()->count();
        $likely = JobListing::query()->open()->where('bu_flag', BuFlag::Likely)->count();
        $closing = JobListing::query()->open()->goodFit()->whereBetween('closing_on', [today(), today()->addDays(7)])->count();
        $shortlisted = JobListing::query()->where('status', ListingStatus::Shortlisted)->count();

        return [
            Stat::make('Roles to review', $open)->description("{$good} good fits")->color($good ? 'success' : 'gray'),
            Stat::make('Likely OK for BU', $likely)->description('Open roles')->color('info'),
            Stat::make('Closing soon', $closing)->description('Good fits closing in 7 days')->color($closing ? 'danger' : 'gray'),
            Stat::make('Shortlisted', $shortlisted)->description('Moved to Placements'),
        ];
    }
}
