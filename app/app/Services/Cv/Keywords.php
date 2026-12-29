<?php

namespace App\Services\Cv;

use App\Support\PlainText;
use Illuminate\Support\Str;

/**
 * Finds the words in a job advert that matter for a finance/economics CV:
 * known skills and tools first, then words the advert repeats.
 */
class Keywords
{
    /** Skills and tools worth matching, longest first so phrases win over single words. */
    public const TERMS = [
        'financial modelling', 'financial modeling', 'financial reporting', 'financial analysis', 'management accounts',
        'variance analysis', 'accounts payable', 'accounts receivable', 'purchase ledger', 'sales ledger', 'month end',
        'month-end', 'year end', 'year-end', 'cash flow', 'due diligence', 'data analysis', 'data visualisation',
        'attention to detail', 'stakeholder management', 'problem solving', 'time management', 'uk gaap', 'power bi',
        'google sheets', 'pivot tables', 'balance sheet', 'profit and loss', 'p&l', 'forecasting', 'budgeting',
        'reconciliation', 'reconciliations', 'bookkeeping', 'audit', 'auditing', 'tax', 'vat', 'payroll', 'ifrs',
        'econometrics', 'regression', 'statistics', 'statistical', 'valuation', 'treasury', 'compliance', 'risk',
        'excel', 'vba', 'sql', 'python', 'stata', 'eviews', 'tableau', 'sap', 'xero', 'sage', 'quickbooks', 'oracle',
        'bloomberg', 'refinitiv', 'kpi', 'kpis', 'reporting', 'analysis', 'analytical', 'research', 'modelling',
        'communication', 'teamwork', 'presentation', 'presentations', 'aca', 'acca', 'cima', 'cfa', 'economics',
        'macroeconomic', 'microeconomic', 'investment', 'portfolio', 'credit', 'pricing', 'invoicing', 'expenses',
    ];

    /** Themes used to match a bullet to an advert even when the exact words differ. */
    public const THEMES = [
        'analysis' => ['analys', 'insight', 'trend', 'research', 'investigat', 'evaluat', 'assess'],
        'excel' => ['excel', 'spreadsheet', 'pivot', 'vlookup', 'xlookup', 'vba', 'macro', 'google sheets'],
        'data' => ['data', 'sql', 'python', 'power bi', 'tableau', 'dashboard', 'stata', 'eviews', 'r studio', 'rstudio'],
        'accounting' => ['account', 'ledger', 'reconcil', 'bookkeep', 'invoice', 'payable', 'receivable', 'month end', 'month-end', 'journal', 'xero', 'sage', 'quickbooks', 'vat', 'tax', 'payroll'],
        'audit' => ['audit', 'compliance', 'control', 'assurance', 'sampling', 'testing'],
        'economics' => ['econom', 'regression', 'econometric', 'forecast', 'macroecon', 'microecon', 'inflation', 'gdp', 'policy'],
        'finance' => ['financ', 'budget', 'cash', 'valuation', 'invest', 'portfolio', 'profit', 'revenue', 'cost', 'p&l'],
        'reporting' => ['report', 'kpi', 'presentation', 'present', 'board', 'management information'],
        'communication' => ['communicat', 'stakeholder', 'client', 'customer', 'liais', 'team', 'collaborat'],
        'leadership' => ['led ', 'leading', 'leader', 'supervis', 'mentor', 'trained', 'training', 'organised', 'organising'],
    ];

    /** Soft-skill themes appear in almost every advert, so they count half. */
    private const THEME_WEIGHTS = ['communication' => 0.5, 'leadership' => 0.5];

    /** A bullet about real finance work beats an admin one when the advert words tie. */
    private const DOMAIN_THEMES = ['accounting', 'audit', 'finance', 'economics', 'data', 'excel', 'analysis', 'reporting'];

    /** Words that would stem badly, mapped to the stem to match. */
    private const STEMS = ['analysis' => 'analy', 'analytical' => 'analy', 'statistics' => 'statistic', 'statistical' => 'statistic'];

    private const STOPWORDS = [
        'about', 'above', 'after', 'again', 'also', 'apply', 'applicants', 'application', 'able', 'based', 'being', 'benefits',
        'business', 'candidate', 'candidates', 'company', 'could', 'description', 'each', 'experience', 'from', 'have',
        'into', 'including', 'join', 'just', 'looking', 'more', 'most', 'must', 'only', 'opportunity', 'other', 'over',
        'please', 'role', 'salary', 'some', 'such', 'team', 'than', 'that', 'their', 'them', 'then', 'there', 'these',
        'they', 'this', 'those', 'through', 'very', 'want', 'well', 'were', 'what', 'when', 'where', 'which', 'while',
        'will', 'with', 'within', 'work', 'working', 'would', 'year', 'years', 'your', 'you', 'our', 'ours', 'we', 'are',
        'the', 'and', 'for', 'per', 'can', 'all', 'any', 'how', 'who', 'why', 'has', 'had', 'its', 'was', 'not', 'but',
        'ideal', 'successful', 'required', 'requirements', 'skills', 'great', 'strong', 'good', 'excellent', 'ability',
        'across', 'part', 'time', 'full', 'week', 'month', 'months', 'start', 'date', 'location', 'office', 'help',
        'make', 'make', 'need', 'offer', 'provide', 'support', 'ensure', 'various', 'wide', 'range', 'like', 'take',
        'news', 'jobs', 'job', 'click', 'here', 'should', 'may', 'new', 'day', 'days', 'people', 'hours', 'contract',
        'placement', 'placements', 'industrial', 'intern', 'interns', 'internship', 'internships', 'analyst', 'analysts', 'colleague',
        'colleagues', 'group', 'client', 'clients', 'firm', 'firms', 'graduate', 'graduates', 'student', 'students',
        'industry', 'teams', 'department', 'organisation', 'organization', 'opportunities', 'development', 'members',
        'member', 'employer', 'employees', 'environment', 'career', 'training', 'learn', 'learning', 'value', 'values',
    ];

