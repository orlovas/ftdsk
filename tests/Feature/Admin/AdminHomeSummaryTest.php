<?php

namespace Tests\Feature\Admin;

use App\Admin\Http\Controllers\HomeController;
use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Enums\ZipPartState;
use App\Models\Account;
use App\Models\Album;
use App\Models\Invite;
use App\Models\ZipPart;
use App\Services\AdminTotp;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\WithoutThemeSwitch;
use Tests\TestCase;

/**
 * E1: pradinio administravimo ekrano suvestinė „Reikia dėmesio“ – skaičiai su ribomis,
 * nuorodos su tais pačiais filtrais, 60 s talpykla, be slaptų stulpelių ir be žurnalo įrašų.
 */
class AdminHomeSummaryTest extends TestCase
{
    use CreatesAdmins;
    use CreatesPhotographers;
    use RefreshDatabase;
    use WithoutThemeSwitch;

    public function test_failed_jobs_counter_counts_only_failed_jobs_and_links_to_jobs(): void
    {
        $this->failedJob('zip', 'App\Jobs\BuildZipPart');
        $this->failedJob('archive', 'App\Jobs\ArchiveOriginal');
        $this->queuedJob('default');

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($html, route('admin.jobs'), (string) __('admin.home.failed_jobs'), 2);
    }

    public function test_failed_and_rejected_photo_counters_and_filtered_links(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');
        $this->photo($album, PhotoStatus::Ready);
        $this->photo($album, PhotoStatus::Failed)->forceFill(['original_name' => 'nepavyko.jpg'])->save();
        $this->photo($album, PhotoStatus::Failed)->forceFill(['original_name' => 'nepavyko-2.jpg'])->save();
        $this->photo($album, PhotoStatus::Rejected)->forceFill(['original_name' => 'atmesta.jpg'])->save();

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();

        $failedUrl = route('admin.photos', ['status' => PhotoStatus::Failed->value]);
        $rejectedUrl = route('admin.photos', ['status' => PhotoStatus::Rejected->value]);

        $this->assertCounter($html, $failedUrl, (string) __('admin.home.photos_failed'), 2);
        $this->assertCounter($html, $rejectedUrl, (string) __('admin.home.photos_rejected'), 1);

        $this->get($failedUrl)->assertOk()->assertSee('nepavyko.jpg')->assertDontSee('atmesta.jpg');
        $this->get($rejectedUrl)->assertOk()->assertSee('atmesta.jpg')->assertDontSee('nepavyko.jpg');
    }

    public function test_stuck_photos_counter_respects_boundaries_and_ignores_deleted(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');

        $expired = $this->photo($album, PhotoStatus::Uploading);
        $expired->forceFill(['original_name' => 'pasibaiges.jpg', 'upload_expires_at' => now()->subMinute()])->save();

        $oldProcessing = $this->photo($album, PhotoStatus::Processing);
        $oldProcessing->forceFill(['original_name' => 'senas-processing.jpg'])->save();

        $deletedOldProcessing = $this->photo($album, PhotoStatus::Processing);
        $deletedOldProcessing->forceFill(['original_name' => 'istrintas-processing.jpg', 'deleted_at' => now()])->save();

        $this->travel(2)->minutes();
        $freshProcessing = $this->photo($album, PhotoStatus::Processing);
        $freshProcessing->forceFill(['original_name' => 'naujas-processing.jpg'])->save();

        // Iš viso praeina 31 min. nuo $oldProcessing sukūrimo (31 min. >= 30) ir 29 min. nuo $freshProcessing (29 < 30).
        $this->travel(29)->minutes();

        $activeUpload = $this->photo($album, PhotoStatus::Uploading);
        $activeUpload->forceFill(['original_name' => 'keliama.jpg', 'upload_expires_at' => now()->addMinute()])->save();

        $deletedExpired = $this->photo($album, PhotoStatus::Uploading);
        $deletedExpired->forceFill([
            'original_name' => 'istrintas-upload.jpg',
            'upload_expires_at' => now()->subMinute(),
            'deleted_at' => now(),
        ])->save();

        $this->photo($album, PhotoStatus::Ready);

        // Prisijungiama po kelionės laiku, kad sesijos neveiklumo riba (30 min.) nebūtų pasibaigusi.
        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();
        $stuckUrl = route('admin.photos', ['stuck' => '1']);

        $this->assertCounter($html, $stuckUrl, (string) __('admin.home.photos_stuck'), 2);

        $this->get($stuckUrl)
            ->assertOk()
            ->assertSee('pasibaiges.jpg')
            ->assertSee('senas-processing.jpg')
            ->assertDontSee('keliama.jpg')
            ->assertDontSee('naujas-processing.jpg')
            ->assertDontSee('istrintas-upload.jpg')
            ->assertDontSee('istrintas-processing.jpg');
    }

