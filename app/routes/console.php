<?php

use Illuminate\Support\Facades\Schedule;

// Run by the "scheduler" container (php artisan schedule:work). Times are UTC.
// The hub pulls /api/hub/summary every 5 minutes and pushes new alerts to the phone.
Schedule::command('compliance:refresh')->dailyAt('06:00');
