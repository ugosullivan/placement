<?php

namespace App\Services\Jobs;

use App\Enums\BuFlag;
use App\Support\PlainText;

/**
 * Scores a role against the BU placement rules and how well it fits a
 * finance/economics MSc student. Pure: text in, result out.
 *
 * Score starts at 40 and moves with each rule; it is clamped to 0..100.
 * A "hard" rule (part-time, too short, undergraduates only, unrestricted right
 * to work, wrong start) makes the BU flag "unlikely". All the important rules
 * passing makes it "likely"; anything else is "check". Only a finance title
 * can be "likely": finance words in the body alone are not enough.
 */
class ListingScorer
{
    private const BASE = 40;

    /** Whole words or explicit stems: "fund" must not match "fundraising", nor "tax" "taxi". */
    private const FINANCE = '/\b(financ(e|ial|ing)|accounts?|accounting|accountan(t|ts|cy)|audit(s|or|ors|ing)?|tax(es|ation)?|economics|economist|economic|treasury|investments?|banking|analyst|fp&a|payroll|credit control|credit analyst|actuarial|bookkeep\w*|ledgers?|valuations?|private equity|equity research|funds?|fund accounting|(financial|finance|credit|management|product) controller|(credit|market|financial|operational|liquidity) risk|risk (analyst|management)|acca|cima|icaew|chartered accountan\w*)\b/';

    /** Titles that are not finance roles even when they contain a finance word. */
    private const NOT_FINANCE_TITLE = '/\b(sales(?! ledger)|business development|engineer(ing)?|developer|software|driver|warehouse|operative|care (assistant|worker)|carer|stock controller|key accounts?|account (manager|executive)|fundrais\w*|teacher|nurse|chef|cleaner|retail|customer service|recruit\w*)\b/';

    private const MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6, 'july' => 7,
        'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9,
        'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /** Words after a length that mean it is experience or notice, not the role's length. */
    private const NOT_LENGTH = '(?!\'?s?\s*(of\s+)?(relevant\s+|similar\s+|previous\s+|prior\s+|post[- ]qualification\s+|work\s+|practical\s+)?(experience|post|pqe|probation|notice))';

    /** @var list<array{points: int, text: string}> */
    private array $reasons = [];

    private bool $hardFail = false;

    private bool $notFinance = false;

    /**
     * @param  array{title: string, description?: ?string, hours_type?: ?string, contract_type?: ?string, location?: ?string, is_sponsor?: bool}  $listing
     */
    public function score(array $listing): ScoreResult
    {
        $this->reasons = [];
        $this->hardFail = false;
        $this->notFinance = false;

        $title = mb_strtolower(PlainText::from($listing['title']));
        $text = $title.'. '.mb_strtolower(PlainText::from($listing['description'] ?? ''));

        $relevant = $this->relevance($title, $text);
        $this->kind($text);
        [$startOk, $startText] = $this->start($text);
        [$durationOk, $durationText] = $this->duration($text);
        $fullTime = $this->hours($text, $listing['hours_type'] ?? null, $listing['contract_type'] ?? null);
        $this->eligibility($text);
        $visaText = $this->visa($text);
        $this->location(mb_strtolower((string) ($listing['location'] ?? '')));

        if ($listing['is_sponsor'] ?? false) {
            $this->add(3, 'Company is a licensed visa sponsor');
        }

        $score = max(0, min(100, self::BASE + array_sum(array_column($this->reasons, 'points'))));

        // A clearly non-finance job (warehouse, sales, engineer) must never reach
        // the good-fit or auto-shortlist scores, however placement-like it is.
        if (! $relevant && $this->notFinance) {
            $score = min($score, 45);
        }

        $flag = match (true) {
            $this->hardFail => BuFlag::Unlikely,
            $startOk && $durationOk && $fullTime && $relevant => BuFlag::Likely,
            default => BuFlag::Check,
        };

        return new ScoreResult($score, $flag, $this->reasons, $startText, $durationText, $visaText);
    }

