<?php

use Illuminate\Support\Facades\Schedule;

// Run by the "scheduler" container (php artisan schedule:work). Times are UTC.
// The hub pulls /api/hub/summary every 5 minutes and pushes new alerts to the phone.
Schedule::command('listings:fetch')->dailyAt('05:30')->withoutOverlapping(120);
Schedule::command('compliance:refresh')->dailyAt('06:00');
Schedule::command('sponsors:import')->weeklyOn(0, '04:00')->withoutOverlapping(60);
Schedule::command('companies:fetch')->weeklyOn(1, '04:30')->withoutOverlapping(60);
