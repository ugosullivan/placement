<?php

namespace App\Filament\Resources\HourLogs;

use App\Filament\Resources\HourLogs\Pages\ManageHourLogs;
use App\Models\HourLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * One row per finished placement week, pre-filled with the contracted hours.
 * Only edit a week that was different (holiday, sickness, overtime).
 */
class HourLogResource extends Resource
{
    protected static ?string $model = HourLog::class;

    protected static ?string $modelLabel = 'week';

    protected static ?string $navigationLabel = 'Hours';

    protected static ?string $slug = 'hours';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'On placement';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        $min = config('placement.rules.min_weekly_hours');

        return $table
            ->columns([
                TextColumn::make('week_start')->label('Week of')->date('D j M Y')->sortable(),
                TextInputColumn::make('hours')
                    ->type('number')
                    ->step(0.5)
                    ->rules(['required', 'numeric', 'min:0', 'max:80'])
                    ->afterStateUpdated(fn (HourLog $record) => $record->update(['is_estimate' => false])),
                IconColumn::make('ok')->label('30+')
                    ->state(fn (HourLog $record) => ! $record->isShort())
                    ->boolean(),
                IconColumn::make('is_estimate')->label('Assumed')->boolean()
                    ->trueIcon(Heroicon::OutlinedQuestionMarkCircle)->falseIcon(Heroicon::OutlinedCheckCircle)
                    ->trueColor('gray')->falseColor('success')
                    ->tooltip(fn (HourLog $record) => $record->is_estimate ? 'Contracted hours, not edited' : 'Edited by you'),
                TextInputColumn::make('note')->placeholder('Holiday, sick, overtime…'),
            ])
            ->defaultSort('week_start', 'desc')
            ->paginated(false)
            ->recordClasses(fn (HourLog $record) => $record->hours < $min ? 'bg-danger-50' : null)
            ->emptyStateHeading('No weeks yet')
            ->emptyStateDescription('Each finished week appears here on its own once a placement has an offer and a start date.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageHourLogs::route('/')];
    }
}
