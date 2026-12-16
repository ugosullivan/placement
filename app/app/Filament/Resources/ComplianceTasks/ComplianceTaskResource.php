<?php

namespace App\Filament\Resources\ComplianceTasks;

use App\Enums\TaskKind;
use App\Filament\Resources\ComplianceTasks\Pages\ManageComplianceTasks;
use App\Models\ComplianceTask;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/** BU paperwork, generated from the placement's dates once there is an offer. */
class ComplianceTaskResource extends Resource
{
    protected static ?string $model = ComplianceTask::class;

    protected static ?string $modelLabel = 'BU task';

    protected static ?string $navigationLabel = 'BU tasks';

    protected static ?string $slug = 'bu-tasks';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'On placement';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        $due = ComplianceTask::query()->pending()->where('due_at', '<=', now()->addDays(7))->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return ComplianceTask::query()->pending()->where('due_at', '<', now())->exists() ? 'danger' : 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('detail')->rows(3)->columnSpanFull(),
            DateTimePicker::make('due_at')->label('Due')->required()->seconds(false),
            DateTimePicker::make('done_at')->label('Done')->seconds(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('due_at')->label('Due')->dateTime('D j M Y, H:i')->sortable()
                    ->description(fn (ComplianceTask $record) => $record->done_at ? null : $record->due_at->diffForHumans())
                    ->color(fn (ComplianceTask $record) => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('kind')->badge(),
                TextColumn::make('title')->searchable()->wrap()->description(fn (ComplianceTask $record) => $record->detail),
                TextColumn::make('done_at')->label('Done')->date('j M')->placeholder('—'),
            ])
            ->defaultSort('due_at')
            ->filters([
                TernaryFilter::make('done')
                    ->label('Done')
                    ->placeholder('All')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('done_at'),
                        false: fn (Builder $query) => $query->whereNull('done_at'),
                    ),
                SelectFilter::make('kind')->options(TaskKind::class)->multiple(),
            ])
            ->recordActions([
                Action::make('done')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (ComplianceTask $record) => $record->done_at === null)
                    ->action(fn (ComplianceTask $record) => $record->update(['done_at' => now()])),
                Action::make('undo')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('gray')
                    ->visible(fn (ComplianceTask $record) => $record->done_at !== null)
                    ->action(fn (ComplianceTask $record) => $record->update(['done_at' => null])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('done')->label('Mark done')->icon(Heroicon::OutlinedCheck)
                        ->action(fn (Collection $records) => ComplianceTask::whereKey($records->modelKeys())->update(['done_at' => now()]))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateHeading('No BU tasks yet')
            ->emptyStateDescription('They are created when a placement reaches Offer: approval, ILOs, monthly visa forms, the manager form and the coursework deadline.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageComplianceTasks::route('/')];
    }
}
