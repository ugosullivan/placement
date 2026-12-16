<?php

namespace App\Services\Cv;

use App\Enums\ProfileSection;
use App\Models\ProfileItem;
use Illuminate\Support\Str;

/**
 * Turns a CV pasted as plain text into profile items, so the master profile
 * does not have to be typed in field by field.
 *
 * Headings such as EDUCATION, EXPERIENCE, PROJECTS, SKILLS start a section;
 * PROFILE, INTERESTS, REFERENCES and the like start a section that is skipped.
 * Lines starting with •, -, –, *, ▪ or "1." are bullets; a line that carries on
 * a wrapped bullet is joined to it. Other lines start a new entry:
 * "Title | Organisation | Location | Sep 2024 – Jun 2025" (any of |, –, or "at"),
 * or the same over two or three lines (title, then "Org, Location", then dates).
 * In SKILLS, each line is "Category: a, b, c".
 */
class CvTextImporter
{
    private const SKIP = 'skip';

    private const HEADINGS = [
        'education' => ProfileSection::Education,
        'academic' => ProfileSection::Education,
        'academic background' => ProfileSection::Education,
        'qualifications' => ProfileSection::Education,
        'education and qualifications' => ProfileSection::Education,
        'experience' => ProfileSection::Experience,
        'employment' => ProfileSection::Experience,
        'employment history' => ProfileSection::Experience,
        'career history' => ProfileSection::Experience,
        'work history' => ProfileSection::Experience,
        'professional experience' => ProfileSection::Experience,
        'relevant experience' => ProfileSection::Experience,
        'work experience' => ProfileSection::Experience,
        'internships' => ProfileSection::Experience,
        'volunteering' => ProfileSection::Experience,
        'leadership and volunteering' => ProfileSection::Experience,
        'projects' => ProfileSection::Project,
        'project' => ProfileSection::Project,
        'academic projects' => ProfileSection::Project,
        'skills' => ProfileSection::Skill,
        'technical skills' => ProfileSection::Skill,
        'key skills' => ProfileSection::Skill,
        'skills and languages' => ProfileSection::Skill,
        'languages' => ProfileSection::Skill,
        'certifications' => ProfileSection::Certification,
        'certificates' => ProfileSection::Certification,
        'courses' => ProfileSection::Certification,
        'awards' => ProfileSection::Certification,
        'profile' => self::SKIP,
        'personal profile' => self::SKIP,
        'professional profile' => self::SKIP,
        'summary' => self::SKIP,
        'professional summary' => self::SKIP,
        'personal statement' => self::SKIP,
        'about me' => self::SKIP,
        'objective' => self::SKIP,
        'career objective' => self::SKIP,
        'interests' => self::SKIP,
        'hobbies' => self::SKIP,
        'hobbies and interests' => self::SKIP,
        'interests and hobbies' => self::SKIP,
        'references' => self::SKIP,
        'referees' => self::SKIP,
    ];

    private const MONTH = '(?:(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?\s+|(?:0?[1-9]|1[0-2])\/)';

    private const PERIOD = '/'.self::MONTH.'?(19|20)\d\d\s*(-|–|—|to)\s*('.self::MONTH.'?(19|20)\d\d|present|current|now|date)|'.self::MONTH.'?(19|20)\d\d$/i';

    /** •, -, *, squares, dashes, "1." / "2)", and Word's pasted symbol bullets ( ) and "o ". */
    private const BULLET = '/^(?:[•\-\*▪●◦‣–—·\x{F0B7}\x{F0A7}\x{F076}\x{F0D8}]|\d{1,2}[.)]|o(?=\s))\s*(.+)$/u';

