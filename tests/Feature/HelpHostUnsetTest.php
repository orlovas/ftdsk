<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** FTDSK_HELP_HOST nenurodytas: programa elgiasi kaip anksčiau, net įjungus FTDSK_HELP_ENABLED. */
class HelpHostUnsetTest extends TestCase
{
    // Be pagalbos serverio „/pagalba“ patenka į galerijos maršrutą, o šis ieško paskyros duomenų bazėje.
    use RefreshDatabase;

    public function test_nothing_is_added_without_a_help_host(): void
    {
        config(['ftdsk.help.enabled' => true]);

        foreach (['pagalba', 'help'] as $path) {
            $this->withHeader('Accept-Language', 'en')->get('http://localhost/'.$path)
                ->assertNotFound()
                ->assertSee('<html lang="en">', false);
        }

        $this->get('http://localhost/login')->assertOk();
    }
}
