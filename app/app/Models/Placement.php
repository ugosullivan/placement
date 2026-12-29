<?php

namespace App\Models;

use App\Enums\ListingStatus;
use App\Enums\PlacementStatus;
use App\Models\Concerns\HasOwnCv;
use App\Services\Compliance\ComplianceScheduler;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

#[Fillable([
    'job_listing_id', 'company', 'role', 'url', 'status', 'applied_on', 'deadline_on', 'follow_up_on', 'location', 'notes',
    'description', 'cover_letter', 'start_on', 'end_on', 'weekly_hours',
    'cv_file', 'cv_file_name',
])]
class Placement extends Model
{
    use HasOwnCv;

    /** Days after applying before a follow-up is due. */
    public const FOLLOW_UP_DAYS = 10;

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
            'start_on' => 'date',
            'end_on' => 'date',
            'weekly_hours' => 'float',
            'keyword_report' => 'array',
            'cv_generated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $placement): void {
            // Applying sets the follow-up date, so nothing has to be typed.
            if ($placement->status === PlacementStatus::Applied) {
                $placement->applied_on ??= today();
                $placement->follow_up_on ??= $placement->applied_on->copy()->addDays(self::FOLLOW_UP_DAYS);
            }

            // An offer gets default placement dates and hours; edit them if the contract differs.
            if ($placement->status === PlacementStatus::Offer) {
                $weeks = (int) config('placement.rules.min_weeks') + 1;
                $placement->start_on ??= Carbon::parse(config('placement.rules.start_from'));
                $placement->end_on ??= $placement->start_on->copy()->addWeeks($weeks);
                $placement->weekly_hours ??= 37.5;

                // A moved start moves the end with it, unless the end was edited too
                // or still leaves the minimum length.
                if ($placement->isDirty('start_on') && ! $placement->isDirty('end_on')
                    && $placement->end_on->lt($placement->start_on->copy()->addWeeks($weeks - 1))) {
                    $placement->end_on = $placement->start_on->copy()->addWeeks($weeks);
                }

                // No more chasing once there is an offer.
                if ($placement->isDirty('status')) {
                    $placement->follow_up_on = null;
                }
            }
        });

        // Rejected or withdrawn: the role it came from is no longer worth showing.
        static::saved(function (self $placement): void {
            if (in_array($placement->status, [PlacementStatus::Rejected, PlacementStatus::Withdrawn], true)) {
                if ($placement->job_listing_id) {
                    JobListing::whereKey($placement->job_listing_id)->update(['status' => ListingStatus::Dismissed->value]);
                }

                // An offer that fell through: its BU tasks no longer apply.
                $placement->tasks()->whereNull('done_at')->delete();
            }

            // An offer sets up the BU tasks and hours log straight away.
            if ($placement->status === PlacementStatus::Offer && ($placement->wasRecentlyCreated || $placement->wasChanged(['status', 'start_on', 'end_on', 'weekly_hours']))) {
                app(ComplianceScheduler::class)->refresh($placement);
            }
        });
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    /** The CV to send: the one uploaded for this job, else the generated PDF. */
    public function cvPath(): ?string
    {
        return $this->cv_file ?: $this->cv_path;
    }

    public function cvDownloadName(): string
    {
        return $this->hasOwnCv() && $this->cv_file_name
            ? $this->cv_file_name
            : Str::slug(config('placement.cv.name').' CV '.$this->company).'.'.pathinfo((string) $this->cvPath(), PATHINFO_EXTENSION);
    }

    public function hourLogs(): HasMany
    {
        return $this->hasMany(HourLog::class)->orderBy('week_start');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ComplianceTask::class)->orderBy('due_at');
    }

    /** The accepted placement, if there is one (latest offer). */
    public static function current(): ?self
    {
        return static::query()->where('status', PlacementStatus::Offer)->whereNotNull('start_on')->latest('updated_at')->first();
    }

    /** Weeks so far with at least the minimum hours. */
    public function qualifyingWeeks(): int
    {
        return $this->hourLogs()->where('hours', '>=', config('placement.rules.min_weekly_hours'))->count();
    }

    /** Placements that still need attention. */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', PlacementStatus::active());
    }

    /** Move to the next pipeline status (the saving hook stamps applied_on and the follow-up). */
    public function advance(): void
    {
        $next = $this->status->next();

        if ($next === null) {
            return;
        }

        $this->status = $next;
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
