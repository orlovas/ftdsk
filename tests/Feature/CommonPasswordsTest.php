<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Admin;
use App\Models\Album;
use App\Support\CommonPasswords;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommonPasswordsTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $id = $this->asDevice($this->device)
            ->postJson(route('app.albums.store'), ['title' => 'Galerija'])
            ->assertCreated()
            ->json('id');
        $this->album = Album::query()->findOrFail($id);
    }

    public function test_list_file_has_at_least_3000_entries_of_six_or_more_characters(): void
    {
        $path = CommonPasswords::path();
        $this->assertFileExists($path);

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertIsArray($lines);

        $entries = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $entries[] = $trimmed;
            $this->assertGreaterThanOrEqual(6, mb_strlen($trimmed, 'UTF-8'), "Entry too short: {$trimmed}");
        }

        $this->assertGreaterThanOrEqual(3000, count($entries));
    }

    public function test_lookup_matches_common_international_and_lithuanian_passwords_case_insensitively(): void
    {
        foreach (['password', 'PASSWORD', '123456', 'Vestuves', 'VESTUVĖS', "vestuve\u{0307}s", "VESTUVE\u{0307}S", 'Slaptažodis', 'QWERTY123456', '  Vestuves  '] as $common) {
            $this->assertTrue(CommonPasswords::contains($common), "Expected common password to match: {$common}");
        }

        foreach (['z9k2p7', 'z9k2p7m4q8w3', 'misku-takas-2026', "\x80\x81\x82\x83\x84\x85"] as $uncommon) {
            $this->assertFalse(CommonPasswords::contains($uncommon), "Unexpected match for: {$uncommon}");
        }
    }

    public function test_gallery_rejects_common_permanent_and_temporary_passwords_in_all_locales(): void
    {
        $account = $this->accountOf($this->device);
        $action = route('app.albums.access.update', ['album' => $this->album->id]);

        foreach ([Locales::default(), Locales::other(Locales::default())] as $locale) {
            $account->forceFill(['locale' => $locale])->save();
            $expected = __('ftdsk.access.password_common', [], $locale);

            foreach (['Password', 'VESTUVĖS'] as $common) {
                $this->asDevice($this->device)
                    ->post($action, ['mode' => 'password', 'password' => $common])
                    ->assertSessionHasErrors(['password' => $expected]);

                $this->asDevice($this->device)
                    ->post($action, ['mode' => 'temporary', 'temporary_password' => $common, 'temporary_days' => '7'])
                    ->assertSessionHasErrors(['temporary_password' => $expected]);
            }
        }

        $fresh = $this->album->fresh();
        $this->assertNotNull($fresh);
        $this->assertSame(AccessMode::Open, $fresh->access_mode);
        $this->assertNull($fresh->password_hash);
        $this->assertNull($fresh->temp_password_hash);
    }

    public function test_gallery_keeps_minimum_length_of_six_and_preserves_existing_hash_on_common_replacement(): void
    {
        $action = route('app.albums.access.update', ['album' => $this->album->id]);

        $this->asDevice($this->device)
            ->post($action, ['mode' => 'password', 'password' => 'z9k2p7'])
            ->assertSessionHasNoErrors();

        $this->asDevice($this->device)
            ->post($action, ['mode' => 'temporary', 'temporary_password' => 'v7n4r2', 'temporary_days' => '7'])
            ->assertSessionHasNoErrors();

        $fresh = $this->album->fresh();
        $this->assertNotNull($fresh);
        $this->assertTrue(Hash::check('z9k2p7', (string) $fresh->password_hash));
        $this->assertTrue(Hash::check('v7n4r2', (string) $fresh->temp_password_hash));

        $previousHash = $fresh->password_hash;
        $previousTempHash = $fresh->temp_password_hash;

        $this->asDevice($this->device)
            ->post($action, ['mode' => 'password', 'password' => 'Password'])
            ->assertSessionHasErrors(['password' => __('ftdsk.access.password_common')]);

        $this->asDevice($this->device)
            ->post($action, ['mode' => 'temporary', 'temporary_password' => 'Vestuves', 'temporary_days' => '7'])
            ->assertSessionHasErrors(['temporary_password' => __('ftdsk.access.password_common')]);

        $after = $this->album->fresh();
        $this->assertNotNull($after);
        $this->assertSame($previousHash, $after->password_hash);
        $this->assertSame($previousTempHash, $after->temp_password_hash);
    }

    public function test_admin_create_rejects_common_passwords_and_keeps_minimum_length_of_twelve(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt'])
            ->expectsQuestion('password', 'z9k2p7m4q8w')
            ->expectsOutputToContain('at least 12 characters')
            ->assertFailed();

        foreach (['QWERTY123456', '  QWERTY123456  ', 'Vestuves2026'] as $common) {
            $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt'])
                ->expectsQuestion('password', $common)
                ->expectsOutputToContain('too common')
                ->assertFailed();
        }

        $this->assertSame(0, Admin::query()->count());

        $this->artisan('ftdsk:admin-create', ['email' => 'owner@example.lt'])
            ->expectsQuestion('password', 'z9k2p7m4q8w3')
            ->expectsQuestion('password again', 'z9k2p7m4q8w3')
            ->assertSuccessful();

        $admin = Admin::query()->sole();
        $this->assertTrue(Hash::check('z9k2p7m4q8w3', $admin->password_hash));
    }
}
