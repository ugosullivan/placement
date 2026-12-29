<?php

namespace App\Services\Cv;

use App\Enums\ProfileSection;
use App\Models\Placement;
use App\Models\ProfileItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Builds a CV tailored to one placement from the master profile:
 * picks the bullets that best match the advert, renders a PDF, drafts a cover
 * letter and records which advert keywords the CV covers and misses.
 */
class CvBuilder
{
    /**
     * @return array{sections: array<string, list<array{item: ProfileItem, bullets: list<string>}>>, keywords: list<string>, matched: list<string>, missing: list<string>}
     */
    public function tailor(Placement $placement): array
    {
        $advert = trim($placement->role.' '.$placement->description);
        $keywords = Keywords::extract($advert);
        $themes = Keywords::themes($advert);
        $perRole = (int) config('placement.cv.bullets_per_role');

        $items = ProfileItem::query()->orderBy('sort')->orderBy('id')->get()->groupBy(fn (ProfileItem $item) => $item->section->value);
        $sections = [];

        foreach (ProfileSection::cases() as $section) {
            /** @var Collection<int, ProfileItem> $list */
            $list = $items->get($section->value, collect());

            if ($section === ProfileSection::Project) {
                $list = $list->sortByDesc(fn (ProfileItem $item) => Keywords::relevance($item->title.' '.implode(' ', $item->bulletList()), $keywords, $themes))
                    ->take((int) config('placement.cv.projects'));
            }

            $limit = match ($section) {
                ProfileSection::Experience => $perRole,
                ProfileSection::Education, ProfileSection::Project => 3,
                default => PHP_INT_MAX,
            };

            $sections[$section->value] = $list->map(fn (ProfileItem $item) => [
                'item' => $item,
                'bullets' => $section === ProfileSection::Skill
                    ? $this->ordered($item->bulletList(), $keywords, $themes)
                    : $this->pick($item->bulletList(), $keywords, $themes, $limit),
            ])->values()->all();
        }

        $cvText = Keywords::clean(collect($sections)->flatten(1)
            ->map(fn (array $entry) => $entry['item']->title.' '.$entry['item']->organisation.' '.implode(' ', $entry['bullets']))
            ->implode(' '));

        $matched = array_values(array_filter($keywords, fn ($keyword) => Keywords::has($cvText, $keyword)));

        return [
            'sections' => $sections,
            'keywords' => $keywords,
            'matched' => $matched,
            'missing' => array_values(array_diff($keywords, $matched)),
        ];
    }

    /**
     * Store the keyword report, the cover letter (if empty) and the CV PDF.
     * A CV uploaded for this job is used as it is, so no PDF is made.
     */
    public function generate(Placement $placement, bool $rewriteCoverLetter = false): Placement
    {
        $tailored = $this->tailor($placement);

        if ($placement->hasOwnCv()) {
            $own = Keywords::clean($placement->cv_text);
            $tailored['matched'] = array_values(array_filter($tailored['keywords'], fn ($keyword) => Keywords::has($own, $keyword)));
            $tailored['missing'] = array_values(array_diff($tailored['keywords'], $tailored['matched']));
        }

        $placement->keyword_report = [
            'own_cv' => $placement->hasOwnCv(),
            'keywords' => $tailored['keywords'],
            'matched' => $tailored['matched'],
            'missing' => $tailored['missing'],
            'coverage' => $tailored['keywords'] ? (int) round(count($tailored['matched']) / count($tailored['keywords']) * 100) : null,
        ];

        if ($rewriteCoverLetter || blank($placement->cover_letter)) {
            $placement->cover_letter = $this->coverLetter($placement, $tailored);
        }

        if ($placement->hasOwnCv()) {
            if ($placement->cv_path) {
                Storage::disk('local')->delete($placement->cv_path);
            }
            $placement->cv_path = null;
            $placement->cv_generated_at = null;
        } elseif (ProfileItem::query()->exists()) {
            $path = 'cvs/'.$placement->id.'-'.Str::slug($placement->company.' '.$placement->role, '-').'.pdf';

            if ($placement->cv_path && $placement->cv_path !== $path) {
                Storage::disk('local')->delete($placement->cv_path);
            }

            Storage::disk('local')->put($path, $this->pdf($tailored)->output());
            $placement->cv_path = $path;
            $placement->cv_generated_at = now();
        }

        $placement->save();

        return $placement;
    }

    public function pdf(array $tailored): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('cv.cv', [
            'cv' => config('placement.cv'),
            'sections' => $tailored['sections'],
        ])->setPaper('a4');
    }

    public function coverLetterPdf(Placement $placement): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('cv.cover-letter', [
            'cv' => config('placement.cv'),
            'body' => (string) $placement->cover_letter,
        ])->setPaper('a4');
    }

    private function coverLetter(Placement $placement, array $tailored): string
    {
        $highlights = collect($tailored['sections'][ProfileSection::Experience->value] ?? [])
            ->concat($tailored['sections'][ProfileSection::Project->value] ?? [])
            ->flatMap(fn (array $entry) => array_map(fn ($bullet) => [
                'text' => $bullet,
                'where' => $entry['item']->organisation
                    ? 'At '.$entry['item']->organisation
                    : 'In my project "'.$entry['item']->title.'"',
                'score' => Keywords::relevance($bullet, $tailored['keywords'], Keywords::themes($placement->description)),
            ], $entry['bullets']))
            ->sortByDesc('score')
            ->take(3)
            // Lower-case the first letter only when it starts an ordinary word, not "SQL" or "VAT".
            ->map(fn (array $h) => '- '.$h['where'].': '.(preg_match('/^\p{Lu}\p{Ll}/u', $h['text']) ? lcfirst(rtrim($h['text'], '.')) : rtrim($h['text'], '.')).'.')
            ->implode("\n");

        $highlights = $highlights !== ''
            ? "Experience that fits this role:\n".$highlights
            : '[Two or three achievements that match the advert.]';

        return strtr(config('placement.cover_letter'), [
            '{date}' => now()->format('j F Y'),
            '{company}' => $placement->company,
            '{role}' => $placement->role,
            '{name}' => config('placement.cv.name'),
            '{highlights}' => $highlights,
        ]);
    }

    /** The best $limit bullets, kept in their original order so the story still reads. */
    private function pick(array $bullets, array $keywords, array $themes, int $limit): array
    {
        if (count($bullets) <= $limit) {
            return $bullets;
        }

        $ranked = collect($bullets)
            ->map(fn ($bullet, $i) => ['i' => $i, 'score' => Keywords::relevance($bullet, $keywords, $themes) - $i * 0.01])
            ->sortByDesc('score')
            ->take($limit)
            ->sortBy('i');

        return $ranked->map(fn ($r) => $bullets[$r['i']])->values()->all();
    }

    /** Skills that match the advert first. */
    private function ordered(array $skills, array $keywords, array $themes): array
    {
        return collect($skills)
            ->sortByDesc(fn ($skill) => Keywords::relevance($skill, $keywords, $themes))
            ->values()
            ->all();
    }
}
