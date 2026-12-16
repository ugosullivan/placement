<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Resources\Companies\Pages\ManageCompanies;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Firms to watch. Companies House fills this weekly with local accounting
 * firms for speculative applications. Tick "Target" on a firm and its job
 * board is found and fetched every night.
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Find';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('website')->url()->maxLength(255),
                TextInput::make('locality')->label('Town')->maxLength(255),
                TextInput::make('postcode')->maxLength(12),
                Toggle::make('is_target')->label('Target firm')->helperText('Its Greenhouse, Lever or Ashby board is found and fetched every night.')->columnSpanFull(),
                Select::make('ats')->label('Job board')->options(Company::ATS)->helperText('Leave empty to detect it.'),
                TextInput::make('ats_slug')->label('Board slug')->helperText('e.g. "monzo" in boards.greenhouse.io/monzo'),
                Select::make('status')->options(Company::STATUSES)->default('new'),
                Textarea::make('notes')->rows(3)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->url(fn (Company $record) => $record->website)->openUrlInNewTab(),
                TextColumn::make('locality')->label('Town')->searchable()->sortable(),
                ToggleColumn::make('is_target')->label('Target'),
                TextColumn::make('ats')->label('Board')->badge()->color('gray')
                    ->description(fn (Company $record) => $record->ats_error)
                    ->formatStateUsing(fn (?string $state, Company $record) => $state ? Company::ATS[$state].' · '.$record->ats_slug : null),
                IconColumn::make('is_sponsor')->label('Sponsor')->boolean()->toggleable(),
                SelectColumn::make('status')->options(Company::STATUSES)->selectablePlaceholder(false),
                TextColumn::make('source')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('postcode')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_target')->label('Target firm'),
                SelectFilter::make('status')->options(Company::STATUSES)->multiple(),
                SelectFilter::make('locality')->label('Town')
                    ->options(fn () => Company::query()->whereNotNull('locality')->distinct()->orderBy('locality')->pluck('locality', 'locality')->all()),
                TernaryFilter::make('is_sponsor')->label('Licensed sponsor'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('target')->label('Mark as target')->icon(Heroicon::OutlinedStar)
                        ->action(fn (Collection $records) => Company::whereKey($records->modelKeys())->update(['is_target' => true]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateDescription('Filled weekly from Companies House once COMPANIES_HOUSE_API_KEY is set, or add firms by hand.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCompanies::route('/')];
    }
}
