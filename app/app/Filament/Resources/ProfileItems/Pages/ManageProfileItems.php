<?php

namespace App\Filament\Resources\ProfileItems\Pages;

use App\Filament\Resources\ManageSimpleRecords;
use App\Filament\Resources\ProfileItems\ProfileItemResource;
use App\Models\Placement;
use App\Services\Cv\CvBuilder;
use App\Services\Cv\CvTextImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Throwable;

class ManageProfileItems extends ManageSimpleRecords
{
    protected static string $resource = ProfileItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Import from CV text')
                ->icon(Heroicon::OutlinedClipboardDocument)
                ->modalDescription('Paste your CV as plain text. Section headings (Education, Experience, Projects, Skills, Certifications) split it up; lines starting with •, - or * become bullets; "Category: a, b, c" lines under Skills become skills.')
                ->schema([
                    Textarea::make('text')->label('CV text')->rows(20)->required(),
                    Toggle::make('replace')->label('Replace the current profile')->default(true),
                ])
                ->action(function (array $data): void {
                    $count = app(CvTextImporter::class)->import($data['text'], (bool) $data['replace']);

                    Notification::make()
                        ->title($count ? "Imported {$count} entries" : 'Nothing recognised')
                        ->body($count ? 'Check the entries, then rebuild CVs from Placements.' : 'Add section headings such as EXPERIENCE and EDUCATION on their own lines.')
                        ->{$count ? 'success' : 'warning'}()
                        ->send();
                }),
            Action::make('rebuild')
                ->label('Rebuild all CVs')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Rebuilds the CV and keyword report of every active placement from this profile. Cover letters are kept.')
                ->action(function (): void {
                    $built = 0;

                    Placement::query()->active()->each(function (Placement $placement) use (&$built): void {
                        try {
                            app(CvBuilder::class)->generate($placement);
                            $built++;
                        } catch (Throwable $e) {
                            report($e);
                        }
                    });

                    Notification::make()->title("Rebuilt {$built} CVs")->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
