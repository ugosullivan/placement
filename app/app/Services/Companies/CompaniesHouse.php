<?php

namespace App\Services\Companies;

use App\Models\Company;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Companies House advanced search: active accounting and finance firms in the
 * configured towns, stored as leads for speculative applications.
 */
class CompaniesHouse
{
    private const URL = 'https://api.company-information.service.gov.uk/advanced-search/companies';

    public function enabled(): bool
    {
        return filled(config('placement.companies_house.key'));
    }

    /** @return int Companies added. */
    public function fetch(): int
    {
        $added = 0;
        $settings = config('placement.companies_house');

        foreach ($settings['locations'] as $location) {
            try {
                $items = Http::withBasicAuth((string) $settings['key'], '')
                    ->acceptJson()
                    ->timeout(30)
                    ->get(self::URL, [
                        'sic_codes' => implode(',', $settings['sic_codes']),
                        'location' => $location,
                        'company_status' => 'active',
                        'size' => $settings['per_location'],
                    ])->throw()->json('items') ?? [];
            } catch (Throwable $e) {
                Log::warning('companies-house: search failed', ['location' => $location, 'error' => $e->getMessage()]);

                continue;
            }

            foreach ($items as $item) {
                if (blank($item['company_number'] ?? null)) {
                    continue;
                }

                $company = Company::firstOrNew(['company_number' => $item['company_number']]);
                $added += $company->exists ? 0 : 1;

                $company->fill([
                    'name' => Str::title(Str::lower((string) ($item['company_name'] ?? $item['company_number']))),
                    'locality' => $item['registered_office_address']['locality'] ?? $location,
                    'postcode' => $item['registered_office_address']['postal_code'] ?? null,
                    'sic_codes' => $item['sic_codes'] ?? [],
                    'source' => $company->exists ? $company->source : 'companies_house',
                ])->save();
            }
        }

        return $added;
    }
}
