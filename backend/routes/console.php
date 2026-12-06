<?php

use Illuminate\Support\Facades\Schedule;

/*
| Run `php artisan schedule:work` locally, or a cron entry calling
| `php artisan schedule:run` every minute in production.
*/

Schedule::command('fleetflow:monitor-documents')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('fleetflow:monitor-trips')->everyMinute()->withoutOverlapping();
Schedule::command('fleetflow:monitor-maintenance')->dailyAt('06:15')->withoutOverlapping();
