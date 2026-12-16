<?php

namespace App\Filament\Resources\JobListings\Pages;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Filament\Resources\JobListings\Widgets\ListingOverview;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Artisan;

class ManageJobListings extends ManageRecords
{
    protected static string $resource = JobListingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fetch')
                ->label('Fetch now')
                ->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalDescription('Runs the nightly search now, in the background. New roles appear here in a minute or two.')
                ->action(function (): void {
                    // After the response, so a slow search never times out the page.
                    dispatch(function (): void {
                        set_time_limit(600);
                        Artisan::call('listings:fetch');
                    })->afterResponse();

                    Notification::make()->title('Fetching roles')->body('Refresh this page in a minute or two.')->success()->send();
                }),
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
