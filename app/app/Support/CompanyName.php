<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Company and title normalising, so "ACME Ltd" and "Acme Limited" match. */
final class CompanyName
{
    private const SUFFIXES = ['limited', 'ltd', 'plc', 'llp', 'lp', 'llc', 'inc', 'uk', 'group', 'holdings', 'co', 'company', 'the', 'and', 'services'];

    public static function normalize(?string $name): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $name)), -1, PREG_SPLIT_NO_EMPTY);

        return implode(' ', array_diff($words, self::SUFFIXES));
    }

    /** Title without noise words, for spotting the same role on two boards. */
    public static function normalizeTitle(?string $title): string
    {
        $title = preg_replace('/\(.*?\)|\b20\d\d\b|[-–|].*$/u', ' ', Str::lower((string) $title));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $title));
    }
}
