<?php

namespace App\Services\Compliance;

use App\Enums\TaskKind;
use App\Models\ComplianceTask;
use App\Models\HourLog;
use App\Models\Placement;
use Illuminate\Support\Carbon;

/**
 * Generates the BU paperwork and the weekly hours log from a placement's
 * dates, so none of it has to be set up by hand. Safe to run any number of
 * times: tasks keep their done state and any edited title, and logged weeks
 * keep edited hours.
 */
class ComplianceScheduler
{
    public function refresh(Placement $placement, ?Carbon $today = null): void
    {
        if ($placement->start_on === null) {
            return;
        }

        $today ??= today();
        $this->tasks($placement);
        $this->weeks($placement, $today);
    }

    private function tasks(Placement $placement): void
    {
        $start = $placement->start_on->copy()->startOfDay();
        $end = ($placement->end_on ?? $start->copy()->addWeeks(31))->copy()->startOfDay();
        $rules = config('placement.rules');
        $formDue = $start->copy()->subDays($rules['approval_days'] + 7)->setTime(17, 0);

        $wanted = [
            'details-form' => [TaskKind::Approval, 'Submit the Placement Details form on myHub', $formDue,
                'BU takes about '.$rules['approval_days'].' days to approve. Submit as soon as the offer is in writing.'],
            'approval' => [TaskKind::Approval, 'BU approval received', $start->copy()->subDay()->setTime(17, 0),
                'You cannot start the placement until BU has approved it.'],
        ];

        foreach (range(1, 7) as $n) {
            $wanted["ilo-{$n}"] = [TaskKind::Ilo, "ILO {$n}: note how the role meets it", $formDue,
                'Replace this title with the ILO wording from the placement handbook (once). Tick it when the Placement Details form covers it.'];
        }

        // Visa monitoring: one form per month of the placement, due on the set day of the following month.
        $day = (int) ($rules['visa_form_day'] ?? 1);

        for ($month = $start->copy()->startOfMonth(); $month->lte($end); $month->addMonth()) {
            $due = $month->copy()->addMonth()->day(min($day, 28))->setTime(17, 0);
            $wanted['visa-'.$month->format('Y-m')] = [TaskKind::Visa, 'Visa monitoring form: '.$month->format('F Y'), $due,
                'Monthly attendance confirmation for your Student visa.'];
        }

        $wanted['manager-form'] = [TaskKind::Manager, "Manager's completion form", $end->copy()->setTime(17, 0),
            'Ask your manager a few weeks before the end, so it is in on time.'];
        $wanted['coursework'] = [TaskKind::Coursework, 'Placement coursework deadline', Carbon::parse($rules['coursework_due']), null];

        foreach ($wanted as $key => [$kind, $title, $due, $detail]) {
            $task = ComplianceTask::firstOrNew(['placement_id' => $placement->id, 'key' => $key]);
            $task->fill(['kind' => $kind, 'due_at' => $due]);

            if (! $task->exists) {
                $task->fill(['title' => $title, 'detail' => $detail]);
            }

            $task->save();
        }

        // Months no longer in the placement (dates changed) go, unless already done.
        ComplianceTask::query()
            ->where('placement_id', $placement->id)
            ->where('kind', TaskKind::Visa->value)
            ->whereNull('done_at')
            ->whereNotIn('key', array_keys($wanted))
            ->delete();
    }

    /** One row per finished week, pre-filled with the contracted hours. */
    private function weeks(Placement $placement, Carbon $today): void
    {
        $end = $placement->end_on ?? $placement->start_on->copy()->addWeeks(31);
        $hours = $placement->weekly_hours ?? 37.5;

        for ($week = $placement->start_on->copy()->startOfWeek(); $week->copy()->addWeek()->lte($today) && $week->lte($end); $week->addWeek()) {
            // A start or end midweek counts only the weekdays worked.
            $from = $week->lt($placement->start_on) ? $placement->start_on->copy() : $week->copy();
            $to = $week->copy()->addDays(4)->min($end);
            $days = max(0, min(5, $from->diffInWeekdays($to->copy()->addDay())));
            $estimate = round($hours * $days / 5, 1);

            // whereDate: SQLite keeps a time on date columns, so a plain equality would miss.
            $log = HourLog::query()->where('placement_id', $placement->id)->whereDate('week_start', $week)->first();

            if ($log === null) {
                HourLog::create(['placement_id' => $placement->id, 'week_start' => $week->toDateString(), 'hours' => $estimate, 'is_estimate' => true]);
            } elseif ($log->is_estimate && (float) $log->hours !== (float) $estimate) {
                // Contracted hours or dates changed: assumed weeks follow; edited weeks are kept.
                $log->update(['hours' => $estimate]);
            }
        }
    }
}
