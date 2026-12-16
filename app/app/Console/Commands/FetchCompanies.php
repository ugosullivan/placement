<?php

namespace App\Console\Commands;

use App\Services\Companies\CompaniesHouse;
use App\Services\Companies\SponsorRegister;
use Illuminate\Console\Command;

class FetchCompanies extends Command
{
    protected $signature = 'companies:fetch';

    protected $description = 'Find accounting and finance firms in the configured towns on Companies House';

    public function handle(CompaniesHouse $companiesHouse, SponsorRegister $register): int
    {
        if (! $companiesHouse->enabled()) {
            $this->warn('COMPANIES_HOUSE_API_KEY is not set, skipped.');

            return self::SUCCESS;
        }

        $this->info('Added '.$companiesHouse->fetch().' companies.');
        $register->tag();

        return self::SUCCESS;
    }
}