    /** True only when the title itself is a finance role. */
    private function relevance(string $title, string $text): bool
    {
        if (preg_match(self::NOT_FINANCE_TITLE, $title)) {
            $this->notFinance = true;
            $this->add(-25, 'Not a finance or economics role', hard: true);

            return false;
        }

        if (preg_match(self::FINANCE, $title)) {
            $this->add(15, 'Finance or economics role');

            return true;
        }

        if (preg_match(self::FINANCE, mb_substr($text, mb_strlen($title)))) {
            $this->add(-10, 'Mentions finance, but the title does not');

            return false;
        }

        $this->notFinance = true;
        $this->add(-25, 'Not a finance or economics role');

        return false;
    }

    private function kind(string $text): void
    {
        if (preg_match('/\b(industrial placement|placement year|year in industry|sandwich|work placement|placement student|12[- ]month placement|year[- ]long placement)\b/', $text)) {
            $this->add(15, 'Described as a placement or year in industry');
        } elseif (preg_match('/\bintern(ship)?\b/', $text)) {
            $this->add(5, 'Internship');
        }
    }

    /** @return array{0: bool, 1: ?string} Whether a June 2027 start is stated, and the wording found. */
    private function start(string $text): array
    {
        if (preg_match('/\bsummer\s*(of\s*)?(2027|\'27)\b/', $text, $m)) {
            $this->add(12, 'Summer 2027 start');

            return [true, $m[0]];
        }

        $june = $july = $other = null;

        foreach ($this->dates($text) as [$month, $year, $raw, $at]) {
            if (! $this->isStartDate($text, $at, strlen($raw))) {
                continue;
            }

            if ($year === 2027 && $month === 6) {
                $june ??= $raw;
            } elseif ($year === 2027 && $month === 7) {
                $july ??= $raw;
            } elseif ($year === 2027 || $year === 2026) {
                $other ??= $raw;
            }
        }

        if ($june !== null) {
            $this->add(15, 'Starts June 2027');

            return [true, $june];
        }

        if ($july !== null) {
            $this->add(0, 'Starts July 2027: ask if June is possible');

            return [false, $july];
        }

        if ($other !== null) {
            $this->add(-20, "Starts {$other}, outside 7 to 14 June 2027", hard: true);

            return [false, $other];
        }

        if (preg_match('/\b(start(ing|s)?( date)?:?\s+(asap|immediately|as soon as possible)|immediate start|asap start)\b/', $text, $m)) {
            $this->add(-20, 'Starts as soon as possible', hard: true);

            return [false, $m[0]];
        }

        $this->add(0, 'No start date given: ask the employer');

        return [false, null];
    }

