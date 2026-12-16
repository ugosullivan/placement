<?php

namespace App\Services\Jobs\Sources;

use App\Support\PlainText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adzuna search API for Great Britain (https://developer.adzuna.com).
 * Descriptions are truncated by Adzuna, so these roles score less precisely.
 */
class AdzunaSource implements JobSource
{
    private const BASE = 'https://api.adzuna.com/v1/api/jobs/gb/search';

    public function name(): string
    {
        return 'adzuna';
    }

    public function enabled(): bool
    {
        return filled(config('placement.adzuna.app_id')) && filled(config('placement.adzuna.app_key'));
    }

    public function fetch(): iterable
    {
        $seen = [];

        foreach (config('placement.searches') as $search) {
            for ($page = 1; $page <= config('placement.adzuna.pages'); $page++) {
                try {
                    $results = Http::acceptJson()->timeout(20)->retry(2, 1000, throw: false)
                        ->get(self::BASE."/{$page}", [
                            'app_id' => config('placement.adzuna.app_id'),
                            'app_key' => config('placement.adzuna.app_key'),
                            'what' => $search,
                            'results_per_page' => 50,
                            'max_days_old' => 45,
                            'content-type' => 'application/json',
                        ])->throw()->json('results') ?? [];
                } catch (Throwable $e) {
                    Log::warning('adzuna: search failed', ['search' => $search, 'error' => $e->getMessage()]);

                    break;
                }

                foreach ($results as $job) {
                    $id = (string) ($job['id'] ?? '');

                    if ($id !== '' && ! isset($seen[$id])) {
                        $seen[$id] = true;

                        yield $this->map($job);
                    }
                }

                if (count($results) < 50) {
                    break;
                }
            }
        }
    }

    private function map(array $job): array
    {
        return [
            'external_id' => (string) $job['id'],
            'title' => PlainText::from($job['title'] ?? ''),
            'company' => $job['company']['display_name'] ?? null,
            'url' => $job['redirect_url'] ?? null,
            'location' => $job['location']['display_name'] ?? null,
            'description' => PlainText::from($job['description'] ?? ''),
            'salary_min' => isset($job['salary_min']) ? (int) $job['salary_min'] : null,
            'salary_max' => isset($job['salary_max']) ? (int) $job['salary_max'] : null,
            'contract_type' => $job['contract_type'] ?? null,
            'hours_type' => $job['contract_time'] ?? null,
            'posted_on' => isset($job['created']) ? rescue(fn () => Carbon::parse($job['created'])->toDateString(), null, report: false) : null,
        ];
    }
}
