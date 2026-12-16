<?php

namespace App\Console\Commands;

use App\Services\Companies\SponsorRegister;
use Illuminate\Console\Command;

class ImportSponsors extends Command
{
    protected $signature = 'sponsors:import {file? : a local CSV instead of downloading from gov.uk}';

    protected $description = 'Import the Home Office register of licensed sponsors and tag companies and roles';

    public function handle(SponsorRegister $register): int
    {
        $count = $register->import($this->argument('file'));
        $this->info("Imported {$count} sponsors.");

        return self::SUCCESS;
    }
}
