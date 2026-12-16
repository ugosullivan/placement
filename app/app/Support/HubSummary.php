<?php

namespace App\Support;

use App\Enums\PlacementStatus;
use App\Enums\TaskKind;
use App\Filament\Resources\ComplianceTasks\ComplianceTaskResource;
use App\Filament\Resources\HourLogs\HourLogResource;
use App\Filament\Resources\JobListings\JobListingResource;
use App\Filament\Resources\Placements\PlacementResource;
use App\Models\ComplianceTask;
use App\Models\HourLog;
use App\Models\JobListing;
use App\Models\Placement;
use Illuminate\Support\Carbon;

/**
 * What the hub (me.ugosullivan.com) reads from /api/hub/summary:
 * stats for its dashboard, agenda items for its calendar, and alerts it
 * pushes to the phone once each (it remembers alert keys it has sent).
 */
final class HubSummary
{
    /** @return list<array{label: string, value: int|string, description: string, color: string}> */
    public static function stats(): array
    {
        $good = (int) config('placement.good_fit_score');

        $newToday = JobListing::query()->open()->goodFit()->where('first_seen_at', '>=', now()->subDay())->count();
        $open = JobListing::query()->open()->goodFit()->count();
        $shortlisted = JobListing::query()->where('shortlisted_at', '>=', now()->subDays(7))->count();

        $stats = [
            ...Placement::stats(),
            [
                'label' => 'New roles',
                'value' => $newToday,
                'description' => "{$open} open with score {$good}+ · {$shortlisted} auto-shortlisted this week",
                'color' => $newToday > 0 ? 'success' : 'gray',
            ],
        ];

        if ($placement = Placement::current()) {
            $weeks = $placement->qualifyingWeeks();
            $short = $placement->hourLogs()->where('hours', '<', config('placement.rules.min_weekly_hours'))->count();
            $pending = $placement->tasks()->pending()->where('due_at', '<=', now()->addDays(14))->count();

            $stats[] = [
                'label' => 'Placement weeks',
                'value' => "{$weeks} / ".config('placement.rules.min_weeks'),
                'description' => $short > 0 ? "{$short} week(s) under 30 hours" : 'Every week 30+ hours',
                'color' => $short > 0 ? 'danger' : 'success',
            ];
            $stats[] = [
                'label' => 'BU tasks due',
                'value' => $pending,
                'description' => 'In the next 14 days, including overdue',
                'color' => $pending > 0 ? 'warning' : 'gray',
            ];
        }

        return $stats;
    }

    /** @return list<array{date: string, title: string, detail: string, badge: string, color: string}> */
    public static function agenda(int $days = 60): array
    {
        $tasks = ComplianceTask::query()->pending()->with('placement')
            ->where('due_at', '<=', now()->addDays($days))
            ->get()
            ->map(fn (ComplianceTask $task) => [
                'date' => $task->due_at->toDateString(),
                'title' => $task->title,
                'detail' => 'Placement · '.$task->placement?->company,
                'badge' => $task->kind->getLabel(),
                'color' => $task->kind === TaskKind::Approval ? 'danger' : 'warning',
            ]);

        return collect(Placement::agenda($days))
            ->concat($tasks)
            ->sortBy('date')
            ->values()
            ->all();
    }

