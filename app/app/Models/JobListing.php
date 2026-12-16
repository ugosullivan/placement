<?php

namespace App\Models;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Enums\PlacementStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A role found by the nightly fetch, scored against the BU rules. */
class JobListing extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'new',
        'bu_flag' => 'check',
    ];

    protected function casts(): array
    {
        return [
            'status' => ListingStatus::class,
            'bu_flag' => BuFlag::class,
            'reasons' => 'array',
            'is_sponsor' => 'boolean',
            'posted_on' => 'date',
            'closing_on' => 'date',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'shortlisted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function placement(): HasOne
    {
        return $this->hasOne(Placement::class);
    }

    /** Open, not a duplicate: what the role list shows by default. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ListingStatus::open())->whereNull('duplicate_of_id');
    }

    public function scopeGoodFit(Builder $query): void
    {
        $query->where('score', '>=', config('placement.good_fit_score'))
            ->where('bu_flag', '!=', BuFlag::Unlikely->value);
    }

    /**
     * Move this role into Placements (status Saved), copying the advert so
     * the CV builder can tailor to it. Returns the existing one if already moved.
     */
    public function shortlist(): Placement
    {
        $placement = $this->placement ?? Placement::create([
            'job_listing_id' => $this->id,
            'company' => $this->company ?: 'Unknown company',
            'role' => $this->title,
            'url' => $this->url,
            'location' => $this->location,
            'status' => PlacementStatus::Saved,
            'deadline_on' => $this->closing_on,
            'description' => $this->description,
            'notes' => $this->summaryNote(),
        ]);

        // Shortlisting again after a rejection or withdrawal starts it over.
        if (in_array($placement->status, [PlacementStatus::Rejected, PlacementStatus::Withdrawn], true)) {
            $placement->forceFill(['status' => PlacementStatus::Saved, 'applied_on' => null, 'follow_up_on' => null])->save();
        }

        $this->forceFill([
            'status' => ListingStatus::Shortlisted,
            'shortlisted_at' => $this->shortlisted_at ?? now(),
        ])->save();

        return $placement;
    }

    /** Short text for the placement's notes: score, BU flag and the reasons. */
    public function summaryNote(): string
    {
        $lines = collect($this->reasons ?? [])
            ->map(fn (array $r) => sprintf('%s %s', $r['points'] > 0 ? '+'.$r['points'] : ($r['points'] < 0 ? (string) $r['points'] : '·'), $r['text']));

        return "Fit score {$this->score} · BU: {$this->bu_flag->getLabel()} · from {$this->source}\n".$lines->implode("\n");
    }
}
