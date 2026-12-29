<?php

namespace App\Filament\Resources\Placements;

use App\Enums\PlacementStatus;
use App\Filament\Resources\OwnCvUpload;
use App\Filament\Resources\Placements\Pages\ManagePlacements;
use App\Models\Placement;
use App\Services\Cv\CvBuilder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use UnitEnum;

class PlacementResource extends Resource
{
    protected static ?string $model = Placement::class;

    protected static ?string $recordTitleAttribute = 'company';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Apply';

    protected static ?int $navigationSort = 1;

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
                    ->required()
                    ->helperText('Applied sets the follow-up date; Offer sets up the BU tasks and hours log.'),
                TextInput::make('location')->maxLength(255),
                TextInput::make('url')->label('URL')->url()->maxLength(2048)->columnSpanFull(),
                DatePicker::make('applied_on'),
                DatePicker::make('deadline_on')->label('Deadline'),
                DatePicker::make('follow_up_on')->label('Follow up on')->helperText('Left empty, it is set '.Placement::FOLLOW_UP_DAYS.' days after applying.'),
                Textarea::make('notes')->rows(4)->columnSpanFull(),
                Section::make('Job advert and CV')
                    ->description('Paste the job description to keep it here. The keyword report compares your CV with it.')
                    ->collapsible()
                    ->columnSpanFull()
                    ->schema([
                        Textarea::make('description')->label('Job advert')->maxLength(60000)->rows(10),
                        OwnCvUpload::make(),
                    ]),
                Section::make('Cover letter')
                    ->description('Drafted with the CV. Finish the bracketed parts before sending.')
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull()
                    ->schema([Textarea::make('cover_letter')->hiddenLabel()->rows(16)]),
                Section::make('Placement dates')
                    ->description('Filled with defaults when the status becomes Offer. Change them to match the contract.')
                    ->collapsible()
                    ->collapsed()
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('start_on')->label('Starts'),
                        DatePicker::make('end_on')->label('Ends'),
                        TextInput::make('weekly_hours')->label('Contracted hours a week')->numeric()->minValue(0)->maxValue(80),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company')->searchable()->sortable(),
                TextColumn::make('role')->searchable()->wrap(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('listing.score')->label('Fit')->badge()->color('gray')->toggleable(),
                IconColumn::make('cv')->label('CV')->boolean()->state(fn (Placement $record) => filled($record->cvPath()))
                    ->tooltip(fn (Placement $record) => $record->hasOwnCv() ? $record->cv_file_name : null),
                TextColumn::make('keyword_report.coverage')->label('Keywords')->suffix('%')
                    ->color(fn ($state) => $state === null ? 'gray' : ($state >= 70 ? 'success' : ($state >= 45 ? 'warning' : 'danger')))
                    ->toggleable(),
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
                ActionGroup::make([
                    Action::make('downloadCv')
                        ->label('Download CV')
                        ->icon(Heroicon::OutlinedDocumentArrowDown)
                        ->visible(fn (Placement $record) => filled($record->cvPath()) && Storage::disk('local')->exists($record->cvPath()))
                        ->action(fn (Placement $record) => Storage::disk('local')->download(
                            $record->cvPath(),
                            $record->cvDownloadName(),
                        )),
                    Action::make('downloadLetter')
                        ->label('Download cover letter')
                        ->icon(Heroicon::OutlinedEnvelope)
                        ->visible(fn (Placement $record) => filled($record->cover_letter))
                        ->action(function (Placement $record) {
                            $pdf = app(CvBuilder::class)->coverLetterPdf($record);

                            return response()->streamDownload(
                                fn () => print ($pdf->output()),
                                Str::slug(config('placement.cv.name').' cover letter '.$record->company).'.pdf',
                            );
                        }),
                    Action::make('keywords')
                        ->label('Keyword report')
                        ->icon(Heroicon::OutlinedListBullet)
                        ->visible(fn (Placement $record) => filled($record->keyword_report))
                        ->modalHeading(fn (Placement $record) => 'Keywords: '.$record->company)
                        ->modalContent(fn (Placement $record) => view('filament.keyword-report', ['report' => $record->keyword_report]))
                        ->modalSubmitAction(false)
                        ->modalCancelActionLabel('Close'),
                    Action::make('generateCv')
                        ->label(fn (Placement $record) => match (true) {
                            $record->hasOwnCv() => 'Update keyword report',
                            filled($record->cv_path) => 'Rebuild CV',
                            default => 'Build CV',
                        })
                        ->icon(Heroicon::OutlinedSparkles)
                        ->requiresConfirmation(fn (Placement $record) => filled($record->cover_letter))
                        ->modalDescription(fn (Placement $record) => ($record->hasOwnCv()
                            ? 'Compares the CV you uploaded for this job with the advert again.'
                            : 'Rebuilds the CV and keyword report from the current CV profile and advert.')
                            .' The cover letter is kept unless you tick the box.')
                        ->schema(fn (Placement $record) => filled($record->cover_letter) ? [
                            \Filament\Forms\Components\Checkbox::make('rewrite')->label('Also redraft the cover letter'),
                        ] : [])
                        ->action(function (Placement $record, array $data): void {
                            app(CvBuilder::class)->generate($record, (bool) ($data['rewrite'] ?? false));

                            Notification::make()
                                ->title($record->cv_path ? 'CV built' : 'Keyword report built')
                                ->body($record->cvPath() ? null : 'Upload a CV for this job, or add your CV under CV profile to get a PDF.')
                                ->success()
                                ->send();
                        }),
                    Action::make('openAdvert')
                        ->label('Open advert')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn (Placement $record) => $record->url)
                        ->openUrlInNewTab()
                        ->visible(fn (Placement $record) => filled($record->url)),
                    EditAction::make()->after(fn (Placement $record) => static::cvSaved($record)),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** After a save: a new, changed or removed upload (or a new advert for it) updates the report. */
    public static function cvSaved(Placement $placement): void
    {
        if ($placement->wasChanged('cv_file') || $placement->hasOwnCv() && ($placement->wasRecentlyCreated || $placement->wasChanged('description'))) {
            app(CvBuilder::class)->generate($placement);
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManagePlacements::route('/')];
    }
}
