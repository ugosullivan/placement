<?php

namespace App\Filament\Resources\JobListings;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Filament\Resources\JobListings\Pages\ManageJobListings;
use App\Filament\Resources\OwnCvUpload;
use App\Filament\Resources\Placements\PlacementResource;
use App\Models\JobListing;
use App\Services\Cv\CvBuilder;
use App\Services\Jobs\ListingGrader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;
use UnitEnum;

/**
 * Roles you found yourself. Paste the advert and the role is graded against
 * the BU rules and your CV; shortlist the ones worth applying for.
 */
class JobListingResource extends Resource
{
    protected static ?string $model = JobListing::class;

    protected static ?string $modelLabel = 'role';

    protected static ?string $navigationLabel = 'Roles';

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Find';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $count = JobListing::query()->open()->goodFit()->where('status', ListingStatus::New)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')->required()->maxLength(255),
                TextInput::make('company')->maxLength(255),
                TextInput::make('url')->label('Link to the advert')->url()->maxLength(2048)->columnSpanFull(),
                TextInput::make('location')->maxLength(255),
                DatePicker::make('closing_on')->label('Closes'),
                Textarea::make('description')
                    ->label('Job advert')
                    ->helperText('Paste the whole advert. It is saved with the role and graded against the BU rules and your CV.')
                    ->required()
                    ->maxLength(60000)
                    ->rows(14)
                    ->columnSpanFull(),
                OwnCvUpload::make(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('score')
                    ->sortable()
                    ->badge()
                    ->color(fn (int $state): string => match (true) {
                        $state >= 75 => 'success',
                        $state >= 60 => 'info',
                        $state >= 40 => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('cv_match')->label('CV match')->suffix('%')->sortable()->placeholder('—')
                    ->color(fn (?int $state) => $state === null ? 'gray' : ($state >= 70 ? 'success' : ($state >= 45 ? 'warning' : 'danger'))),
                TextColumn::make('bu_flag')->label('BU')->badge()->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->wrap()
                    ->weight(fn (JobListing $record) => $record->status === ListingStatus::New ? 'bold' : null)
                    ->description(fn (JobListing $record): ?string => collect($record->reasons ?? [])
                        ->where('points', '<', 0)->pluck('text')->first()),
                TextColumn::make('company')->searchable()->sortable(),
                TextColumn::make('location')->searchable()->toggleable(),
                TextColumn::make('closing_on')->label('Closes')->date('j M')->sortable()
                    ->color(fn (JobListing $record) => $record->closing_on?->lte(today()->addDays(7)) ? 'danger' : null),
                TextColumn::make('status')->badge()->toggleable(),
                TextColumn::make('first_seen_at')->label('Added')->since()->sortable(),
            ])
            ->defaultSort('score', 'desc')
            ->filters([
                SelectFilter::make('bu_flag')->label('BU flag')->options(BuFlag::class)->multiple(),
                Filter::make('min_score')
                    ->schema([TextInput::make('min_score')->label('Minimum score')->numeric()->default(40)])
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['min_score'] ?? null),
                        fn (Builder $query) => $query->where('score', '>=', (int) $data['min_score']),
                    ))
                    ->indicateUsing(fn (array $data) => filled($data['min_score'] ?? null) ? 'Score ≥ '.$data['min_score'] : null),
                Filter::make('closing_soon')
                    ->label('Closing in 7 days')
                    ->query(fn (Builder $query) => $query->whereBetween('closing_on', [today(), today()->addDays(7)])),
                SelectFilter::make('location')
                    ->options(fn () => collect(config('placement.preferred_locations'))->mapWithKeys(fn ($l) => [$l => ucfirst($l)])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $place) => $q->where('location', 'like', "%{$place}%"))),
            ])
            ->recordAction('details')
            ->recordActions([
                Action::make('details')
                    ->label('Details')
                    ->icon(Heroicon::OutlinedEye)
                    ->modalHeading(fn (JobListing $record) => $record->title)
                    ->modalDescription(fn (JobListing $record) => trim($record->company.' · '.$record->location, ' ·'))
                    ->modalContent(fn (JobListing $record) => view('filament.listing-details', ['listing' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->slideOver()
                    ->mountUsing(function (JobListing $record): void {
                        if ($record->status === ListingStatus::New) {
                            $record->update(['status' => ListingStatus::Seen]);
                        }
                    }),
                Action::make('open')
                    ->label('Advert')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (JobListing $record) => $record->url)
                    ->openUrlInNewTab()
                    ->visible(fn (JobListing $record) => filled($record->url)),
                Action::make('shortlist')
                    ->icon(Heroicon::OutlinedStar)
                    ->color('success')
                    ->visible(fn (JobListing $record) => $record->status !== ListingStatus::Shortlisted)
                    ->action(fn (JobListing $record) => static::shortlist($record)),
                Action::make('dismiss')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->visible(fn (JobListing $record) => in_array($record->status, ListingStatus::open(), true))
                    ->action(fn (JobListing $record) => $record->update(['status' => ListingStatus::Dismissed])),
                // Once shortlisted, the advert and CV are edited in Placements.
                EditAction::make()
                    ->visible(fn (JobListing $record) => $record->status !== ListingStatus::Shortlisted)
                    ->after(fn (JobListing $record) => app(ListingGrader::class)->grade($record)),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('shortlist')
                        ->icon(Heroicon::OutlinedStar)
                        ->action(fn (Collection $records) => $records->each(fn (JobListing $record) => static::shortlist($record, notify: false)))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('dismiss')
                        ->icon(Heroicon::OutlinedXMark)
                        ->action(fn (Collection $records) => JobListing::whereKey($records->modelKeys())->update(['status' => ListingStatus::Dismissed->value]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading('No roles yet')
            ->emptyStateDescription('Found a role you like? Click "Add role" and paste the advert to see how well it fits.');
    }

    /** Move a role into Placements with its own CV, or a tailored one if none was uploaded. */
    public static function shortlist(JobListing $listing, bool $notify = true): void
    {
        $placement = $listing->shortlist();

        try {
            app(CvBuilder::class)->generate($placement);
        } catch (Throwable $e) {
            report($e);
        }

        if ($notify) {
            Notification::make()
                ->title('Moved to Placements')
                ->body(match (true) {
                    $placement->hasOwnCv() => 'Your CV came with it, and a cover letter is drafted.',
                    filled($placement->cv_path) => 'Tailored CV and cover letter are ready.',
                    default => 'Upload a CV for this job there, or add your CV under CV profile to get a tailored one.',
                })
                ->success()
                ->actions([Action::make('view')->url(PlacementResource::getUrl())])
                ->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageJobListings::route('/')];
    }
}
