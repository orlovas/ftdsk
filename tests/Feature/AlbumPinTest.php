<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Album;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * PIN atsisiuntimui, fotografo pusė (D-446…D-449): stulpeliai, šifravimas ir forma ekrane „Prieiga prie galerijos“.
 */
class AlbumPinTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $id = $this->asDevice($this->device)->postJson(route('app.albums.store'), ['title' => 'Vestuvės'])->assertCreated()->json('id');
        $this->album = Album::query()->findOrFail($id);
    }

    public function test_a_new_gallery_has_no_pin_and_the_screen_says_so(): void
    {
        $album = $this->album->refresh();

        $this->assertNull($album->download_pin_encrypted);
        $this->assertFalse($album->pin_singles_free);
        $this->assertFalse($album->pin_web_free);
        $this->screen()->assertSee(__('pin.off'))->assertDontSee(__('pin.turn_off'))->assertDontSee('<details open', false);
    }

    public function test_the_migration_can_be_rolled_back_and_leaves_existing_galleries_without_a_pin(): void
    {
        $migration = require database_path('migrations/2026_12_22_000000_add_download_pin_to_albums.php');
        $columns = ['download_pin_encrypted', 'pin_singles_free', 'pin_web_free'];

        $migration->down();
        $this->assertSame([], array_intersect($columns, Schema::getColumnListing('albums')));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('albums', $columns));
        $this->assertNull($this->album->refresh()->download_pin_encrypted);
        $this->assertFalse($this->album->pin_singles_free);
    }

    public function test_the_pin_is_stored_encrypted_and_shown_only_to_the_photographer(): void
    {
        $this->save(['action' => 'save', 'pin' => '0427'])->assertSessionHasNoErrors()->assertSessionHas('pin_saved');

        $stored = (string) DB::table('albums')->where('id', $this->album->id)->value('download_pin_encrypted');
        $this->assertStringNotContainsString('0427', $stored);
        $this->assertSame('0427', Crypt::decryptString($stored));
        $this->assertSame('0427', $this->album->refresh()->download_pin_encrypted);
        $this->assertArrayNotHasKey('download_pin_encrypted', $this->album->toArray());

        $this->screen()->assertSee(__('pin.on', ['pin' => '0427']))->assertSee('value="0427"', false)->assertSee(__('pin.turn_off'));
    }

    public function test_only_four_digits_are_accepted_and_the_old_pin_stays(): void
    {
        $this->save(['action' => 'save', 'pin' => '1234']);

        foreach (['', '123', '12345', '12a4', '-123', '1.23', ' 123', '١٢٣٤', ['1234'], null] as $pin) {
            $this->save(['action' => 'save', 'pin' => $pin, 'pin_web_free' => '1'])
                ->assertSessionHasErrors(['pin' => __('pin.invalid', ['digits' => 4])]);
            $this->assertArrayNotHasKey('pin', (array) session('_old_input'));
        }

        $this->assertSame('1234', $this->album->refresh()->download_pin_encrypted);
        $this->assertFalse($this->album->pin_web_free);
    }

    public function test_after_an_error_the_ticked_settings_stay_ticked(): void
    {
        $this->followingRedirects();

        $this->asDevice($this->device)->from($this->screenUrl())
            ->post(route('app.albums.access.pin', ['album' => $this->album->id]), ['action' => 'save', 'pin' => '1', 'pin_web_free' => '1'])
            ->assertOk()
            ->assertSee(__('pin.invalid', ['digits' => 4]))
            ->assertSee('name="pin_web_free" value="1" checked', false)
            ->assertDontSee('name="pin_singles_free" value="1" checked', false);
    }

    public function test_the_random_button_ignores_the_field_and_gives_four_digits(): void
    {
        $this->save(['action' => 'random', 'pin' => 'ne skaičius'])->assertSessionHasNoErrors();

        $this->assertMatchesRegularExpression('/^[0-9]{4}$/', (string) $this->album->refresh()->download_pin_encrypted);
    }

    public function test_the_two_settings_are_saved_and_cleared(): void
    {
        $this->save(['action' => 'save', 'pin' => '1234', 'pin_singles_free' => '1', 'pin_web_free' => '1']);
        $this->assertTrue($this->album->refresh()->pin_singles_free);
        $this->assertTrue($this->album->pin_web_free);
        $this->screen()->assertSee('<details open', false)->assertSeeInOrder([
            'name="pin_singles_free" value="1" checked', 'name="pin_web_free" value="1" checked',
        ], false);

        $this->save(['action' => 'save', 'pin' => '1234']);
        $this->assertFalse($this->album->refresh()->pin_singles_free);
        $this->assertFalse($this->album->pin_web_free);
    }

    public function test_the_setting_names_the_sizes_by_their_purpose(): void
    {
        $this->screen()->assertSeeText('Nuotraukas telefonui ir socialiniams tinklams galima atsisiųsti be PIN, spausdinimui – tik su PIN');
    }

    public function test_saving_the_same_pin_keeps_the_stored_cipher_and_a_new_one_changes_it(): void
    {
        // Svečio leidimas remiasi šifru: išsaugojus tą patį PIN, įvedę svečiai neturi vesti iš naujo.
        $cipher = fn (): string => (string) DB::table('albums')->where('id', $this->album->id)->value('download_pin_encrypted');

        $this->save(['action' => 'save', 'pin' => '1234']);
        $first = $cipher();
        $this->save(['action' => 'save', 'pin' => '1234', 'pin_web_free' => '1']);
        $this->assertSame($first, $cipher());

        $this->save(['action' => 'save', 'pin' => '4321']);
        $this->assertNotSame($first, $cipher());
    }

    public function test_the_pin_is_turned_off(): void
    {
        $this->save(['action' => 'save', 'pin' => '1234']);
        $this->save(['action' => 'off', 'pin' => ''])->assertSessionHasNoErrors();

        $this->assertNull($this->album->refresh()->download_pin_encrypted);
    }

    public function test_an_unknown_action_changes_nothing(): void
    {
        $this->save(['pin' => '1234'])->assertSessionHasErrors('action');
        $this->save(['action' => 'kita', 'pin' => '1234'])->assertSessionHasErrors('action');

        $this->assertNull($this->album->refresh()->download_pin_encrypted);
    }

    public function test_changing_the_access_mode_leaves_the_pin_alone(): void
    {
        $this->save(['action' => 'save', 'pin' => '1234', 'pin_singles_free' => '1']);
        $this->asDevice($this->device)->post(route('app.albums.access.update', ['album' => $this->album->id]), ['mode' => 'closed'])->assertSessionHasNoErrors();

        $album = $this->album->refresh();
        $this->assertSame(AccessMode::Closed, $album->access_mode);
        $this->assertSame('1234', $album->download_pin_encrypted);
        $this->assertTrue($album->pin_singles_free);
    }

    public function test_only_the_owner_sets_the_pin(): void
    {
        $url = route('app.albums.access.pin', ['album' => $this->album->id]);

        $this->asDevice($this->signIn())->post($url, ['action' => 'random'])->assertNotFound();
        $this->asNewBrowser()->post($url, ['action' => 'random'])->assertUnauthorized();

        $this->assertNull($this->album->refresh()->download_pin_encrypted);
    }

    private function screenUrl(): string
    {
        return route('app.albums.access', ['album' => $this->album->id]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function screen(): TestResponse
    {
        return $this->asDevice($this->device)->get($this->screenUrl())->assertOk();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function save(array $data): TestResponse
    {
        return $this->asDevice($this->device)->post(route('app.albums.access.pin', ['album' => $this->album->id]), $data);
    }
}
