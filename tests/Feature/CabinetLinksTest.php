<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Į tarifo ir adreso ekranus iš kabineto galima nueiti nuorodomis. Tarifas – tik atidarius pirkimą (D-492).
 */
class CabinetLinksTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
    }

    public function test_the_menu_leads_to_the_plan_when_purchase_is_open(): void
    {
        config(['ftdsk.billing.enabled' => true]);

        $this->asDevice($this->device)->get(route('app.profile'))->assertOk()
            ->assertSeeInOrder(['href="'.route('app.billing').'" >', __('ftdsk.nav.billing')], false);
    }

    public function test_the_plan_link_is_marked_as_current_on_the_plan_screen(): void
    {
        config(['ftdsk.billing.enabled' => true]);

        $this->asDevice($this->device)->get(route('app.billing'))->assertOk()
            ->assertSee('href="'.route('app.billing').'"  aria-current="page" >', false);
    }

    public function test_the_menu_has_no_plan_link_while_purchase_is_closed(): void
    {
        config(['ftdsk.billing.enabled' => false]);

        $this->asDevice($this->device)->get(route('app.profile'))->assertOk()
            ->assertDontSee('href="'.route('app.billing').'"', false);
    }

    public function test_the_profile_leads_to_the_address_screen(): void
    {
        $this->asDevice($this->device)->get(route('app.profile'))->assertOk()
            ->assertSee('href="'.route('app.slug').'">'.__('ftdsk.profile.address').'</a>', false);
    }
}
