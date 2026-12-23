<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\WithoutThemeSwitch;
use Tests\TestCase;

/**
 * C4: sugedusių užduočių ir eilių ekranas – tik skaitymas, payload visas nerodomas (tik displayName),
 * klaida – tik pirmoji eilutė iki 200 simbolių, jokių „pakartoti“ / „ištrinti“ veiksmų (D-211).
 */
class AdminJobsTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;
    use WithoutThemeSwitch;

    public function test_without_login_jobs_send_to_the_login_page(): void
    {
        $this->get('/admin/jobs')->assertRedirect('/admin/login');
    }

    public function test_the_row_shows_queue_job_class_error_and_failed_time(): void
    {
        // Laikas žinomas: 10:00 UTC žiemą Vilniuje yra 12:00 (DisplayTime, ftdsk.display_timezone).
        $id = $this->failedJob('zip', 'App\Jobs\BuildZipPart', "RuntimeException: nepavyko sudėti\nStack trace: #0 ...", '2026-12-01 10:00:00');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSee('<td>'.$id.'</td>', false)
            ->assertSeeInOrder([
                'zip',
                'App\Jobs\BuildZipPart',
                'RuntimeException: nepavyko sudėti',
                '2026-12-01 12:00',
            ])
            ->assertDontSee('Stack trace')
            ->assertSee('href="'.route('admin.jobs').'"', false);
    }

    public function test_the_payload_is_not_shown_only_the_job_class(): void
    {
        $this->failedJob('archive', 'App\Jobs\ArchiveOriginal', 'RuntimeException: klaida', extra: ['secret' => 'slaptas-payload-reiksme']);

        $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/jobs')->assertOk();

        $response->assertSee('App\Jobs\ArchiveOriginal');
        $response->assertDontSee('slaptas-payload-reiksme');
        $response->assertDontSee('displayName');
        $response->assertDontSee('commandName');
    }

    public function test_the_error_is_only_the_first_line_cut_to_two_hundred_characters(): void
    {
        $this->failedJob('default', 'App\Jobs\SendLoginLink', str_repeat('x', 250)."\nAntra eilutė");

        $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/jobs')->assertOk();

        $response->assertSee(str_repeat('x', 200));
        $response->assertDontSee(str_repeat('x', 201));
        $response->assertDontSee('Antra eilutė');
    }

    public function test_a_secret_in_the_error_is_hidden_before_the_cut(): void
    {
        // Be kaukės apkarpymas ties 200-u simboliu paliktų „bot123456“: žetonas prasideda 191-ame simbolyje.
        $this->failedJob('default', 'App\\Jobs\\SendTelegram', str_repeat('x', 165).' https://api.telegram.org/bot123456:AAH-fake_Token9/sendMessage?chat_id=77');

        $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/jobs')->assertOk();

        $response->assertSee('api.telegram.org/bot***/se');
        $response->assertDontSee('123456');
        $response->assertDontSee('AAH-fake');
        $response->assertDontSee('chat_id=77');
    }

    public function test_an_ordinary_error_is_shown_unchanged(): void
    {
        $this->failedJob('zip', 'App\Jobs\BuildZipPart', 'Client error: `GET https://example.com/api/photos` resulted in a `500`');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSee('Client error: `GET https://example.com/api/photos` resulted in a `500`', false);
    }

    public function test_queue_depths_count_job_rows_per_queue(): void
    {
        $this->queuedJob('archive');
        $this->queuedJob('zip');
        $this->queuedJob('zip');
        // Skaičiuojamos visos jobs eilutės: vykdoma (reserved_at) ir atidėta (available_at ateityje) irgi.
        $this->queuedJob('zip', ['reserved_at' => now()->getTimestamp()]);
        $this->queuedJob('zip', ['available_at' => now()->addHour()->getTimestamp()]);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSeeInOrder(['archive', '1', 'zip', '4'])
            // Užduočių eilėje payload į ekraną irgi neina.
            ->assertDontSee('App\Jobs\BuildZipPart');
    }

    public function test_a_missing_job_class_or_error_shows_a_dash(): void
    {
        // Payload be displayName ir tuščia exception: abi langelės – bendras lentelių žymuo „—“.
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'zip',
            'payload' => '{"data":{}}',
            'exception' => '',
            'failed_at' => '2026-12-01 10:00:00',
        ]);
        // Sugadintas payload (ne JSON): klasės vardo nėra, ekranas vis tiek rodo eilutę.
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'archive',
            'payload' => 'ne-json',
            'exception' => 'RuntimeException: klaida',
            'failed_at' => '2026-12-01 11:00:00',
        ]);

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSeeInOrder([
                'archive',
                __('admin.table.none'),
                'RuntimeException: klaida',
                'zip',
                __('admin.table.none'),
                __('admin.table.none'),
            ])
            ->assertDontSee('ne-json');
    }

    public function test_newest_failures_come_first(): void
    {
        $this->failedJob('default', 'App\Jobs\Sena', 'klaida', '2026-12-01 10:00:00');
        $this->failedJob('default', 'App\Jobs\Nauja', 'klaida', '2026-12-02 10:00:00');

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSeeInOrder(['App\Jobs\Nauja', 'App\Jobs\Sena']);
    }

    public function test_the_list_is_paginated_by_fifty(): void
    {
        foreach (range(1, 51) as $number) {
            $this->failedJob(
                'default',
                'App\Jobs\Task'.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'klaida',
                now()->subMinutes(60 - $number)->format('Y-m-d H:i:s'),
            );
        }

        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSee('App\Jobs\Task51')
            ->assertDontSee('App\Jobs\Task01')
            ->assertSee(__('admin.table.next'))
            ->assertSee('href="'.route('admin.jobs').'?page=2"', false);

        $this->get('/admin/jobs?page=2')
            ->assertOk()
            ->assertSee('App\Jobs\Task01')
            ->assertDontSee('App\Jobs\Task51');
    }

    public function test_an_empty_screen_shows_the_empty_state(): void
    {
        $this->createAdmin();
        $this->loginAsAdmin();

        $this->get('/admin/jobs')
            ->assertOk()
            ->assertSee(__('admin.table.empty'));
    }

    public function test_the_page_never_shows_secret_column_values(): void
    {
        $this->failedJob('default', 'App\Jobs\BuildZipPart', 'RuntimeException: klaida', extra: ['password_hash' => 'slaptas-failed-hash']);

        $admin = $this->createAdmin();
        $this->loginAsAdmin();

        $response = $this->get('/admin/jobs')->assertOk();

        $response->assertDontSee('slaptas-failed-hash');
        $response->assertDontSee($admin->password_hash);
    }

    public function test_the_screen_has_no_actions_only_the_logout_form(): void
    {
        $this->failedJob('zip', 'App\Jobs\BuildZipPart', 'klaida');

        $this->createAdmin();
        $this->loginAsAdmin();

        $html = (string) $this->get('/admin/jobs')->assertOk()->getContent();

        // Vienintelė forma ir mygtukas ekrane – atsijungimas (D-211: „pakartoti“ ir „ištrinti“ nėra).
        $this->assertSame(1, substr_count($html, '<form'));
        $this->assertSame(1, substr_count($this->withoutThemeSwitch($html), '<button'));
        $this->assertStringContainsString('action="'.route('admin.logout').'"', $html);
    }

    public function test_the_screen_does_not_write_view_entries_to_the_log(): void
    {
        $this->failedJob('zip', 'App\Jobs\BuildZipPart', 'klaida');

        $this->createAdmin();
        $this->loginAsAdmin();

        // Bendras sąrašas per visas paskyras (brifo 12 taisyklė): peržiūros įrašų neatsiranda.
        $before = DB::table('action_log')->count();
        $this->get('/admin/jobs')->assertOk();
        $this->assertSame($before, DB::table('action_log')->count());
    }

    /**
     * Sugedusios užduoties eilutė: payload tikro pavidalo (displayName + data), bet ekranas
     * turi rodyti tik klasės vardą.
     *
     * @param  array<string, mixed>  $extra
     */
    private function failedJob(string $queue, string $displayName, string $exception, string $failedAt = '2026-12-01 10:00:00', array $extra = []): int
    {
        return DB::table('failed_jobs')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => $queue,
            'payload' => (string) json_encode(array_merge([
                'displayName' => $displayName,
                'data' => ['commandName' => $displayName],
            ], $extra)),
            'exception' => $exception,
            'failed_at' => $failedAt,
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
