<?php

namespace App\Filament\Resources\HourLogs\Widgets;

use App\Models\Placement;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Weeks towards the 30-week minimum, short weeks and BU approval countdown. */
class PlacementProgress extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'On placement';

    public static function canView(): bool
    {
        return Placement::current() !== null;
    }

    protected function getStats(): array
    {
        $placement = Placement::current();
        $rules = config('placement.rules');
        $weeks = $placement->qualifyingWeeks();
        $logged = $placement->hourLogs()->count();
        $short = $logged - $weeks;
        $total = (float) $placement->hourLogs()->sum('hours');

        $form = $placement->tasks()->where('key', 'details-form')->first();
        $approval = $placement->tasks()->where('key', 'approval')->first();

        $approvalStat = match (true) {
            $approval?->done_at !== null => Stat::make('BU approval', 'Approved')->color('success'),
            $form?->done_at !== null => Stat::make('BU approval', 'Waiting')
                ->description('Submitted '.$form->done_at->format('j M').' · expect by '.$form->done_at->copy()->addDays($rules['approval_days'])->format('j M'))
                ->color('warning'),
            default => Stat::make('BU approval', 'Not submitted')
                ->description($form ? 'Submit by '.$form->due_at->format('j M').' ('.$form->due_at->diffForHumans().')' : 'Set a start date')
                ->color('danger'),
        };

        return [
            Stat::make('Weeks with 30+ hours', "{$weeks} / {$rules['min_weeks']}")
                ->description($placement->company.' · started '.$placement->start_on->format('j M Y'))
                ->color($weeks >= $rules['min_weeks'] ? 'success' : 'info'),
            Stat::make('Short weeks', $short)
                ->description($short > 0 ? 'Each week must be 30+ hours' : 'None so far')
                ->color($short > 0 ? 'danger' : 'success'),
            Stat::make('Hours logged', number_format($total, 1))
                ->description($logged.' weeks'),
            $approvalStat,
        ];
    }
}
