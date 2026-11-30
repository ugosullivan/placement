<?php

namespace App\Models;

use App\Enums\PlacementStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['company', 'role', 'url', 'status', 'applied_on', 'deadline_on', 'follow_up_on', 'location', 'notes'])]
class Placement extends Model
{
    protected $attributes = [
        'status' => 'saved',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlacementStatus::class,
            'applied_on' => 'date',
            'deadline_on' => 'date',
            'follow_up_on' => 'date',
        ];
    }

    /** Placements that still need attention. */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', PlacementStatus::active());
    }

    /** Move to the next pipeline status, stamping applied_on when it is first applied for. */
    public function advance(): void
    {
        $next = $this->status->next();

        if ($next === null) {
            return;
        }

        $this->status = $next;

        if ($next === PlacementStatus::Applied) {
            $this->applied_on ??= today();
        }

        $this->save();
    }

    /**
     * The stat cards shown on this site's dashboard and on the hub's.
     *
     * @return list<array{label: string, value: int, description: string, color: string}>
     */
    public static function stats(): array
    {
        $byStatus = static::query()->active()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $breakdown = collect(PlacementStatus::active())
            ->filter(fn (PlacementStatus $status) => $byStatus->has($status->value))
            ->map(fn (PlacementStatus $status) => $byStatus[$status->value].' '.strtolower($status->getLabel()))
            ->implode(' · ');

        $followUps = static::query()->active()
            ->whereNotNull('follow_up_on')
            ->where('follow_up_on', '<=', today()->addDays(3))
            ->count();

        $deadlines = static::query()->active()
            ->whereBetween('deadline_on', [today(), today()->addDays(7)])
            ->count();

        return [
            [
                'label' => 'Active placements',
                'value' => (int) $byStatus->sum(),
                'description' => $breakdown ?: 'None yet',
                'color' => 'gray',
            ],
            [
                'label' => 'Follow-ups due',
                'value' => $followUps,
                'description' => 'Within 3 days, including overdue',
                'color' => $followUps > 0 ? 'warning' : 'gray',
            ],
            [
                'label' => 'Deadlines',
                'value' => $deadlines,
                'description' => 'In the next 7 days',
                'color' => $deadlines > 0 ? 'danger' : 'gray',
            ],
        ];
    }

    /**
     * Dated items for the hub's calendar: deadlines and follow-ups of active
     * placements in the next $days days, plus overdue follow-ups.
     *
     * @return list<array{date: string, title: string, detail: string, badge: string, color: string}>
     */
    public static function agenda(int $days = 60): array
    {
        $until = today()->addDays($days);

        return static::query()->active()
            ->where(fn (Builder $query) => $query
                ->whereBetween('deadline_on', [today(), $until])
                ->orWhere('follow_up_on', '<=', $until))
            ->get()
            ->flatMap(fn (self $placement): array => array_values(array_filter([
                $placement->deadline_on?->between(today(), $until)
                    ? $placement->agendaItem($placement->deadline_on->toDateString(), 'Deadline', 'danger')
                    : null,
                $placement->follow_up_on?->lte($until)
                    ? $placement->agendaItem($placement->follow_up_on->toDateString(), 'Follow up', 'warning')
                    : null,
            ])))
            ->sortBy('date')
            ->values()
            ->all();
    }

    /** @return array{date: string, title: string, detail: string, badge: string, color: string} */
    private function agendaItem(string $date, string $badge, string $color): array
    {
        return [
            'date' => $date,
            'title' => "{$this->company} · {$this->role}",
            'detail' => 'Placement',
            'badge' => $badge,
            'color' => $color,
        ];
    }
}
