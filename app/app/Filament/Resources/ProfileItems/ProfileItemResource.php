<?php

namespace App\Filament\Resources\ProfileItems;

use App\Enums\ProfileSection;
use App\Filament\Resources\ProfileItems\Pages\ManageProfileItems;
use App\Models\ProfileItem;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The master CV. Put every bullet you have here once (paste your CV with
 * "Import from CV text"); each generated CV picks the best ones for the role.
 */
class ProfileItemResource extends Resource
{
    protected static ?string $model = ProfileItem::class;

    protected static ?string $modelLabel = 'CV entry';

    protected static ?string $navigationLabel = 'CV profile';

    protected static ?string $slug = 'cv-profile';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Apply';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('section')->options(ProfileSection::class)->required()->live(),
                TextInput::make('title')->required()->maxLength(255)
                    ->helperText(fn ($get) => $get('section') === ProfileSection::Skill->value || $get('section') === ProfileSection::Skill ? 'Category, e.g. "Technical"' : 'Degree, job title or project name'),
                TextInput::make('organisation')->maxLength(255),
                TextInput::make('location')->maxLength(255),
                TextInput::make('period')->placeholder('Sep 2025 – Sep 2026')->maxLength(255),
                TextInput::make('sort')->numeric()->default(0)->helperText('Lower prints first within a section'),
                Repeater::make('bullets')
                    ->label(fn ($get) => $get('section') === ProfileSection::Skill->value || $get('section') === ProfileSection::Skill ? 'Skills' : 'Bullets')
                    ->helperText('Add every bullet you have, with numbers where you can. The CV builder picks the best ones for each role.')
                    ->simple(Textarea::make('text')->rows(2)->required())
                    ->reorderable()
                    ->defaultItems(0)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('section')->badge()->sortable(),
                TextColumn::make('title')->searchable()->wrap()
                    ->description(fn (ProfileItem $record) => collect([$record->organisation, $record->period])->filter()->implode(' · ')),
                TextColumn::make('bullets')->label('Bullets')->state(fn (ProfileItem $record) => count($record->bulletList())),
                TextColumn::make('sort')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('sort')
            ->defaultGroup('section')
            ->reorderable('sort')
            ->paginated(false)
            ->filters([SelectFilter::make('section')->options(ProfileSection::class)])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('Your CV goes here once')
            ->emptyStateDescription('Click "Import from CV text" and paste your whole CV. Every tailored CV is built from it.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageProfileItems::route('/')];
    }
}