    /**
     * Things worth a push notification. Each key is stable, so the hub sends it
     * once however often it syncs.
     *
     * @return list<array{key: string, title: string, message: string, priority: int, url: string, tags: list<string>}>
     */
    public static function alerts(?Carbon $now = null): array
    {
        $now ??= now();
        $alerts = [];

        // Morning digest of new good-fit roles (one alert per day).
        $new = JobListing::query()->open()->goodFit()->where('first_seen_at', '>=', $now->copy()->subDay())->orderByDesc('score')->get();

        if ($new->isNotEmpty()) {
            $best = $new->first();
            $alerts[] = self::alert(
                'digest:'.$now->toDateString(),
                $new->count().' new placement '.($new->count() === 1 ? 'role' : 'roles'),
                "Best: {$best->title}".($best->company ? " at {$best->company}" : '')." (score {$best->score})",
                3,
                JobListingResource::getUrl(),
                ['mag'],
            );
        }

        // Auto-shortlisted: a CV is ready and it is waiting to be sent.
        JobListing::query()->with('placement')->where('shortlisted_at', '>=', $now->copy()->subDays(2))->get()
            ->each(function (JobListing $listing) use (&$alerts): void {
                $alerts[] = self::alert(
                    "shortlisted:{$listing->id}",
                    'Shortlisted: '.($listing->company ?: $listing->title),
                    $listing->title.($listing->placement?->cv_path ? ' · tailored CV ready' : '').($listing->closing_on ? ' · closes '.$listing->closing_on->format('j M') : ''),
                    4,
                    PlacementResource::getUrl(),
                    ['star'],
                );
            });

        // Deadlines in the next 3 days for roles not yet applied for.
        Placement::query()->where('status', PlacementStatus::Saved)
            ->whereBetween('deadline_on', [$now->toDateString(), $now->copy()->addDays(3)->toDateString()])
            ->get()
            ->each(function (Placement $placement) use (&$alerts, $now): void {
                $days = (int) $now->copy()->startOfDay()->diffInDays($placement->deadline_on);
                $alerts[] = self::alert(
                    "deadline:{$placement->id}:{$placement->deadline_on->toDateString()}",
                    'Closes '.($days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : "in {$days} days")).': '.$placement->company,
                    $placement->role.' · not applied yet',
                    4,
                    PlacementResource::getUrl(),
                    ['hourglass'],
                );
            });

        // Follow-ups due today or overdue.
        Placement::query()->active()->whereNotIn('status', [PlacementStatus::Saved, PlacementStatus::Offer])
            ->whereNotNull('follow_up_on')->where('follow_up_on', '<=', $now->toDateString())
            ->get()
            ->each(function (Placement $placement) use (&$alerts): void {
                $alerts[] = self::alert(
                    "follow-up:{$placement->id}:{$placement->follow_up_on->toDateString()}",
                    'Follow up: '.$placement->company,
                    $placement->role.' · applied '.($placement->applied_on?->format('j M') ?? '?'),
                    3,
                    PlacementResource::getUrl(),
                    ['email'],
                );
            });

        // BU tasks due within 3 days or overdue.
        // Only "urgent" for BU approval; the rest (ILOs, forms) are high, so a late
        // offer with many past dates does not set off a run of urgent pushes.
        ComplianceTask::query()->pending()->with('placement')->where('due_at', '<=', $now->copy()->addDays(3))->get()
            ->each(function (ComplianceTask $task) use (&$alerts, $now): void {
                $overdue = $task->due_at->lt($now);
                $alerts[] = self::alert(
                    "task:{$task->id}:".($overdue ? 'overdue' : 'due'),
                    ($overdue ? 'Overdue: ' : 'Due '.$task->due_at->format('D j M').': ').$task->title,
                    $task->kind->getLabel().' · due '.$task->due_at->format('D j M, H:i').($task->placement?->company ? ' · '.$task->placement->company : ''),
                    $overdue && $task->kind === TaskKind::Approval ? 5 : 4,
                    ComplianceTaskResource::getUrl(),
                    ['warning'],
                );
            });

        // A finished week under the minimum hours.
        HourLog::query()->with('placement')->where('hours', '<', config('placement.rules.min_weekly_hours'))
            ->where('week_start', '>=', $now->copy()->subWeeks(2)->toDateString())->get()
            ->each(function (HourLog $log) use (&$alerts): void {
                // An assumed part week at the start or end is short by design.
                $partWeek = $log->is_estimate && $log->placement && collect([$log->placement->start_on, $log->placement->end_on])
                    ->filter()->contains(fn ($date) => $date->between($log->week_start, $log->week_start->copy()->addDays(6)));

                if ($partWeek) {
                    return;
                }

                $alerts[] = self::alert(
                    "hours:{$log->placement_id}:{$log->week_start->toDateString()}",
                    'Week under 30 hours',
                    'Week of '.$log->week_start->format('j M').": {$log->hours} hours. BU needs 30+ every week.",
                    5,
                    HourLogResource::getUrl(),
                    ['warning'],
                );
            });

        return $alerts;
    }

    private static function alert(string $key, string $title, string $message, int $priority, string $url, array $tags): array
    {
        return compact('key', 'title', 'message', 'priority', 'url', 'tags');
    }
}
