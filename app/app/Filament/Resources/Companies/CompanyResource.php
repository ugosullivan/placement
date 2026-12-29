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
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Firms to write to even when they have not advertised a role. Added by hand;
 * "Target" marks the ones you want most, and the status tracks contact.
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
                Toggle::make('is_target')->label('Target firm')->columnSpanFull(),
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
                SelectColumn::make('status')->options(Company::STATUSES)->selectablePlaceholder(false),
                TextColumn::make('postcode')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_target')->label('Target firm'),
                SelectFilter::make('status')->options(Company::STATUSES)->multiple(),
                SelectFilter::make('locality')->label('Town')
                    ->options(fn () => Company::query()->whereNotNull('locality')->distinct()->orderBy('locality')->pluck('locality', 'locality')->all()),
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
            ->emptyStateDescription('Add firms you would like to work for, even if they are not advertising, and track who you have contacted.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCompanies::route('/')];
    }
}