    /** @return list<array{section: ProfileSection, title: string, organisation: ?string, location: ?string, period: ?string, bullets: list<string>}> */
    public function parse(string $text): array
    {
        $items = [];
        $section = null;
        $current = null;
        $skillCategory = 'Skills';

        foreach (preg_split('/\R/', $text) as $raw) {
            $line = trim($raw);

            if ($line === '') {
                continue;
            }

            $heading = trim(preg_replace('/\s+/', ' ', str_replace('&', 'and', Str::lower(trim($line, " :\t")))));

            if (isset(self::HEADINGS[$heading])) {
                $section = self::HEADINGS[$heading];
                $skillCategory = $heading === 'languages' ? 'Languages' : 'Skills';
                $current = null;

                continue;
            }

            if ($section === null || $section === self::SKIP) {
                continue; // name and contact lines at the top, or a skipped section
            }

            if ($section === ProfileSection::Skill) {
                $line = preg_match(self::BULLET, $line, $m) ? trim($m[1]) : $line;
                [$category, $list] = str_contains($line, ':') ? array_map('trim', explode(':', $line, 2)) : [$skillCategory, $line];
                $skills = array_values(array_filter(array_map('trim', preg_split('/[,;•|](?![^()]*\))/u', $list))));

                if ($skills !== []) {
                    $items[] = $this->item($section, $category, $skills);
                }

                continue;
            }

            if (preg_match(self::BULLET, $line, $m) && ! preg_match('/^\d{1,2}[.)]\d/', $line)) {
                if ($current === null) {
                    $items[] = $this->item($section, 'Untitled');
                    $current = array_key_last($items);
                }

                $items[$current]['bullets'][] = trim($m[1]);

                continue;
            }

            // The wrapped second line of a bullet.
            if ($current !== null && $items[$current]['bullets'] !== [] && $this->continuesBullet(end($items[$current]['bullets']), $line)) {
                $last = array_key_last($items[$current]['bullets']);
                $items[$current]['bullets'][$last] .= ' '.$line;

                continue;
            }

            // A date-only line belongs to the entry above it.
            if ($current !== null && preg_match(self::PERIOD, $line, $m) && mb_strlen($line) < 40 && $items[$current]['period'] === null) {
                $items[$current]['period'] = $line;

                continue;
            }

            // "KPMG LLP, London" under a title with no bullets yet: the organisation line.
            if ($current !== null
                && in_array($section, [ProfileSection::Experience, ProfileSection::Education], true)
                && $items[$current]['bullets'] === []
                && $items[$current]['organisation'] === null
                && ! str_contains($line, ':')) {
                $entry = $this->entry($section, $line);
                $items[$current]['organisation'] = $entry['title'];
                $items[$current]['location'] ??= $entry['organisation'] !== null
                    ? trim($entry['organisation'].($entry['location'] ? ', '.$entry['location'] : ''))
                    : null;
                $items[$current]['period'] ??= $entry['period'];

                continue;
            }

            $items[] = $this->entry($section, $line);
            $current = array_key_last($items);
        }

        return $items;
    }

    /** A line that starts lower-case, or follows a bullet cut off mid-phrase, carries that bullet on. */
    private function continuesBullet(string $bullet, string $line): bool
    {
        if (preg_match('/^[\p{Ll}£$€%(&+]/u', $line)) {
            return true;
        }

        return (bool) preg_match('/(,|;|\band|\bor|\bthe|\ba|\bof|\bto|\bwith|\bfor|\bin|&|-)$/iu', rtrim($bullet));
    }

    /** Replace the master profile with what was parsed. Returns how many entries were saved. */
    public function import(string $text, bool $replace = true): int
    {
        $items = $this->parse($text);

        if ($items === []) {
            return 0;
        }

        if ($replace) {
            ProfileItem::query()->delete();
        }

        foreach ($items as $i => $item) {
            ProfileItem::create(['section' => $item['section'], 'sort' => $i] + collect($item)->except('section')->all());
        }

        return count($items);
    }

    private function entry(ProfileSection $section, string $line): array
    {
        $period = null;

        if (preg_match(self::PERIOD, $line, $m)) {
            $period = trim($m[0]);
            $line = trim(str_replace($m[0], '', $line), " |,–-—\t");
        }

        // With " | " separators, commas belong to the parts ("Analyst, Credit Risk | HSBC").
        $separators = str_contains($line, '|') ? '/\s*\|\s*/u' : '/\s+[–—]\s+|\s+-\s+|\s+at\s+|,\s+/u';
        $parts = array_values(array_filter(array_map('trim', preg_split($separators, $line))));

        $location = count($parts) > 2 ? implode(', ', array_slice($parts, 2)) : null;

        return $this->item($section, $parts[0] ?? $line, [], $parts[1] ?? null, $location, $period);
    }

    private function item(ProfileSection $section, string $title, array $bullets = [], ?string $organisation = null, ?string $location = null, ?string $period = null): array
    {
        return [
            'section' => $section,
            'title' => Str::limit($title, 250, ''),
            'organisation' => $organisation ? Str::limit($organisation, 250, '') : null,
            'location' => $location ? Str::limit($location, 250, '') : null,
            'period' => $period,
            'bullets' => $bullets,
        ];
    }
}
