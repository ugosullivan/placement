<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Jobs\ListingImporter;
use App\Services\Jobs\Sources\AdzunaSource;
use App\Services\Jobs\Sources\AtsSource;
use App\Services\Jobs\Sources\JobSource;
use App\Services\Jobs\Sources\ReedSource;
use Illuminate\Console\Command;

class FetchListings extends Command
{
    protected $signature = 'listings:fetch {--source=* : reed, adzuna or ats (default: all)}';

    protected $description = 'Pull roles from Reed, Adzuna and company ATS boards, score them and shortlist the best';

    public function handle(ListingImporter $importer, AtsSource $ats): int
    {
        $this->detectAts($ats);

        /** @var list<JobSource> $sources */
        $sources = [app(ReedSource::class), app(AdzunaSource::class), $ats];
        $only = $this->option('source');

        foreach ($sources as $source) {
            if ($only && ! in_array($source->name(), $only, true)) {
                continue;
            }

            if (! $source->enabled()) {
                $this->warn("{$source->name()}: no API key, skipped");

                continue;
            }

            $before = $importer->counts;
            $importer->import($source);
            $this->info(sprintf('%s: %d new, %d updated, %d shortlisted', $source->name(),
                $importer->counts['new'] - $before['new'],
                $importer->counts['updated'] - $before['updated'],
                $importer->counts['shortlisted'] - $before['shortlisted']));
        }

        $this->info('Closed: '.$importer->closeStale());

        return self::SUCCESS;
    }

    /** Target firms with no ATS yet: guess their board from the name (a few per night). */
    private function detectAts(AtsSource $ats): void
    {
        Company::query()
            ->where('is_target', true)
            ->whereNull('ats')
            ->where(fn ($q) => $q->whereNull('ats_checked_at')->orWhere('ats_checked_at', '<', now()->subDays(30)))
            ->limit(10)
            ->get()
            ->each(function (Company $company) use ($ats): void {
                $found = $ats->detect($company->name);
                $company->forceFill([
                    'ats' => $found[0] ?? null,
                    'ats_slug' => $found[1] ?? null,
                    'ats_checked_at' => now(),
                    'ats_error' => $found ? null : 'No Greenhouse, Lever or Ashby board found',
                ])->save();

                if ($found) {
                    $this->info("{$company->name}: found on {$found[0]} as {$found[1]}");
                }
            });
    }
}