    public function test_zip_counters_match_long_building_threshold_and_stale_state(): void
    {
        $album = $this->album($this->account('jonas'), 'Vestuvės');

        // 61 min. būsenoje „building“ pagal updated_at – skaičiuojama kaip „Ilgai“.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 1,
            createdAt: now()->subMinutes(61)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(61)->format('Y-m-d H:i:s'),
        );
        // 59 min. – dar neskaičiuojama.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 2,
            createdAt: now()->subMinutes(59)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(59)->format('Y-m-d H:i:s'),
        );
        // Perstatyta iš „stale“: created_at prieš 2 val., bet updated_at prieš 10 min. – neskaičiuojama.
        $this->zipPart(
            $album,
            ZipPartState::Building,
            number: 3,
            createdAt: now()->subHours(2)->format('Y-m-d H:i:s'),
            updatedAt: now()->subMinutes(10)->format('Y-m-d H:i:s'),
        );

        $old = now()->subHours(2)->format('Y-m-d H:i:s');
        $this->zipPart($album, ZipPartState::Ready, number: 4, createdAt: $old, updatedAt: $old);
        $this->zipPart($album, ZipPartState::Deleted, number: 5, createdAt: $old, updatedAt: $old);
        $this->zipPart($album, ZipPartState::Stale, number: 6, createdAt: $old, updatedAt: $old);
        $this->zipPart($album, ZipPartState::Stale, number: 7, createdAt: $old, updatedAt: $old);

        $this->createAdmin();
        $this->loginAsAdmin();

        $homeHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $zipHtml = (string) $this->get('/admin/zip-parts')->assertOk()->getContent();

        $expectedLongCount = substr_count($zipHtml, (string) __('admin.zip_parts.long'));
        $this->assertSame(1, $expectedLongCount);

        $this->assertCounter($homeHtml, route('admin.zip-parts'), (string) __('admin.home.zip_building_long'), $expectedLongCount);
        $this->assertCounter($homeHtml, route('admin.zip-parts'), (string) __('admin.home.zip_stale'), 2);
    }

    public function test_expiring_invites_counter_respects_seven_day_window(): void
    {
        $account = $this->account('jonas');

        $this->inviteWithExpiry($account, now()->addDays(6));
        $this->inviteWithExpiry($account, now()->addDays(HomeController::INVITE_EXPIRING_DAYS));
        $this->inviteWithExpiry($account, now()->addDays(8));
        $this->inviteWithExpiry($account, now()->subMinute());
        $this->inviteWithExpiry($account, now());

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($html, route('admin.invites'), (string) __('admin.home.invites_expiring'), 2);
    }

    public function test_queues_section_shows_dash_when_empty_and_counts_when_populated(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $emptyHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($emptyHtml, route('admin.jobs'), (string) __('admin.home.queues_empty'), (string) __('admin.table.none'));

        Cache::forget(HomeController::CACHE_KEY);

        $this->queuedJob('archive');
        $this->queuedJob('zip');
        $this->queuedJob('zip', ['reserved_at' => now()->getTimestamp()]);
        $this->queuedJob('zip', ['available_at' => now()->addHour()->getTimestamp()]);

        $populatedHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($populatedHtml, route('admin.jobs'), 'archive', 1);
        $this->assertCounter($populatedHtml, route('admin.jobs'), 'zip', 3);
    }

    public function test_summary_is_cached_for_sixty_seconds_with_numbers_only(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $firstHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($firstHtml, route('admin.jobs'), (string) __('admin.home.failed_jobs'), 0);

        $cached = Cache::get(HomeController::CACHE_KEY);
        $this->assertIsArray($cached);
        foreach ($cached as $key => $value) {
            if ($key === 'queues') {
                $this->assertIsArray($value);
                foreach ($value as $depth) {
                    $this->assertIsInt($depth);
                }
            } else {
                $this->assertIsInt($value);
            }
        }

        $this->failedJob('zip', 'App\Jobs\BuildZipPart');
        $this->failedJob('archive', 'App\Jobs\ArchiveOriginal');

        $this->travel(59)->seconds();
        $secondHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($secondHtml, route('admin.jobs'), (string) __('admin.home.failed_jobs'), 0);

        $this->travel(2)->seconds();
        $thirdHtml = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertCounter($thirdHtml, route('admin.jobs'), (string) __('admin.home.failed_jobs'), 2);
    }

    public function test_home_never_shows_secret_columns_or_object_keys(): void
    {
        $account = $this->account('jonas');
        $album = $this->album($account, 'Su slaptažodžiu');
        $album->forceFill([
            'password_hash' => 'slaptas-album-hash',
            'temp_password_hash' => 'slaptas-temp-hash',
        ])->save();

        $photo = $this->photo($album, PhotoStatus::Failed);

        $invite = $this->inviteWithExpiry($account, now()->addDays(2));
        $invite->forceFill(['token_hash' => 'slaptas-invite-token-hash'])->save();

        $manifestHash = str_repeat('a1', 32);
        $part = $this->zipPart($album, ZipPartState::Stale, manifestHash: $manifestHash, key: 'z/slaptas/raktas/part-1.zip');

        $this->failedJob('zip', 'App\Jobs\BuildZipPart', ['secret' => 'slaptas-job-payload']);

        $secret = (new AdminTotp)->newSecret();
        $admin = $this->createAdmin(totpSecret: $secret);
        $this->loginAsAdmin();

        $response = $this->get('/admin')->assertOk();

        $response->assertDontSee('slaptas-album-hash');
        $response->assertDontSee('slaptas-temp-hash');
        $response->assertDontSee('slaptas-invite-token-hash');
        $response->assertDontSee('slaptas-job-payload');
        $response->assertDontSee($photo->original_key);
        $response->assertDontSee($part->key);
        $response->assertDontSee($manifestHash);
        $response->assertDontSee($admin->password_hash);
        $response->assertDontSee($secret);
        $response->assertDontSee((string) $admin->getRawOriginal('totp_secret'));
    }

    public function test_home_is_read_only_and_does_not_write_view_entries_to_action_log(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $before = DB::table('action_log')->count();
        $html = (string) $this->get('/admin')->assertOk()->getContent();
        $this->assertSame($before, DB::table('action_log')->count());

        $this->assertSame(1, substr_count($html, '<form'));
        $this->assertSame(1, substr_count($this->withoutThemeSwitch($html), '<button'));
        $this->assertStringContainsString('action="'.route('admin.logout').'"', $html);
    }

    private function assertCounter(string $html, string $url, string $label, int|string $value): void
    {
        $pattern = '#<li class="rows__item">\s*<a class="link" href="'.preg_quote(e($url), '#').'">'.preg_quote(e($label), '#').'</a>\s*<span[^>]*>'.preg_quote(e((string) $value), '#').'</span>\s*</li>#';

        $this->assertMatchesRegularExpression($pattern, $html, "Counter [$label] -> [$url] with value [$value] not found.");
    }

    private function inviteWithExpiry(Account $account, DateTimeInterface $expiresAt): Invite
    {
        $invite = new Invite;
        $invite->token_hash = hash('sha256', 'test-'.Str::random(16));
        $invite->plan = Plan::Free;
        $invite->account_id = $account->id;
        $invite->max_devices = 5;
        $invite->expires_at = $expiresAt;
        $invite->save();

        return $invite;
    }

    private function zipPart(
        Album $album,
        ZipPartState $state,
        int $number = 1,
        ?string $manifestHash = null,
        ?string $key = null,
        string $createdAt = '2026-12-01 10:00:00',
        string $updatedAt = '2026-12-01 10:00:00',
    ): ZipPart {
        $hash = $manifestHash ?? hash('sha256', $album->id.'-'.$number.'-'.$state->value);

        $part = new ZipPart;
        $part->timestamps = false;
        $part->album_id = $album->id;
        $part->number = $number;
        $part->manifest_hash = $hash;
        $part->key = $key ?? 'z/'.$album->account_id.'/'.$album->id.'/part-'.$number.'-'.$hash.'.zip';
        $part->bytes = 1024;
        $part->files = 5;
        $part->first_seq = 1;
        $part->last_seq = 5;
        $part->epoch = 1;
        $part->state = $state;
        $part->created_at = $createdAt;
        $part->updated_at = $updatedAt;
        $part->save();

        return $part;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function failedJob(string $queue, string $displayName, array $extra = []): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => $queue,
            'payload' => (string) json_encode(array_merge([
                'displayName' => $displayName,
                'data' => ['commandName' => $displayName],
            ], $extra)),
            'exception' => 'RuntimeException: klaida',
            'failed_at' => '2026-12-01 10:00:00',
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function queuedJob(string $queue, array $extra = []): void
    {
        DB::table('jobs')->insert(array_merge([
            'queue' => $queue,
            'payload' => '{"displayName":"App\Jobs\BuildZipPart"}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->getTimestamp(),
            'created_at' => now()->getTimestamp(),
        ], $extra));
    }
}
