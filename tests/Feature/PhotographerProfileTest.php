<?php

namespace Tests\Feature;

use App\Models\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B-02, PR 4: fotografo nustatymai – vardas, svetainė, Instagram, nuoroda užsakymui. Juos mato svečiai, todėl įrašyti
 * galima tik http(s) nuorodą arba Instagram vardą.
 */
class PhotographerProfileTest extends TestCase
{
    use RefreshDatabase;

    private const FIELDS = ['display_name', 'website_url', 'instagram', 'booking_url'];

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
    }

    public function test_a_new_account_has_nothing_filled_in(): void
    {
        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->stored($this->account));

        $this->asDevice($this->device)->get(route('app.profile'))
            ->assertOk()
            ->assertSee(__('ftdsk.profile.title'))
            ->assertSee('name="booking_url"', false);
    }

    public function test_the_profile_is_closed_to_a_browser_without_a_device(): void
    {
        $this->asNewBrowser()->get(route('app.profile'))->assertUnauthorized();
        $this->asNewBrowser()->post(route('app.profile.update'), ['display_name' => 'Svetimas'])->assertUnauthorized();

        $this->assertNull($this->account->fresh()->display_name);
    }

    public function test_saving_adds_the_scheme_drops_the_at_sign_and_changes_only_the_own_account(): void
    {
        $other = $this->accountOf($this->signIn());

        $this->save([
            'display_name' => '  Ona Žėrutė  ',
            'website_url' => 'www.zerute.lt',
            'instagram' => '@ona.foto_lt',
            'booking_url' => 'http://zerute.lt/uzsakymas?tipas=vestuvės#forma',
        ])->assertRedirect(route('app.profile'))->assertSessionHasNoErrors();

        $this->assertSame([
            'display_name' => 'Ona Žėrutė',
            'website_url' => 'https://www.zerute.lt',
            'instagram' => 'ona.foto_lt',
            'booking_url' => 'http://zerute.lt/uzsakymas?tipas=vestuvės#forma',
        ], $this->stored($this->account));
        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->stored($other));

        $this->asDevice($this->device)->get(route('app.profile'))->assertSee('value="ona.foto_lt"', false);
    }

    public function test_emptied_fields_become_null_again(): void
    {
        $this->account->forceFill([
            'display_name' => 'Ona',
            'website_url' => 'https://zerute.lt',
            'instagram' => 'ona',
            'booking_url' => 'https://zerute.lt/u',
        ])->save();

        $this->save(['display_name' => '', 'website_url' => '  ', 'instagram' => '@', 'booking_url' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->stored($this->account));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refusedLinks(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'javascript su didžiosiomis' => ['JavaScript:alert(1)'],
            'javascript, panašus į adresą' => ['javascript://jonas.lt/%0Aalert(1)'],
            'tabuliacija schemoje' => ["java\tscript:alert(1)"],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'file' => ['file:///etc/passwd'],
            'ftp' => ['ftp://jonas.lt'],
            'mailto' => ['mailto:jonas@example.com'],
            'tel' => ['tel:+37060000000'],
            'el. paštas' => ['jonas@example.com'],
            'telefonas' => ['+37060000000'],
            'telefonas su tarpais' => ['8 600 00000'],
            'skaičius vietoj domeno' => ['http://37060000000'],
            'IP adresas' => ['http://127.0.0.1/'],
            'be galūnės' => ['http://localhost'],
            'vardas prieš domeną' => ['https://jonas.lt@evil.example'],
            'be schemos, su „//“' => ['//evil.example'],
            'atvirkštinis brūkšnys' => ['https://evil.example\\@jonas.lt'],
            'kabutė' => ['https://jonas.lt/"onmouseover="alert(1)'],
            'tarpas viduje' => ['https://jonas.lt/a b'],
            'nauja eilutė viduje' => ["https://jonas.lt/a\njavascript:alert(1)"],
            'kirilicos „е“ domene' => ["https://z\u{0435}rute.lt"],
            'į lotynišką panaši raidė domene' => ["https://\u{0251}pple.com"],
            'nematomas ženklas domene' => ["https://zeru\u{034F}te.lt"],
            'tuščia raidė domene' => ["https://zeru\u{3164}te.lt"],
            'rašymo krypties ženklas kelyje' => ["https://jonas.lt/\u{202E}gpj.exe"],
            'prievadas' => ['https://jonas.lt:99999'],
            'per ilgas' => ['https://jonas.lt/'.str_repeat('a', 239)],
            'masyvas' => [['https://jonas.lt']],
        ];
    }

    #[DataProvider('refusedLinks')]
    public function test_anything_but_a_web_address_is_refused_for_both_links(mixed $link): void
    {
        foreach (['website_url' => 'website_invalid', 'booking_url' => 'booking_invalid'] as $field => $message) {
            $this->save(['display_name' => 'Ona', $field => $link])
                ->assertRedirect(route('app.profile'))
                ->assertSessionHasErrors([$field => __('ftdsk.profile.'.$message)]);
        }

        // Su viena klaida neįrašoma niekas, ir geras laukelis.
        $this->assertSame(array_fill_keys(self::FIELDS, null), $this->stored($this->account));
    }

    public function test_ordinary_addresses_are_accepted_as_typed(): void
    {
        $addresses = [
            'https://žėrutė.lt',
            'https://ona-foto.lt/kainos',
            'https://book.studija.zerute.lt/a?b=1#c',
            'https://müller-foto.de',
            'https://xn--rutis-gva9s.xn--p1ai',
            'HTTPS://Zerute.LT',
        ];

        foreach ($addresses as $address) {
            $this->save(['website_url' => $address])->assertSessionHasNoErrors();

            $this->assertSame($address, $this->account->fresh()->website_url);
        }
    }

    public function test_the_longest_link_that_fits_the_column_is_accepted(): void
    {
        $link = 'https://jonas.lt/'.str_repeat('a', 238);

        $this->save(['website_url' => $link])->assertSessionHasNoErrors();

        $this->assertSame($link, $this->account->fresh()->website_url);
    }

    public function test_only_an_account_name_is_accepted_for_instagram(): void
    {
        $refused = ['https://instagram.com/ona', 'javascript:alert(1)', 'ona foto', '../ona', '.ona', 'ona.', '@@ona', 'ona/p/1', str_repeat('a', 31), ['ona']];

        foreach ($refused as $name) {
            $this->save(['instagram' => $name])
                ->assertSessionHasErrors(['instagram' => __('ftdsk.profile.instagram_invalid')]);
        }

        $this->assertNull($this->account->fresh()->instagram);

        $this->save(['instagram' => str_repeat('a', 30)])->assertSessionHasNoErrors();
        $this->assertSame(str_repeat('a', 30), $this->account->fresh()->instagram);
    }

    public function test_a_name_that_does_not_fit_one_line_of_the_column_is_refused(): void
    {
        foreach ([str_repeat('ą', 101), "Ona\nPetraitė", "Ona\u{2028}Petraitė", "Ona\u{202E}Petraitė", ['Ona']] as $name) {
            $this->save(['display_name' => $name])
                ->assertSessionHasErrors(['display_name' => __('ftdsk.profile.display_name_invalid', ['max' => 100])]);
        }

        $this->assertNull($this->account->fresh()->display_name);

        $this->save(['display_name' => str_repeat('ą', 100)])->assertSessionHasNoErrors();
    }

    public function test_after_a_refusal_the_form_keeps_what_was_typed(): void
    {
        $this->asDevice($this->device)->from(route('app.profile'))->followingRedirects()
            ->post(route('app.profile.update'), ['display_name' => 'Ona', 'booking_url' => 'jonas@example.com'])
            ->assertOk()
            ->assertSee('value="Ona"', false)
            ->assertSee('value="jonas@example.com"', false)
            ->assertSee(__('ftdsk.profile.booking_invalid'));
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function save(array $fields): mixed
    {
        return $this->asDevice($this->device)->from(route('app.profile'))->post(route('app.profile.update'), $fields);
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(Account $account): array
    {
        return $account->fresh()->only(self::FIELDS);
    }
}
