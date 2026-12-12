<?php

namespace Tests\Unit\Console;

use App\Console\Kernel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as KernelContract;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Verifies Kernel::schedule() registers NVAN FleetOS compliance cron tasks
 * executed via go-crond (`php artisan schedule:run`).
 */
class KernelTest extends TestCase
{
    public function test_the_application_schedules_nvan_ewb_expiry_guard(): void
    {
        $kernel = $this->app->make(KernelContract::class);
        $this->assertInstanceOf(Kernel::class, $kernel);

        $schedule = new Schedule();

        $method = new ReflectionMethod($kernel, 'schedule');
        $method->setAccessible(true);
        $method->invoke($kernel, $schedule);

        $events = $schedule->events();
        $this->assertCount(4, $events);
        $this->assertStringContainsString('nvan:ewb-expiry-guard', (string) $events[0]->command);
        $this->assertSame('*/15 * * * *', $events[0]->expression);
        $this->assertStringContainsString('nvan:poll-external-gps', (string) $events[1]->command);
        $this->assertSame('* * * * *', $events[1]->expression);
        $this->assertStringContainsString('nvan:prune-positions', (string) $events[2]->command);
        $this->assertSame('*/15 * * * *', $events[2]->expression);
        $this->assertStringContainsString('nvan:fleet-compliance-alerts', (string) $events[3]->command);
        $this->assertSame('0 2 * * *', $events[3]->expression);
    }
}
