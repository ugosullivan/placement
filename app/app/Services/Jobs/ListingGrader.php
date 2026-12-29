<?php

namespace App\Services\Jobs;

use App\Models\JobListing;
use App\Services\Cv\CvMatch;

/**
 * Grades a role: half how well it fits the BU rules (ListingScorer), half how
 * much of the advert the CV covers (CvMatch). With no CV match the rules score
 * stands alone. The BU flag comes from the rules only, so a good CV match
 * never hides a failed rule.
 */
class ListingGrader
{
    /** A clearly non-finance job stays below the good-fit score. */
    private const NOT_FINANCE_CAP = 45;

    public function __construct(
        private ListingScorer $scorer,
        private CvMatch $cv,
    ) {}

    public function grade(JobListing $listing): JobListing
    {
        $rules = $this->scorer->score($listing->only(['title', 'description', 'hours_type', 'contract_type', 'location']));
        $match = $this->cv->compare($listing->title.'. '.$listing->description, $listing->hasOwnCv() ? (string) $listing->cv_text : null);

        $score = $match === null ? $rules->score : (int) round(($rules->score + $match['percent']) / 2);

        $listing->fill([
            ...$rules->attributes(),
            'score' => $rules->notFinance ? min($score, self::NOT_FINANCE_CAP) : $score,
            'rules_score' => $rules->score,
            'cv_match' => $match['percent'] ?? null,
            'cv_matched' => $match['matched'] ?? null,
            'cv_missing' => $match['missing'] ?? null,
        ])->save();

        return $listing;
    }

    /** Grade every open role again, after the CV profile changed. */
    public function regradeOpen(): void
    {
        JobListing::query()->open()->get()->each(fn (JobListing $listing) => $this->grade($listing));
    }
}
