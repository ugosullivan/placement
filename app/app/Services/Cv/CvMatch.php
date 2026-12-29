<?php

namespace App\Services\Cv;

use App\Models\ProfileItem;

/**
 * How much of an advert the CV covers: the skills and tools the advert names,
 * checked against the CV uploaded for the job, or else the whole CV profile.
 * Keywords only: it knows word endings, not meaning.
 */
class CvMatch
{
    /** With fewer named skills than this, a percentage would mean nothing. */
    public const MIN_SKILLS = 3;

    /**
     * @param  string|null  $ownCv  Text of the CV uploaded for this job; null means use the CV profile.
     * @return array{percent: int, matched: list<string>, missing: list<string>}|null Null when there is nothing to compare.
     */
    public function compare(?string $advert, ?string $ownCv = null): ?array
    {
        $skills = Keywords::skills($advert);
        $cv = $ownCv === null ? $this->profileText() : Keywords::clean($ownCv);

        if ($cv === '' || count($skills) < self::MIN_SKILLS) {
            return null;
        }

        $matched = array_values(array_filter($skills, fn (string $skill) => Keywords::has($cv, $skill)));

        return [
            'percent' => (int) round(count($matched) / count($skills) * 100),
            'matched' => $matched,
            'missing' => array_values(array_diff($skills, $matched)),
        ];
    }

    private function profileText(): string
    {
        return Keywords::clean(ProfileItem::query()->get()
            ->map(fn (ProfileItem $item) => $item->title.' '.$item->organisation.' '.implode(' . ', $item->bulletList()))
            ->implode(' . '));
    }
}
