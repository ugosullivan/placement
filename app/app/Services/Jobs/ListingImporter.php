<?php

namespace App\Services\Jobs;

use App\Enums\BuFlag;
use App\Enums\ListingStatus;
use App\Models\JobListing;
use App\Models\Sponsor;
use App\Services\Cv\CvBuilder;
use App\Services\Jobs\Sources\JobSource;
use App\Support\CompanyName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores what the sources return, scores it, merges duplicates across boards,
 * closes roles that have gone, and shortlists the best ones on its own.
 */
class ListingImporter
{
    /** @var array{new: int, updated: int, shortlisted: int, closed: int} */
    public array $counts = ['new' => 0, 'updated' => 0, 'shortlisted' => 0, 'closed' => 0];

    public function __construct(
        private ListingScorer $scorer,
        private CvBuilder $cv,
    ) {}

    public function import(JobSource $source): void
    {
        foreach ($source->fetch() as $row) {
            if (blank($row['external_id'] ?? null) || blank($row['title'] ?? null)) {
                continue;
            }

            try {
                $this->store($source->name(), $row);
            } catch (Throwable $e) {
                Log::warning('listings: could not store a role', ['source' => $source->name(), 'error' => $e->getMessage()]);
            }
        }
    }

    /** Insert or refresh one role, then score, dedupe and maybe shortlist it. */
    public function store(string $source, array $row): JobListing
    {
        $listing = JobListing::firstOrNew(['source' => $source, 'external_id' => (string) $row['external_id']]);
        $isNew = ! $listing->exists;

        $fields = collect($row)->only([
            'title', 'company', 'url', 'location', 'description', 'salary_min', 'salary_max',
            'contract_type', 'hours_type', 'posted_on', 'closing_on',
        ])->map(fn ($value) => is_string($value) ? Str::limit(trim($value), 60000, '') : $value);

        // A later fetch with only a snippet must not wipe a full advert fetched earlier.
        if (! $isNew && mb_strlen((string) $listing->description) > mb_strlen((string) $fields->get('description'))) {
            $fields->forget('description');
        }

        $listing->fill($fields->filter(fn ($value) => $value !== null && $value !== '')->all());
        $listing->title = Str::limit((string) $listing->title, 250, '');
        $listing->company = $listing->company ? Str::limit($listing->company, 250, '') : null;
        $listing->location = $listing->location ? Str::limit($listing->location, 250, '') : null;
        $listing->last_seen_at = now();
        $listing->first_seen_at ??= now();
        $listing->is_sponsor = Sponsor::isSponsor($listing->company);

        if ($listing->status === ListingStatus::Closed && $listing->closing_on?->isPast() !== true) {
            $listing->status = ListingStatus::Seen;
            $listing->closed_at = null;
        }

        $listing->fill($this->scorer->score($listing->only(['title', 'description', 'hours_type', 'contract_type', 'location', 'is_sponsor']))->attributes());
        $listing->save();

        $isNew ? $this->counts['new']++ : $this->counts['updated']++;

        if ($isNew) {
            $this->markDuplicate($listing);
        }

        $this->maybeShortlist($listing);

        return $listing;
    }

    /**
     * Same company and same (or nearly the same) title on another board: keep the
     * older one, point this one at it, and let it show only once.
     */
    private function markDuplicate(JobListing $listing): void
    {
        $company = CompanyName::normalize($listing->company);
        $title = CompanyName::normalizeTitle($listing->title);

        if ($company === '' || $title === '') {
            return;
        }

        $original = JobListing::query()
            ->whereKeyNot($listing->id)
            ->whereNull('duplicate_of_id')
            ->where('source', '!=', $listing->source)
            ->where('first_seen_at', '>=', now()->subDays(90))
            ->where('company', 'like', '%'.explode(' ', $company)[0].'%')
            ->orderBy('id')
            ->get(['id', 'company', 'title', 'description'])
            ->first(function (JobListing $other) use ($company, $title): bool {
                if (CompanyName::normalize($other->company) !== $company) {
                    return false;
                }

                similar_text($title, CompanyName::normalizeTitle($other->title), $percent);

                return $percent >= 85;
            });

        if ($original === null) {
            return;
        }

        $listing->forceFill(['duplicate_of_id' => $original->id])->save();

        // Keep the fuller advert on the original, which is the one shown.
        if (mb_strlen((string) $listing->description) > mb_strlen((string) $original->description)) {
            JobListing::whereKey($original->id)->update(['description' => $listing->description]);
            $original = JobListing::find($original->id);
            $this->rescore($original);
            // The fuller advert may now clear the threshold.
            $this->maybeShortlist($original);
        }
    }

    private function maybeShortlist(JobListing $listing): void
    {
        $threshold = (int) config('placement.auto_shortlist_score');

        if ($threshold <= 0
            || $listing->duplicate_of_id !== null
            || ! in_array($listing->status, ListingStatus::open(), true)
            || $listing->score < $threshold
            || $listing->bu_flag === BuFlag::Unlikely
            || $listing->closing_on?->isPast()) {
            return;
        }

        $placement = $listing->shortlist();
        $this->counts['shortlisted']++;

        try {
            $this->cv->generate($placement);
        } catch (Throwable $e) {
            Log::warning('listings: CV not generated', ['placement' => $placement->id, 'error' => $e->getMessage()]);
        }
    }

    public function rescore(JobListing $listing): void
    {
        $listing->fill($this->scorer->score($listing->only(['title', 'description', 'hours_type', 'contract_type', 'location', 'is_sponsor']))->attributes())->save();
    }

    /** Closing date passed, or not in any feed for a week: closed. Shortlisted roles are left alone. */
    public function closeStale(?Carbon $now = null): int
    {
        $now ??= now();

        $closed = JobListing::query()
            ->whereIn('status', ListingStatus::open())
            ->where(fn ($q) => $q
                ->where('closing_on', '<', $now->toDateString())
                ->orWhere('last_seen_at', '<', $now->copy()->subDays(config('placement.stale_after_days'))))
            ->update(['status' => ListingStatus::Closed->value, 'closed_at' => $now]);

        $this->counts['closed'] += $closed;

        return $closed;
    }
}
