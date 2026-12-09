<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Mail\LoginLink;
use App\Services\LoginLinkIssuer;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Number;
use Tests\TestCase;

/**
 * LOC1: vienas kalbų sąrašas ir vienas kalbos parinkimas (Locales). Svečio ir pradinio puslapio elgesį tikrina
 * GuestLocaleTest ir Landing/LandingTest; čia – tai, kas nauja: paskyros kalba kabinete ir laiškuose, sąrašo išvestinės.
 */
class LocaleCoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_comes_from_config_and_the_first_language_is_the_default(): void
    {
        config(['ftdsk.locales' => [
            'xx' => ['og' => 'xx_XX', 'date' => 'D'],
            'yy' => ['og' => 'yy_YY', 'date' => 'D'],
        ]]);

        $this->assertSame(['xx', 'yy'], Locales::all());
        $this->assertSame('xx', Locales::default());
        $this->assertSame('yy', Locales::other('xx'));
        $this->assertSame('xx', Locales::other('yy'));
        $this->assertSame('home', Locales::homeRoute('xx'));
        $this->assertSame('home.yy', Locales::homeRoute('yy'));
        $this->assertSame('yy_YY', Locales::og('yy'));
        $this->assertTrue(Locales::isSupported('yy'));
        $this->assertFalse(Locales::isSupported('lt'));
        $this->assertFalse(Locales::isSupported(null));
    }

    public function test_every_listed_language_is_a_reserved_first_path_segment(): void
    {
        // /en, /lt ... – pradinio puslapio adresai (routes/web.php): fotografo adresas jų užimti negali.
        foreach (Locales::all() as $locale) {
            $this->assertContains($locale, config('ftdsk.names.reserved'), $locale);
        }
    }

    public function test_accept_language_picks_the_best_listed_language_and_ties_go_to_the_default(): void
    {
        $this->assertSame(Locales::default(), GuestLocale::fromAcceptLanguage('fr-FR,fr;q=0.9'));
        $this->assertSame(Locales::other(Locales::default()), GuestLocale::fromAcceptLanguage('en-US,en;q=0.9,lt;q=0.5'));
        $this->assertSame(Locales::default(), GuestLocale::fromAcceptLanguage('en;q=0.5,lt;q=0.5'));
        $this->assertSame(Locales::default(), GuestLocale::fromAcceptLanguage('en;q=0'));
    }

    public function test_a_photographers_cabinet_follows_the_account_language_and_ignores_the_guest_cookie(): void
    {
        $device = $this->signIn();
        $other = Locales::other(Locales::default());

        $this->asDevice($device)
            ->withCookie(GuestLocale::cookieName(), $other)
            ->get(route('app.albums'))
            ->assertOk()
            ->assertSee('<html lang="'.Locales::default().'">', false);

        $this->accountOf($device)->forceFill(['locale' => $other])->save();

        $this->asDevice($device)
            ->get(route('app.albums'))
            ->assertOk()
            ->assertSee('<html lang="'.$other.'">', false);

        // Nežinoma kalba stulpelyje – numatytoji.
        $this->accountOf($device)->forceFill(['locale' => 'zz'])->save();

        $this->asDevice($device)
            ->get(route('app.albums'))
            ->assertOk()
            ->assertSee('<html lang="'.Locales::default().'">', false);
    }

    public function test_the_language_is_restored_after_the_request(): void
    {
        $device = $this->signIn();
        $this->accountOf($device)->forceFill(['locale' => Locales::other(Locales::default())])->save();
        $before = [App::getLocale(), Number::defaultLocale()];

        $this->asDevice($device)->get(route('app.albums'))->assertOk();

        $this->assertSame($before, [App::getLocale(), Number::defaultLocale()]);
    }

    public function test_letters_go_out_in_the_account_language(): void
    {
        Mail::fake();
        $other = Locales::other(Locales::default());
        $account = $this->accountOf($this->signIn());
        $account->forceFill(['email' => 'jonas@example.com'])->save();

        app(LoginLinkIssuer::class)->send('jonas@example.com');
        Mail::assertSent(LoginLink::class, fn (LoginLink $mail): bool => $mail->hasTo('jonas@example.com') && $mail->locale === null);

        $account->forceFill(['locale' => $other])->save();
        $this->travel(2)->minutes();
        app(LoginLinkIssuer::class)->send('jonas@example.com');
        Mail::assertSent(LoginLink::class, fn (LoginLink $mail): bool => $mail->locale === $other);

        $this->assertNull($account->refresh()->forceFill(['locale' => 'zz'])->preferredLocale());
    }
}
