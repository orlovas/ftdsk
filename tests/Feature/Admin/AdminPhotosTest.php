<?php

namespace Tests\Feature\Admin;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Jobs\ProcessPhoto;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * C3: nuotraukų ekranas – tik skaitymas, filtrai pagal būseną ir „Užstrigo“, kursornis puslapiavimas,
 * tie patys būsenų žodžiai kaip kabinete, be maišų, objektų raktų ir pilnos maišos.
 */
class AdminPhotosTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_without_login_photos_send_to_the_login_page(): void
    {
        $this->get('/admin/photos')->assertRedirect('/admin/login');
    }

    public function test_the_row_shows_album_name_bytes_status_hash_and_times(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $photo = $this->photo($album, PhotoStatus::Ready, archived: true);
        $photo->forceFill([
            'original_name' => 'Ceremonija/IMG_1.jpg',
            'bytes' => 123456,
            'sha256' => 'abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890',
            'archived_at' => '2026-12-01 10:00:00',
            'created_at' => '2026-11-30 09:00:00',
        ])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/photos')
            ->assertOk()
            ->assertSeeInOrder([
                'Vestuvės',
                'Ceremonija/IMG_1.jpg',
                '123456',
                __('ftdsk.status.ready'),
                'abcdef123456',
                '2026-12-01 12:00',
                __('admin.photos.none'),
                '2026-11-30 11:00',
            ])
            // Rodomi tik pirmi 12 maišos simbolių, ne visa maiša.
            ->assertDontSee('abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890');
    }

    public function test_the_status_filter_shows_only_that_status(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $this->photo($album, PhotoStatus::Ready);
        $this->photo($album, PhotoStatus::Failed);

        $this->createAdmin();
        $this->loginAsAdmin();

        // Žodžiai filtre visada yra visi, todėl tikrinamos lentelės eilutės, ne pasirinkimai.
        $this->get('/admin/photos?status=failed')
            ->assertOk()
            ->assertSee('<td>'.__('admin.photos.status.failed').'</td>', false)
            ->assertDontSee('<td>'.__('ftdsk.status.ready').'</td>', false);

        // Nežinoma būsena ar sąrašas vietoj teksto – kaip be filtro, ne klaida.
        $this->get('/admin/photos?status=nope')
            ->assertOk()
            ->assertSee('<td>'.__('ftdsk.status.ready').'</td>', false)
            ->assertSee('<td>'.__('admin.photos.status.failed').'</td>', false);
        $this->get('/admin/photos?status[]=ready')
            ->assertOk()
            ->assertSee('<td>'.__('admin.photos.status.failed').'</td>', false);
    }

    public function test_failed_and_rejected_have_their_own_words(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $this->photo($album, PhotoStatus::Failed);
        $this->photo($album, PhotoStatus::Rejected);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/photos')
            ->assertOk()
            ->assertSee('<td>'.__('admin.photos.status.failed').'</td>', false)
            ->assertSee('<td>'.__('admin.photos.status.rejected').'</td>', false);
    }

    public function test_the_stuck_filter_shows_expired_uploads_and_old_processing(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $expired = $this->photo($album, PhotoStatus::Uploading);
        $expired->forceFill(['original_name' => 'pasibaiges.jpg', 'upload_expires_at' => now()->subMinute()])->save();
        $old = $this->photo($album, PhotoStatus::Processing);
        $old->forceFill(['original_name' => 'senas-processing.jpg'])->save();

        // „Processing“ skaičiuojama nuo updated_at: po 31 min senoji eilutė užstrigusi, nauja – dar ne.
        $this->travel(31)->minutes();
        $fresh = $this->photo($album, PhotoStatus::Processing);
        $fresh->forceFill(['original_name' => 'naujas-processing.jpg'])->save();
        $deleted = $this->photo($album, PhotoStatus::Uploading);
        $deleted->forceFill([
            'original_name' => 'istrintas.jpg',
            'upload_expires_at' => now()->subMinute(),
            'deleted_at' => now(),
        ])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/photos?stuck=1')
            ->assertOk()
            ->assertSee('pasibaiges.jpg')
            ->assertSee('senas-processing.jpg')
            ->assertDontSee('naujas-processing.jpg')
            ->assertDontSee('istrintas.jpg');

        // Filtrai veikia kartu: tik užstrigusios „processing“.
        $this->get('/admin/photos?status=processing&stuck=1')
            ->assertOk()
            ->assertSee('senas-processing.jpg')
            ->assertDontSee('pasibaiges.jpg');
    }

    /**
     * Ekrano „Užstrigo“ rinkinys sutampa su tuo, ką iš tikrųjų padaro operacinės komandos
     * (SweepUploads ir ProcessPending): jei jų sąlygos pasikeistų, šis testas tai pagautų.
     * Precedentas – C2 testas, lyginantis admino skaičius su kabineto šaltiniu.
     */
    public function test_stuck_matches_the_operational_commands(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $expired = $this->photo($album, PhotoStatus::Uploading);
        $expired->forceFill(['original_name' => 'pasibaiges.jpg', 'upload_expires_at' => now()->subMinute()])->save();
        $old = $this->photo($album, PhotoStatus::Processing);
        $old->forceFill(['original_name' => 'senas-processing.jpg'])->save();
        $this->travel(31)->minutes();
        $fresh = $this->photo($album, PhotoStatus::Processing);
        $fresh->forceFill(['original_name' => 'naujas-processing.jpg'])->save();
        $deleted = $this->photo($album, PhotoStatus::Uploading);
        $deleted->forceFill([
            'original_name' => 'istrintas.jpg',
            'upload_expires_at' => now()->subMinute(),
            'deleted_at' => now(),
        ])->save();
        $ready = $this->photo($album, PhotoStatus::Ready);
        $ready->forceFill(['original_name' => 'paruosta.jpg'])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        // Ekrano rinkinys fiksuojamas prieš komandas: šlavėjas pakeičia būsenas.
        $html = (string) $this->get('/admin/photos?stuck=1')->assertOk()->getContent();

        // Ką padaro komandos – jų tikros sąlygos, ne sąlygų kopija teste.
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();
        // Pradžioje „failed“ nėra, todėl po šlavėjo tai – šlavėjo paliestos eilutės.
        $swept = Photo::query()->where('status', PhotoStatus::Failed)->pluck('id');
        $this->artisan('ftdsk:process-pending')->assertSuccessful();
        $requeued = Queue::pushed(ProcessPhoto::class)->map(fn (ProcessPhoto $job): string => $job->photoId);

        $expected = Photo::query()->whereIn('id', $swept->merge($requeued)->unique())->pluck('original_name');

        foreach ([$expired, $old, $fresh, $deleted, $ready] as $photo) {
            if ($expected->contains($photo->original_name)) {
                $this->assertStringContainsString($photo->original_name, $html);
            } else {
                $this->assertStringNotContainsString($photo->original_name, $html);
            }
        }
    }

    public function test_a_deleted_photo_is_still_listed_with_its_deletion_time(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $photo = $this->photo($album, PhotoStatus::Ready);
        $photo->forceFill(['original_name' => 'istrinta.jpg', 'deleted_at' => '2026-12-02 08:00:00'])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        // Bendras sąrašas be whereNull('deleted_at'): administravimas mato ir ištrintas.
        $this->get('/admin/photos')
            ->assertOk()
            ->assertSee('istrinta.jpg')
            ->assertSee('2026-12-02 10:00');
    }

    public function test_newest_photos_come_first_and_pages_by_cursor(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        foreach (range(1, 51) as $number) {
            $photo = $this->photo($album, PhotoStatus::Ready);
            $photo->forceFill(['original_name' => 'Nuotrauka '.str_pad((string) $number, 2, '0', STR_PAD_LEFT).'.jpg'])->save();
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin/photos?status=ready')
            ->assertOk()
            ->assertSee('Nuotrauka 51.jpg')
            ->assertDontSee('Nuotrauka 01.jpg')
            ->assertSee(__('admin.table.next'))
            ->getContent();

        // Kursornė nuoroda išsaugo filtrą.
        $this->assertSame(1, preg_match('/href="([^"]*cursor=[^"]*)"/', $html, $matches));
        $next = html_entity_decode($matches[1] ?? '');
        $this->assertStringContainsString('status=ready', $next);

        $this->get($next)
            ->assertOk()
            ->assertSee('Nuotrauka 01.jpg')
            ->assertDontSee('Nuotrauka 51.jpg');
    }

    public function test_an_empty_list_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/photos')->assertOk()->assertSee(__('admin.table.empty'));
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

        $response = $this->get('/admin/photos')->assertOk();
        $response->assertDontSee('slaptas-password-hash');
        $response->assertDontSee('slaptas-temp-password-hash');
        $response->assertDontSee($photo->original_key);
        $response->assertDontSee($admin->password_hash);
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
