<?php

namespace App\Filament\Resources\JobListings\Pages;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Filament\Resources\JobListings\Widgets\ListingOverview;
use App\Filament\Resources\ManageSimpleRecords;
use App\Models\JobListing;
use App\Services\Jobs\ListingGrader;
use Filament\Actions\CreateAction;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageJobListings extends ManageSimpleRecords
{
    protected static string $resource = JobListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add role')
                ->after(fn (JobListing $record) => app(ListingGrader::class)->grade($record))
                ->successNotificationTitle(fn (JobListing $record): string => "Graded {$record->score} · BU: {$record->bu_flag->getLabel()}"
                    .($record->cv_match === null ? '' : " · CV match {$record->cv_match}%")),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [ListingOverview::class];
    }

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('To review')
                ->modifyQueryUsing(fn (Builder $query) => $query->open()->where('bu_flag', '!=', BuFlag::Unlikely->value)),
            'shortlisted' => Tab::make('Shortlisted')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ListingStatus::Shortlisted)),
            'unlikely' => Tab::make('Unlikely')
                ->modifyQueryUsing(fn (Builder $query) => $query->open()->where('bu_flag', BuFlag::Unlikely->value)),
            'all' => Tab::make('All')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('duplicate_of_id')),
        ];
    }
}
