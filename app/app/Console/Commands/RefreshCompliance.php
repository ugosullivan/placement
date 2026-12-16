<?php

namespace App\Console\Commands;

use App\Enums\PlacementStatus;
use App\Models\Placement;
use App\Services\Compliance\ComplianceScheduler;
use Illuminate\Console\Command;

class RefreshCompliance extends Command
{
    protected $signature = 'compliance:refresh';

    protected $description = 'Create BU tasks and pre-fill finished weeks in the hours log for placements with an offer';

    public function handle(ComplianceScheduler $scheduler): int
    {
        Placement::query()->where('status', PlacementStatus::Offer)->whereNotNull('start_on')
            ->each(fn (Placement $placement) => $scheduler->refresh($placement));

        return self::SUCCESS;
    }
}
