<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Tvarkaraščio užraktai. Nutraukta komanda (išleidimas, perkrovimas) savo užrakto nenuima, todėl numatytoji para (1440 min.)
 * reikštų, kad ji parą nebepaleidžiama ir niekas apie tai nepraneša.
 */
class ScheduleLocksTest extends TestCase
{
    private const int MAX_MINUTES = 120;

    public function test_a_killed_command_never_stays_locked_for_a_day(): void
    {
        $locked = collect(app(Schedule::class)->events())->filter(fn ($event): bool => $event->withoutOverlapping);
        $this->assertNotEmpty($locked);

        $tooLong = $locked->filter(fn ($event): bool => $event->expiresAt > self::MAX_MINUTES)
            ->map(fn ($event): string => $event->command.': '.$event->expiresAt)->values()->all();

        $this->assertSame([], $tooLong);
    }
}
