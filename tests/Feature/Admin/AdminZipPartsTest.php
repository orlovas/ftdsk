<?php

namespace Tests\Feature\Admin;

use App\Enums\ZipPartState;
use App\Models\Album;
use App\Models\ZipPart;
use App\Services\AdminTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WithoutThemeSwitch;
use Tests\TestCase;

/**
 * C5: ZIP dalių ekranas – tik skaitymas, „Ilgai“ po 60 min. būsenoje „building“, naujausi viršuje,
 * puslapiavimas po 50, be objekto raktų ir slaptažodžių maišų, jokių veiksmų ir žurnalo įrašų.
 */
class AdminZipPartsTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;
    use WithoutThemeSwitch;

    public function test_without_login_zip_parts_send_to_the_login_page(): void
    {
        $this->get('/admin/zip-parts')->assertRedirect('/admin/login');
    }

    public function test_the_row_shows_album_number_state_bytes_files_epoch_and_times(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        // Laikai žinomi: 10:00 UTC žiemą Vilniuje yra 12:00 (DisplayTime).
        $this->zipPart($album, ZipPartState::Ready, number: 2, bytes: 987654, files: 42, epoch: 3, createdAt: '2026-12-01 09:00:00', updatedAt: '2026-12-01 10:00:00');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/zip-parts')
            ->assertOk()
            ->assertSeeInOrder([
                'Vestuvės',
                '2',
                'original',
                'ready',
                '987654',
                '42',
                '3',
                '2026-12-01 11:00',
                '2026-12-01 12:00',
            ])
            ->assertSee('href="'.route('admin.zip-parts').'"', false);
    }

    public function test_building_older_than_sixty_minutes_is_marked_long(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');

        // 61 min. būsenoje „building“ – turi būti pažymėta „Ilgai“.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 1,
            createdAt: now()->subMinutes(61)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(61)->format('Y-m-d H:i:s'),
        );
        // 59 min. – dar ne „Ilgai“.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 2,
            createdAt: now()->subMinutes(59)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(59)->format('Y-m-d H:i:s'),
        );
        // Perstatyta iš „stale“: created_at prieš 2 val., bet updated_at prieš 10 min. – dar ne „Ilgai“.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 3,
            createdAt: now()->subHours(2)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(10)->format('Y-m-d H:i:s'),
        );

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin/zip-parts')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, __('admin.zip_parts.long')));
        $this->assertStringContainsString('building <span class="error">'.e((string) __('admin.zip_parts.long')).'</span>', $html);

        // Kitos būsenos net ir po 2 val. nepažymimos „Ilgai“.
        ZipPart::query()->delete();
        $old = now()->subHours(2)->format('Y-m-d H:i:s');
        $this->zipPart($album, ZipPartState::Ready, number: 1, createdAt: $old, updatedAt: $old);
        $this->zipPart($album, ZipPartState::Stale, number: 2, createdAt: $old, updatedAt: $old);
        $this->zipPart($album, ZipPartState::Deleted, number: 3, createdAt: $old, updatedAt: $old);

        $this->get('/admin/zip-parts')
            ->assertOk()
            ->assertDontSee(__('admin.zip_parts.long'));
    }

    public function test_newest_zip_parts_come_first(): void
    {
        $oldAlbum = $this->album($this->account('jonas'), 'Senas albumas');
        $newAlbum = $this->album($this->account('petras'), 'Naujas albumas');

        $this->zipPart($oldAlbum, ZipPartState::Ready, createdAt: '2026-12-01 10:00:00', updatedAt: '2026-12-01 10:00:00');
        $this->zipPart($newAlbum, ZipPartState::Ready, createdAt: '2026-12-02 10:00:00', updatedAt: '2026-12-02 10:00:00');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/zip-parts')
            ->assertOk()
            ->assertSeeInOrder(['Naujas albumas', 'Senas albumas']);
    }

    public function test_the_list_is_paginated_by_fifty(): void
    {
        $account = $this->account('jonas');
        foreach (range(1, 51) as $number) {
            $album = $this->album($account, 'Albumas '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
            $at = now()->subMinutes(60 - $number)->format('Y-m-d H:i:s');
            $this->zipPart($album, ZipPartState::Ready, createdAt: $at, updatedAt: $at);
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/zip-parts')
            ->assertOk()
            ->assertSee('Albumas 51')
            ->assertDontSee('Albumas 01')
            ->assertSee(__('admin.table.next'))
            ->assertSee('href="'.route('admin.zip-parts').'?page=2"', false);

        $this->get('/admin/zip-parts?page=2')
            ->assertOk()
            ->assertSee('Albumas 01')
            ->assertDontSee('Albumas 51');
    }

    public function test_an_empty_list_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/zip-parts')
            ->assertOk()
            ->assertSee(__('admin.table.empty'));
    }

    public function test_the_page_never_shows_object_keys_or_secret_column_values(): void
    {
        $album = $this->album($this->account('jonas'), 'Su slaptažodžiu');
        $album->forceFill([
            'password_hash' => 'slaptas-password-hash',
            'temp_password_hash' => 'slaptas-temp-password-hash',
        ])->save();

        $manifestHash = str_repeat('a1', 32);
        $part = $this->zipPart($album, ZipPartState::Ready, manifestHash: $manifestHash, key: 'z/slaptas/raktas/part-1.zip');

        $secret = (new AdminTotp)->newSecret();
        $admin = $this->createAdmin(totpSecret: $secret);
        $this->loginAsAdmin();

        $response = $this->get('/admin/zip-parts')->assertOk();

        $response->assertDontSee($part->key);
        $response->assertDontSee($manifestHash);
        $response->assertDontSee('slaptas-password-hash');
        $response->assertDontSee('slaptas-temp-password-hash');
        $response->assertDontSee($admin->password_hash);
        $response->assertDontSee($secret);
        $response->assertDontSee((string) $admin->getRawOriginal('totp_secret'));
    }

    public function test_the_screen_has_no_actions_only_the_logout_form(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $this->zipPart($album, ZipPartState::Building);

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin/zip-parts')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<form'));
        $this->assertSame(1, substr_count($this->withoutThemeSwitch($html), '<button'));
        $this->assertStringContainsString('action="'.route('admin.logout').'"', $html);
    }

    public function test_the_screen_does_not_write_view_entries_to_the_log(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $this->zipPart($album, ZipPartState::Ready);

        $this->createAdmin();
        $this->loginAsAdmin();

        $before = DB::table('action_log')->count();
        $this->get('/admin/zip-parts')->assertOk();
        $this->assertSame($before, DB::table('action_log')->count());
    }

    private function zipPart(
        Album $album,
        ZipPartState $state,
        int $number = 1,
        int $bytes = 1024,
        int $files = 5,
        int $epoch = 1,
        ?string $manifestHash = null,
        ?string $key = null,
        string $createdAt = '2026-12-01 10:00:00',
        string $updatedAt = '2026-12-01 10:00:00',
    ): ZipPart {
        $hash = $manifestHash ?? hash('sha256', $album->id.'-'.$number.'-'.$epoch.'-'.$state->value);

        $part = new ZipPart;
        $part->timestamps = false;
        $part->album_id = $album->id;
        $part->number = $number;
        $part->manifest_hash = $hash;
        $part->key = $key ?? 'z/'.$album->account_id.'/'.$album->id.'/part-'.$number.'-'.$hash.'.zip';
        $part->bytes = $bytes;
        $part->files = $files;
        $part->first_seq = 1;
        $part->last_seq = $files;
        $part->epoch = $epoch;
        $part->state = $state;
        $part->created_at = $createdAt;
        $part->updated_at = $updatedAt;
        $part->save();

        return $part;
    }
}
