<?php

namespace App\Services\Jobs\Sources;

use App\Models\JobListing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reed jobseeker API (https://www.reed.co.uk/developers/jobseeker).
 * The API key is the basic-auth username. Search results carry only a snippet,
 * so new jobs get one extra details call for the full advert.
 */
class ReedSource implements JobSource
{
    private const BASE = 'https://www.reed.co.uk/api/1.0';

    public function name(): string
    {
        return 'reed';
    }

    public function enabled(): bool
    {
        return filled(config('placement.reed.key'));
    }

    public function fetch(): iterable
    {
        $seen = [];
        $detailsLeft = config('placement.reed.details_per_run');

        foreach (config('placement.searches') as $search) {
            try {
                $results = $this->http()->get(self::BASE.'/search', [
                    'keywords' => $search,
                    'resultsToTake' => 100,
                ])->throw()->json('results') ?? [];
            } catch (Throwable $e) {
                Log::warning('reed: search failed', ['search' => $search, 'error' => $e->getMessage()]);

                continue;
            }

            foreach ($results as $job) {
                $id = (string) ($job['jobId'] ?? '');

                if ($id === '' || isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $row = $this->map($job);

                // Full advert only for jobs not stored yet: keeps within Reed's limits.
                if ($detailsLeft > 0 && ! JobListing::where('source', 'reed')->where('external_id', $id)->exists()) {
                    $detailsLeft--;
                    $row = array_merge($row, $this->details($id));
                }

                yield $row;
            }
        }
    }

    private function map(array $job): array
    {
        return [
            'external_id' => (string) $job['jobId'],
            'title' => (string) ($job['jobTitle'] ?? ''),
            'company' => $job['employerName'] ?? null,
            'url' => $job['jobUrl'] ?? null,
            'location' => $job['locationName'] ?? null,
            'description' => $job['jobDescription'] ?? null,
            'salary_min' => isset($job['minimumSalary']) ? (int) $job['minimumSalary'] : null,
            'salary_max' => isset($job['maximumSalary']) ? (int) $job['maximumSalary'] : null,
            'posted_on' => self::date($job['date'] ?? null),
            'closing_on' => self::date($job['expirationDate'] ?? null),
        ];
    }

    /** Full advert text, hours and contract type from /jobs/{id}. */
    private function details(string $id): array
    {
        try {
            $job = $this->http()->get(self::BASE."/jobs/{$id}")->throw()->json() ?? [];
        } catch (Throwable $e) {
            Log::info('reed: details failed', ['id' => $id, 'error' => $e->getMessage()]);

            return [];
        }

        return array_filter([
            'description' => $job['jobDescription'] ?? null,
            'hours_type' => match (true) {
                ($job['fullTime'] ?? false) === true => 'full_time',
                ($job['partTime'] ?? false) === true => 'part_time',
                default => null,
            },
            'contract_type' => $job['contractType'] ?? null,
            'url' => $job['externalUrl'] ?? $job['jobUrl'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function http()
    {
        return Http::withBasicAuth((string) config('placement.reed.key'), '')
            ->acceptJson()
            ->timeout(20)
            ->retry(2, 1000, throw: false);
    }

    /** Reed dates are dd/mm/yyyy. */
    public static function date(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        return rescue(fn () => Carbon::createFromFormat('d/m/Y', $value)->toDateString(), null, report: false);
    }
}