    /** @return list<string> The known skills and tools the text names. */
    public static function skills(?string $text): array
    {
        $text = self::clean($text);
        $found = array_values(array_filter(self::TERMS, fn (string $term) => self::has($text, $term)));
        $found = array_values(array_unique(array_map(fn ($t) => match ($t) {
            'auditing' => 'audit',
            'presentations' => 'presentation',
            'kpis' => 'kpi',
            'statistical' => 'statistics',
            'reconciliations' => 'reconciliation',
            default => str_replace(['-', 'modeling'], [' ', 'modelling'], $t),
        }, $found)));

        return $found;
    }

    /** @return list<string> Advert keywords, most important first (at most $limit). */
    public static function extract(?string $text, int $limit = 25): array
    {
        $found = self::skills($text);
        $text = self::clean($text);

        // Words the advert repeats that are not in the dictionary.
        $counts = array_count_values(array_filter(
            preg_split('/[^a-z&]+/', $text, -1, PREG_SPLIT_NO_EMPTY),
            fn (string $word) => mb_strlen($word) >= 4 && ! in_array($word, self::STOPWORDS, true),
        ));
        arsort($counts);

        foreach ($counts as $word => $count) {
            if ($count < 2 || count($found) >= $limit) {
                break;
            }

            if (! collect($found)->contains(fn ($term) => str_contains($term, $word) || str_contains($word, $term))) {
                $found[] = $word;
            }
        }

        return array_slice($found, 0, $limit);
    }

    /** @return list<string> Themes the text touches. */
    public static function themes(?string $text): array
    {
        $text = self::clean($text);

        return array_keys(array_filter(self::THEMES, fn (array $stems) => collect($stems)->contains(
            fn ($stem) => preg_match('/(?<![a-z])'.preg_quote($stem, '/').'/', $text),
        )));
    }

    /** How well a piece of CV text matches an advert's keywords and themes. */
    public static function relevance(string $text, array $keywords, array $themes): float
    {
        $clean = self::clean($text);
        $hits = count(array_filter($keywords, fn ($keyword) => self::has($clean, $keyword)));
        $own = self::themes($clean);
        $themeHits = collect(array_intersect($own, $themes))->sum(fn ($theme) => self::THEME_WEIGHTS[$theme] ?? 1);
        $domain = array_intersect($own, self::DOMAIN_THEMES) !== [] ? 0.75 : 0;

        return $hits * 2 + $themeHits + $domain + (preg_match('/\d/', $text) ? 0.5 : 0); // numbers make a bullet stronger
    }

    /** Whether the text uses the term or another form of it ("reconciled" for "reconciliation"). */
    public static function has(string $cleanText, string $term): bool
    {
        $words = array_map(fn ($word) => self::wordPattern($word), explode(' ', str_replace('-', ' ', $term)));

        return (bool) preg_match('/(?<![a-z])'.implode('\\s+', $words).'(?![a-z])/', $cleanText);
    }

    /** Words of six letters or more match any ending on their stem; short words ("tax", "vat") match exactly. */
    private static function wordPattern(string $word): string
    {
        if (isset(self::STEMS[$word])) {
            return preg_quote(self::STEMS[$word], '/').'[a-z]*';
        }

        if (mb_strlen($word) < 6 || ! preg_match('/^[a-z]+$/', $word)) {
            return preg_quote($word, '/');
        }

        foreach (['iations', 'iation', 'ations', 'ation', 'ments', 'ment', 'lling', 'ling', 'ings', 'ing', 'ies', 'ed', 'es', 's'] as $suffix) {
            if (str_ends_with($word, $suffix) && mb_strlen($word) - mb_strlen($suffix) >= 5) {
                $word = mb_substr($word, 0, -mb_strlen($suffix));
                if ($suffix === 'lling') {
                    $word .= 'l';
                }
                break;
            }
        }

        return preg_quote($word, '/').'[a-z]*';
    }

    public static function clean(?string $text): string
    {
        $text = Str::lower(PlainText::from($text));

        return trim(preg_replace('/\s+/', ' ', str_replace('-', ' ', $text)));
    }
}
