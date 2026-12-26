<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paskyros puslapiai (layouts/account-form): antraštė kaip albumo ekrano ir ne daugiau kaip vienas juodas mygtukas.
 */
class AccountFormPagesTest extends TestCase
{
    use RefreshDatabase;

    /** Puslapis ir jo pavadinimas. */
    private const array PAGES = [
        'app.trash' => 'ftdsk.albums.trash.title',
        'app.devices' => 'ftdsk.devices.title',
        'app.lightroom' => 'lightroom.title',
        'app.export' => 'export.title',
    ];

    public function test_pages_share_the_header_and_have_at_most_one_black_button(): void
    {
        $device = $this->signIn();
        $this->accountOf($device)->forceFill(['email' => 'ona@example.test'])->save();

        foreach (self::PAGES as $route => $title) {
            $html = (string) $this->asDevice($device)->get(route($route))->assertOk()
                ->assertSee('<h1 class="album__title display-font">'.__($title).'</h1>', false)
                ->getContent();

            $this->assertLessThanOrEqual(1, preg_match_all('/class="button(?! button--)[ "]/', $html), $route);
        }
    }

    /** Failų sąrašas gali būti ilgas: klaida po juo liktų nematoma. */
    public function test_an_export_error_and_its_progress_are_above_the_files(): void
    {
        $device = $this->signIn();
        $this->accountOf($device)->forceFill(['email' => null])->save();

        $this->asDevice($device)->followingRedirects()->post(route('app.export.store'))
            ->assertSeeInOrder(['form__notes', 'role="alert">'.__('export.email_required'), 'id="export-new"'], false);
    }

    public function test_the_current_device_is_apart_from_the_others(): void
    {
        $device = $this->signIn();
        $row = $this->accountOf($device)->deviceSessions()->firstOrFail();
        $row->forceFill(['user_agent' => 'Dabartinis'])->save();

        $this->asDevice($device)->get(route('app.devices'))->assertSee(__('ftdsk.devices.current'))->assertDontSee(__('ftdsk.devices.others'));

        $other = $row->replicate();
        $other->forceFill(['token_hash' => str_repeat('a', 64), 'user_agent' => 'Kitas', 'last_seen_at' => now()])->save();

        $this->asDevice($device)->get(route('app.devices'))
            ->assertSeeInOrder([__('ftdsk.devices.current'), 'Dabartinis', __('ftdsk.devices.others'), 'Kitas']);
    }
}
