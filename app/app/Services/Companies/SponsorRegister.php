<?php

namespace App\Services\Companies;

use App\Models\Company;
use App\Models\JobListing;
use App\Models\Sponsor;
use App\Support\CompanyName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Downloads the Home Office "Register of licensed sponsors: workers" CSV from
 * gov.uk, replaces the sponsors table with it, and tags matching companies
 * and roles. The CSV link changes daily, so it is looked up through the
 * gov.uk content API each time.
 */
class SponsorRegister
{
    public const PAGE = 'https://www.gov.uk/api/content/government/publications/register-of-licensed-sponsors-workers';

    public function csvUrl(): string
    {
        $json = Http::acceptJson()->timeout(30)->get(self::PAGE)->throw()->body();

        if (! preg_match('#https://assets\.publishing\.service\.gov\.uk/[^"\\\\]+?\.csv#', stripslashes($json), $m)) {
            throw new RuntimeException('No CSV link on the gov.uk sponsor register page.');
        }

        return $m[0];
    }

    /** @return int Rows imported. */
    public function import(?string $csvPath = null): int
    {
        if ($csvPath === null) {
            $csvPath = tempnam(sys_get_temp_dir(), 'sponsors');
            Http::timeout(180)->sink($csvPath)->get($this->csvUrl())->throw();
        }

        $handle = fopen($csvPath, 'r');
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle) ?: []);
        $nameAt = array_search('organisation name', $header, true);

        if ($nameAt === false) {
            throw new RuntimeException('Unexpected sponsor CSV header: '.implode(', ', $header));
        }

        $townAt = array_search('town/city', $header, true);
        $routeAt = array_search('route', $header, true);
        $count = 0;

        DB::transaction(function () use ($handle, $nameAt, $townAt, $routeAt, &$count): void {
            Sponsor::query()->delete();
            $batch = [];

            while (($row = fgetcsv($handle)) !== false) {
                $name = trim((string) ($row[$nameAt] ?? ''));

                if ($name === '') {
                    continue;
                }

                $batch[] = [
                    'name' => mb_substr($name, 0, 250),
                    'normalized_name' => mb_substr(CompanyName::normalize($name), 0, 250),
                    'town' => $townAt !== false ? mb_substr(trim((string) ($row[$townAt] ?? '')), 0, 250) : null,
                    'route' => $routeAt !== false ? mb_substr(trim((string) ($row[$routeAt] ?? '')), 0, 250) : null,
                ];

                if (count($batch) === 500) {
                    Sponsor::insert($batch);
                    $count += 500;
                    $batch = [];
                }
            }

            if ($batch) {
                Sponsor::insert($batch);
                $count += count($batch);
            }
        });

        fclose($handle);
        $this->tag();

        return $count;
    }

    /** Set is_sponsor on companies and roles from the current register. */
    public function tag(): void
    {
        $names = array_flip(Sponsor::query()->pluck('normalized_name')->all());

        Company::query()->select(['id', 'name', 'is_sponsor'])->chunkById(500, function ($companies) use ($names): void {
            foreach ($companies as $company) {
                $is = isset($names[CompanyName::normalize($company->name)]);

                if ($company->is_sponsor !== $is) {
                    Company::whereKey($company->id)->update(['is_sponsor' => $is]);
                }
            }
        });

        JobListing::query()->select(['id', 'company', 'is_sponsor'])->chunkById(500, function ($listings) use ($names): void {
            foreach ($listings as $listing) {
                $is = isset($names[CompanyName::normalize($listing->company)]);

                if ($listing->is_sponsor !== $is) {
                    JobListing::whereKey($listing->id)->update(['is_sponsor' => $is]);
                }
            }
        });
    }
}