    /**
     * Every month-and-year in the text: "June 2027", "jun. 2027", "June '27", "06/2027", "07/06/2027".
     *
     * @return list<array{0: int, 1: int, 2: string, 3: int}> month, year, matched text, byte offset
     */
    private function dates(string $text): array
    {
        $names = implode('|', array_keys(self::MONTHS));
        $found = [];

        preg_match_all("/\\b($names)\\.?,?\\s+(20\\d\\d|'\\d\\d)\\b/", $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($all as $m) {
            $year = str_starts_with($m[2][0], "'") ? 2000 + (int) substr($m[2][0], 1) : (int) $m[2][0];
            $found[] = [self::MONTHS[$m[1][0]], $year, $m[0][0], $m[0][1]];
        }

        preg_match_all('/\b(?:(?:0?[1-9]|[12]\d|3[01])\/)?(0?[1-9]|1[0-2])\/(20\d\d)\b/', $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($all as $m) {
            $found[] = [(int) $m[1][0], (int) $m[2][0], $m[0][0], $m[0][1]];
        }

        usort($found, fn ($a, $b) => $a[3] <=> $b[3]);

        return $found;
    }

    /**
     * Whether the nearest cue word in the same sentence says this date is the start
     * ("starting June 2027", "June 2027 start") rather than a closing, interview or
     * posting date ("applications open from October 2026").
     */
    private function isStartDate(string $text, int $at, int $length): bool
    {
        $before = substr($text, max(0, $at - 80), min($at, 80));
        $after = substr($text, $at + $length, 50);

        // Stay inside the sentence.
        if (preg_match('/^.*[.!?;]\s/s', $before, $cut)) {
            $before = substr($before, strlen($cut[0]));
        }
        $after = preg_split('/[.!?;]\s/', $after, 2)[0];

        // Group 1: start words. Group 2: "from"/"joining", weaker, so a nearer
        // "interviews" or "applications open" wins. Group 3: other dates.
        $cues = '/\b(?:(start|commenc|begin|intake)|(from|joining)|(clos|deadline|apply|interview|posted|applications? (?:open|close)|opens? (?:on|from|in)|opening date|assessment|submit))/';
        $best = null;

        foreach ([[$before, true], [$after, false]] as [$part, $isBefore]) {
            preg_match_all($cues, $part, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            foreach ($all as $m) {
                $isStart = isset($m[1]) && $m[1][1] !== -1 || isset($m[2]) && $m[2][1] !== -1;
                $weak = isset($m[2]) && $m[2][1] !== -1;
                $distance = ($isBefore ? strlen($part) - $m[0][1] : $m[0][1]) + ($weak ? 25 : 0);

                if ($best === null || $distance < $best[0] || ($distance === $best[0] && ! $isStart)) {
                    $best = [$distance, $isStart];
                }
            }
        }

        return $best !== null && $best[1];
    }

    /** @return array{0: bool, 1: ?string} Whether it lasts 30+ weeks, and the wording found. */
    private function duration(string $text): array
    {
        $not = self::NOT_LENGTH;

        if (preg_match("/\\b(1[0-8]|[7-9])\\s*[- ]?\\s*months?\\b$not/", $text, $m)
            || preg_match("/\\b(?:one|1)[- ]year\\b$not|\\byear[- ]long\\b|\\b(?:12|twelve)[- ]month\\b$not|\\bfull year\\b/", $text, $m)) {
            $months = is_numeric($m[1] ?? null) ? (int) $m[1] : 12;
            $this->add(15, $months >= 12 ? '12-month role' : "{$months}-month role (30+ weeks)");

            return [true, $m[0]];
        }

        if (preg_match("/\\b(3\\d|4\\d|5[0-2])[- ]?weeks?\\b$not/", $text, $m)) {
            $this->add(15, "{$m[1]}-week role (30+ weeks)");

            return [true, $m[0]];
        }

        $kinds = '(internship|placement|contract|programme|program|fixed[- ]term|role|scheme)';

        if (preg_match("/\\b([1-6])\\s*[- ]?\\s*months?\\s+$kinds\\b|\\b(\\d{1,2})\\s*[- ]?\\s*weeks?\\s+$kinds\\b|\\bsummer (internship|placement)\\b|\\bspring week\\b|\\binsight (week|day)s?\\b/", $text, $m)) {
            $weeks = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : null;

            if ($weeks === null || $weeks < 30) {
                $this->add(-30, "Too short: {$m[0]}", hard: true);

                return [false, $m[0]];
            }
        }

        if (preg_match('/\bpermanent\b/', $text)) {
            $this->add(0, 'Permanent role: ask about a 30-week placement');

            return [false, 'permanent'];
        }

        $this->add(0, 'Length not stated: ask the employer');

        return [false, null];
    }

    private function hours(string $text, ?string $hoursType, ?string $contractType): bool
    {
        $hoursType = mb_strtolower((string) $hoursType);
        $contractType = mb_strtolower((string) $contractType);

        // The contract form only: "smart casual" dress and "ad hoc analysis" are fine.
        if (preg_match('/\b(zero[- ]hours?|casual (contract|basis|worker|role|position)|ad[- ]hoc basis|bank (staff|worker) (contract|role))\b/', $text) || str_contains($contractType, 'casual')) {
            $this->add(-30, 'Zero-hours or casual contract', hard: true);

            return false;
        }

        if (str_contains($hoursType, 'part') || preg_match('/\bpart[- ]time\b/', $this->withoutVisaNotes($text)) && ! preg_match('/\bfull[- ]time\b/', $text)) {
            $this->add(-30, 'Part-time', hard: true);

            return false;
        }

        $perWeek = '/\b(\d{1,2}(?:\.\d)?)\s*(?:hours?|hrs)\s*(?:(?:per|a|each)\s*week|p\/?w)\b|\bhours\s*:?\s*(\d{1,2}(?:\.\d)?)\s*(?:per|a)\s*week\b/';

        if (preg_match_all($perWeek, $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($all as $m) {
                $hours = (float) (($m[1][0] ?? '') !== '' ? $m[1][0] : ($m[2][0] ?? 0));

                if ($hours > 0 && $hours < 30 && ! $this->nearVisaNote($text, $m[0][1])) {
                    $this->add(-30, "Only {$hours} hours a week", hard: true);

                    return false;
                }
            }
        }

        if (preg_match('/\btemporary\b/', $text) || str_contains($contractType, 'temp')) {
            $this->add(-10, 'Temporary contract');
        }

        if (str_contains($hoursType, 'full')
            || preg_match('/\bfull[- ]time\b|\b(3[0-9]|40)(\.5)?\s*(hours|hrs)\b|\bhours\s*:?\s*(3[0-9]|40)(\.5)?\b|\bmon(day)?\s*(-|to)\s*fri(day)?\b/', $text)) {
            $this->add(5, 'Full-time');

            return true;
        }

        return false;
    }

    /** "Student visa holders may only work 20 hours a week in term time" is about the visa, not the role. */
    private function nearVisaNote(string $text, int $at): bool
    {
        return (bool) preg_match('/\b(visa|term[- ]time|during term)\b/', substr($text, max(0, $at - 60), 120));
    }

    private function withoutVisaNotes(string $text): string
    {
        return implode('. ', array_filter(
            preg_split('/[.!?;]\s/', $text),
            fn ($sentence) => ! preg_match('/\b(visa|term[- ]time|during term)\b/', $sentence),
        ));
    }

    private function eligibility(string $text): void
    {
        $undergradOnly = '/\b(penultimate[- ]year|undergraduates? only|second[- ]year undergraduates?|currently in (your|the) (second|2nd) year|must be (a |an )?(current )?undergraduate|returning to (your |the )?final year|returning to (university|uni|your studies|study) (for|to complete) (a|your|the) final year|current(ly)? (studying )?(an? )?undergraduate (on|studying) a sandwich)\b/';

        foreach (preg_split('/[.!?;]\s/', $text) as $sentence) {
            if (preg_match($undergradOnly, $sentence, $m) && ! preg_match('/\b(msc|master\'?s|masters|postgraduate|graduates)\b/', $sentence)) {
                $this->add(-30, "Undergraduates only: \"{$m[0]}\"", hard: true);

                return;
            }
        }

        if (preg_match('/\b(postgraduate|msc|master\'?s|masters degree|graduate)\b/', $text)) {
            $this->add(10, 'Open to postgraduates or graduates');
        }
    }

    private function visa(string $text): ?string
    {
        if (preg_match('/\b(unrestricted right to work|full right to work|permanent right to work|indefinite (leave|right) to (remain|work)|without (any )?(time )?restrictions?|no visa restrictions|(must (have|hold)|requires?|required to have) (either )?(pre[- ])?settled( or pre[- ]settled)? status|(pre[- ])?settled status (is )?required|must not require (a )?visa|british or irish (citizen|national)s?)\b/', $text, $m)) {
            $this->add(-30, "Needs unrestricted right to work: \"{$m[0]}\"", hard: true);

            return $m[0];
        }

        if (preg_match('/\b(unable to|cannot|can\'t|do not|don\'t|will not) (offer |provide )?(visa )?sponsor(ship)?\b/', $text, $m)) {
            $this->add(0, 'No sponsorship (fine: a course placement needs none)');

            return $m[0];
        }

        if (preg_match('/\b(student visa|tier 4|international students? (welcome|are welcome|can apply))\b/', $text, $m)) {
            $this->add(8, 'Welcomes international or Student-visa applicants');

            return $m[0];
        }

        return null;
    }

    private function location(string $location): void
    {
        foreach (config('placement.preferred_locations', []) as $place) {
            if ($location !== '' && preg_match('/\b'.preg_quote(mb_strtolower($place), '/').'\b/', $location)) {
                $this->add(5, 'Preferred location');

                return;
            }
        }
    }

    private function add(int $points, string $text, bool $hard = false): void
    {
        $this->reasons[] = ['points' => $points, 'text' => $text];
        $this->hardFail = $this->hardFail || $hard;
    }
}
