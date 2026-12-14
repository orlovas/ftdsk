<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use Illuminate\Support\Facades\Log;
use Tests\Support\FakeAlertChannel;
use Tests\TestCase;

class WarnNamesTest extends TestCase
{
    public function test_the_warning_goes_to_the_log_and_to_the_operator(): void
    {
        Log::spy();
        $channel = new FakeAlertChannel;
        $this->app->instance(AlertChannel::class, $channel);

        $this->artisan('ftdsk:warn-names')->assertSuccessful();

        Log::shouldHaveReceived('warning')->once();
        $this->assertCount(1, $channel->messages);
        $this->assertStringContainsString('subdomain', $channel->messages[0]);
    }
}
