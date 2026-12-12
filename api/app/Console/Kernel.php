<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('nvan:ewb-expiry-guard')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('nvan:poll-external-gps')->everyMinute()->withoutOverlapping();
        $schedule->command('nvan:prune-positions')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('nvan:fleet-compliance-alerts')->dailyAt('02:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
    }
}
