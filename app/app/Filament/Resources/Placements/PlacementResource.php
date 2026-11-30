<?php

namespace App\Filament\Resources\Placements;

use App\Enums\PlacementStatus;
use App\Filament\Resources\Placements\Pages\ManagePlacements;
use App\Models\Placement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PlacementResource extends Resource
{
    protected static ?string $model = Placement::class;

    protected static ?string $recordTitleAttribute = 'company';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('company')->required()->maxLength(255),
                TextInput::make('role')->required()->maxLength(255),
                Select::make('status')
                    ->options(PlacementStatus::class)
                    ->default(PlacementStatus::Saved)
                    ->required(),
                TextInput::make('location')->maxLength(255),
                TextInput::make('url')->label('URL')->url()->maxLength(2048)->columnSpanFull(),
                DatePicker::make('applied_on'),
                DatePicker::make('deadline_on')->label('Deadline'),
                DatePicker::make('follow_up_on')->label('Follow up on'),
                Textarea::make('notes')->rows(4)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company')->searchable()->sortable(),
                TextColumn::make('role')->searchable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('applied_on')->date()->sortable()->toggleable(),
                TextColumn::make('deadline_on')->label('Deadline')->date()->sortable(),
                TextColumn::make('follow_up_on')->label('Follow up')->date()->sortable(),
                TextColumn::make('location')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(PlacementStatus::class)->multiple(),
            ])
            ->recordActions([
                Action::make('advance')
                    ->label(fn (Placement $record): string => 'Move to '.$record->status->next()?->getLabel())
                    ->icon(Heroicon::OutlinedArrowRight)
                    ->visible(fn (Placement $record): bool => $record->status->next() !== null)
                    ->action(fn (Placement $record) => $record->advance()),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePlacements::route('/')];
    }
}
