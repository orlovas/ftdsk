<?php

namespace Tests\Feature\Admin;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * C2: albumų ekranas – tik skaitymas, tie patys būsenų žodžiai ir skaičiai kaip kabinete,
 * be maišų ir objektų raktų, naujausi viršuje, puslapiavimas po 50.
 */
class AdminAlbumsTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_without_login_albums_send_to_the_login_page(): void
    {
        $this->get('/admin/albums')->assertRedirect('/admin/login');
    }

    public function test_the_row_shows_account_state_counts_access_epoch_and_times(): void
    {
        $account = $this->account('jonas');
        $album = $this->album($account, 'Vestuvės');
        // Laikai žinomi: 10:00 UTC žiemą Vilniuje yra 12:00 (DisplayTime, ftdsk.display_timezone).
        $album->forceFill([
            'access_mode' => AccessMode::Password,
            'published_at' => '2026-12-01 10:00:00',
            'epoch' => 7,
            'created_at' => '2026-11-30 09:00:00',
        ])->save();
        $this->photo($album, PhotoStatus::Uploading);
        $this->photo($album, PhotoStatus::Ready);
        $this->photo($album, PhotoStatus::Ready, archived: true);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSeeInOrder([
                'jonas',
                'Vestuvės',
                __('ftdsk.status.uploading'),
                __('ftdsk.status.uploading').' 1',
                __('ftdsk.status.processing').' 0',
                __('ftdsk.status.ready').' 2',
                __('admin.albums.unarchived').' 1',
                __('admin.albums.problem').' 0',
                '2026-12-01 12:00',
                __('admin.albums.none'),
                __('ftdsk.access.mode.password'),
                '7',
                '2026-11-30 11:00',
            ])
            ->assertSee('href="'.route('admin.albums').'"', false);
    }

    public function test_an_album_with_every_counted_photo_archived_shows_two_copies(): void
    {
        $album = $this->album($this->account('jonas'), 'Krikštynos');
        $this->photo($album, PhotoStatus::Ready, archived: true);
        // Failed ir deleted_at nuotraukos „Dviem kopijoms“ netrukdo (Album::holdsTwoCopies()).
        $this->photo($album, PhotoStatus::Failed);
        $deleted = $this->photo($album, PhotoStatus::Ready);
        $deleted->forceFill(['deleted_at' => now()])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSee(__('ftdsk.status.two_copies'))
            ->assertSee(__('admin.albums.problem').' 1');
    }

    public function test_newest_albums_come_first(): void
    {
        $account = $this->account('jonas');
        $old = $this->album($account, 'Senas albumas');
        $old->forceFill(['created_at' => now()->subDay()])->save();
        $this->album($account, 'Naujas albumas');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSeeInOrder(['Naujas albumas', 'Senas albumas']);
    }

    public function test_a_trashed_album_is_still_listed_with_its_trashed_time(): void
    {
        $album = $this->album($this->account('jonas'), 'Į šiukšlinę');
        $album->forceFill(['trashed_at' => '2026-12-02 08:00:00'])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSee('Į šiukšlinę')
            ->assertSee('2026-12-02 10:00');
    }

    public function test_an_empty_list_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSee(__('admin.table.empty'));
    }

    public function test_the_list_is_paginated_by_fifty(): void
    {
        $account = $this->account('jonas');
        foreach (range(1, 51) as $number) {
            $album = $this->album($account, 'Albumas '.str_pad((string) $number, 2, '0', STR_PAD_LEFT));
            $album->forceFill(['created_at' => now()->subMinutes(60 - $number)])->save();
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSee('Albumas 51')
            ->assertDontSee('Albumas 01')
            ->assertSee(__('admin.table.next'))
            ->assertSee('href="'.route('admin.albums').'?page=2"', false);

        $this->get('/admin/albums?page=2')
            ->assertOk()
            ->assertSee('Albumas 01')
            ->assertDontSee('Albumas 51');
    }

    public function test_the_page_never_shows_secret_column_values_or_object_keys(): void
    {
        $album = $this->album($this->account('jonas'), 'Su slaptažodžiu');
        $album->forceFill([
            'password_hash' => 'slaptas-password-hash',
            'temp_password_hash' => 'slaptas-temp-password-hash',
        ])->save();
        $photo = $this->photo($album, PhotoStatus::Ready);

        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/albums')->assertOk();

        $response->assertDontSee('slaptas-password-hash');
        $response->assertDontSee('slaptas-temp-password-hash');
        $response->assertDontSee($photo->original_key);
        $response->assertDontSee($admin->password_hash);
    }

    /**
     * Administravimo skaičiai ir būsena – iš to paties šaltinio kaip kabinete. Jei withPhotoCounts()
     * semantika pasikeistų, o ekranas jos neperimtų, šis testas tai pagautų.
     */
    public function test_the_admin_row_matches_the_cabinet_counts_and_state(): void
    {
        $album = $this->album($this->account('jonas'), 'Mišrus albumas');
        $this->photo($album, PhotoStatus::Uploading);
        $this->photo($album, PhotoStatus::Processing);
        $this->photo($album, PhotoStatus::Ready, archived: true);
        $this->photo($album, PhotoStatus::Ready);
        $this->photo($album, PhotoStatus::Failed);
        $deleted = $this->photo($album, PhotoStatus::Ready);
        $deleted->forceFill(['deleted_at' => now()])->save();

        // Šaltinis – tas pats užklausimas kaip fotografo kabinete (AlbumController::index()).
        $source = Album::withPhotoCounts()->findOrFail($album->id);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/albums')
            ->assertOk()
            ->assertSee((string) $source->state()?->label())
            ->assertSee(__('ftdsk.status.uploading').' '.$source->photos_uploading)
            ->assertSee(__('ftdsk.status.processing').' '.$source->photos_processing)
            ->assertSee(__('ftdsk.status.ready').' '.$source->photos_ready)
            ->assertSee(__('admin.albums.unarchived').' '.$source->photos_unarchived)
            ->assertSee(__('admin.albums.problem').' '.$source->photos_problem);
    }

    private function account(string $slug): Account
    {
        $account = new Account;
        $account->slug = $slug;
        $account->email = $slug.'@example.lt';
        $account->plan = Plan::Free;
        $account->save();

        return $account;
    }

    private function album(Account $account, string $title): Album
    {
        $album = new Album;
        $album->account_id = $account->id;
        $album->slug = 'albumas-'.strtolower(Str::random(6));
        $album->title = $title;
        $album->save();

        return $album;
    }

    /**
     * Eilutė be PhotoTransitions: ekranui reikia tik būsenų ir archived_at, ne tikros eigos su saugykla.
     */
    private function photo(Album $album, PhotoStatus $status, bool $archived = false): Photo
    {
        $photo = new Photo;
        $photo->album_id = $album->id;
        $photo->status = $status;
        $photo->original_key = 'o/'.$album->account_id.'/'.$album->id.'/'.strtolower((string) Str::ulid());
        $photo->original_name = 'nuotrauka.jpg';
        $photo->bytes_declared = 1000;
        $photo->upload_expires_at = now()->addHour();
        if ($archived) {
            $photo->archived_at = now();
        }
        $photo->save();

        return $photo;
    }
}
