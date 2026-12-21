<?php

namespace Tests\Feature;

use App\Alerts\AlertChannel;
use App\Enums\AccessMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Http\GuestLocale;
use App\Jobs\SendReportReceipt;
use App\Mail\ReportReceived;
use App\Models\ContentReport;
use App\Models\Invite;
use App\Models\Photo;
use App\Models\Preview;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\FakeAlertChannel;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-062, D-096: svečio sąsaja lietuvių ir anglų kalbomis tik galerijos maršrutuose.
 */
class GuestLocaleTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_default_gallery_locale_is_lithuanian(): void
    {
        $this->ready('a.jpg');

        $this->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText('1 nuotrauka')
            ->assertSeeText('Fotografas: jonas')
            ->assertSee('name="locale" value="lt"', false)
            ->assertSee('aria-current="true"', false);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptLanguageCases(): array
    {
        return [
            'plain en' => ['en', 'en'],
            'en-US with quality' => ['en-US,en;q=0.9', 'en'],
            'en higher than lt' => ['en;q=0.9,lt;q=0.8', 'en'],
            'lt higher than en' => ['lt,en;q=0.9', 'lt'],
            'lt explicit higher than en' => ['en;q=0.8,lt;q=0.9', 'lt'],
            'tie falls back to lt' => ['en;q=0.8,lt;q=0.8', 'lt'],
            'unrelated languages fall back to lt' => ['de-DE,fr;q=0.9', 'lt'],
            'rejected en falls back to lt' => ['en;q=0', 'lt'],
        ];
    }

    #[DataProvider('acceptLanguageCases')]
    public function test_accept_language_chooses_locale_by_priority(string $header, string $expected): void
    {
        $this->ready('a.jpg');

        $response = $this->withHeader('Accept-Language', $header)
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="'.$expected.'">', false);

        if ($expected === 'en') {
            $response->assertSeeText('1 photo')->assertSeeText('Photographer: jonas');
        } else {
            $response->assertSeeText('1 nuotrauka')->assertSeeText('Fotografas: jonas');
        }
    }

    public function test_cookie_overrides_accept_language_in_both_directions(): void
    {
        $this->ready('a.jpg');

        $this->withHeader('Accept-Language', 'lt')
            ->withCookie(GuestLocale::cookieName(), 'en')
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('1 photo');

        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->withCookie(GuestLocale::cookieName(), 'lt')
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText('1 nuotrauka');

        // Neteisinga slapuko reikšmė ignoruojama – veikia Accept-Language.
        $this->withHeader('Accept-Language', 'en')
            ->withCookie(GuestLocale::cookieName(), 'fr')
            ->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="en">', false);
    }

    public function test_switcher_sets_cookie_and_returns_to_same_page_and_rejects_external_targets(): void
    {
        $this->ready('a.jpg');
        $galleryUrl = $this->urlOf($this->album);
        $zipUrl = route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);

        $this->post(route('gallery.locale'), ['locale' => 'en', 'return' => parse_url($galleryUrl, PHP_URL_PATH)])
            ->assertRedirect($galleryUrl)
            ->assertCookie(GuestLocale::cookieName(), 'en');

        $this->post(route('gallery.locale'), ['locale' => 'lt', 'return' => $zipUrl])
            ->assertRedirect($zipUrl)
            ->assertCookie(GuestLocale::cookieName(), 'lt');

        // Išorinis ar protokolo-santykinis kelias atmetamas.
        foreach (['https://evil.example/phish', '//evil.example/phish', '/\\evil.example'] as $badReturn) {
            $this->post(route('gallery.locale'), ['locale' => 'en', 'return' => $badReturn])
                ->assertRedirect(route('home'))
                ->assertCookie(GuestLocale::cookieName(), 'en');
        }

        $this->post(route('gallery.locale'), ['locale' => 'de', 'return' => $galleryUrl])
            ->assertStatus(422);
    }

    public function test_all_guest_pages_render_in_english_while_keeping_photographer_content_untranslated(): void
    {
        $this->account->forceFill([
            'display_name' => 'Austėja Kairė',
            'booking_url' => 'https://example.test/book',
        ])->save();
        $photo = $this->uploaded('a.jpg', 1500);
        $webPreview = new Preview;
        $webPreview->photo_id = $photo->id;
        $webPreview->variant = 'web';
        $webPreview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5($photo->id.'web'), 0, 16), 'jpg');
        $webPreview->bytes = 12;
        $webPreview->save();
        $this->uploaded('b.jpg', 1500);

        $en = fn () => $this->withCredentials()->withCookie(GuestLocale::cookieName(), 'en');

        // Atvira galerija su pilnu profiliu, pranešimo ir ZIP nuorodomis.
        $en()->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Vestuvės')
            ->assertSeeText('Austėja Kairė')
            ->assertSeeText('2 photos')
            ->assertSeeText('Download')
            ->assertSeeText('Book a shoot')
            ->assertSeeText('Report');

        // Tuščia galerija turi perjungiklį, pranešimo nuorodą ir anglišką tekstą.
        $empty = $this->publishedAlbum('Tuščias');
        $en()->get($this->urlOf($empty))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Tuščias')
            ->assertSeeText('There are no photos in this gallery yet.')
            ->assertSeeText('Report')
            ->assertSee('name="locale"', false);

        // Vienos nuotraukos peržiūra su Original, Web size ir JS konfigūracija.
        $en()->get($this->photoUrlOf($photo))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('← All photos')
            ->assertSeeText('1 / 2')
            ->assertSeeText('Original')
            ->assertSeeText('Web size')
            ->assertSeeText('Next →')
            ->assertSee('"saving":"Preparing\u2026"', false)
            ->assertSee('"ready":"Ready. Tap again"', false);

        // ZIP puslapis su vieneto formato dydžiu (taškas vietoj kablelio anglų kalboje).
        config(['ftdsk.zip.max_files' => 1]);
        foreach (app(ZipReconciler::class)->reconcile($this->album)->all() as $part) {
            app(ZipPartBuilder::class)->build($part);
        }

        $zipUrl = route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
        $en()->get($zipUrl)
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('All gallery photos in original quality, split into several ZIP archives. Download all of them.')
            ->assertSeeText('Part 1 of 2')
            ->assertSeeText('1 photo,')
            ->assertSeeText('← All photos')
            ->assertSee('name="locale"', false);

        // Slaptažodžiu apsaugota galerija, neteisingas slaptažodis ir riba.
        config(['ftdsk.gallery_access.max_attempts' => 1, 'ftdsk.gallery_access.decay_seconds' => 600]);
        $this->album->forceFill([
            'access_mode' => AccessMode::Password,
            'password_hash' => Hash::make('slaptas'),
        ])->save();

        $en()->get($this->urlOf($this->album))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('This gallery is password protected. Ask the photographer for the password.')
            ->assertSeeText('Password')
            ->assertSeeText('Open')
            ->assertSee('name="locale"', false);

        $en()->post($this->urlOf($this->album), ['password' => 'blogas'])
            ->assertRedirect($this->urlOf($this->album))
            ->assertSessionHasErrors(['password' => 'Incorrect password.']);

        $en()->post($this->urlOf($this->album), ['password' => 'slaptas'])
            ->assertSessionHasErrors(['password' => 'Too many attempts. Try again in 10 min.']);

        // Uždaryta galerija (403).
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $en()->get($this->urlOf($this->album))
            ->assertForbidden()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('This gallery is closed: the photographer is not sharing it right now.')
            ->assertSee('name="locale"', false);

        // Užblokuota galerija (451).
        $this->album->forceFill([
            'access_mode' => AccessMode::Open,
            'blocked_at' => now(),
            'blocked_reason' => 'Priežastis.',
        ])->save();
        $en()->get($this->urlOf($this->album))
            ->assertStatus(451)
            ->assertSee('<html lang="en">', false)
            ->assertSeeText('Gallery unavailable')
            ->assertSeeText('This gallery is currently unavailable.')
            ->assertSee('name="locale"', false);
    }

    public function test_zip_file_size_uses_locale_decimal_separator(): void
    {
        $this->uploaded('big.jpg', 1_500_000);
        config(['ftdsk.zip.max_files' => 10]);
        foreach (app(ZipReconciler::class)->reconcile($this->album)->all() as $part) {
            app(ZipPartBuilder::class)->build($part);
        }

        $zipUrl = route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);

        $this->withCookie(GuestLocale::cookieName(), 'lt')
            ->get($zipUrl)
            ->assertOk()
            ->assertSeeText('1,4 MB');

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->get($zipUrl)
            ->assertOk()
            ->assertSeeText('1.4 MB');
    }

    public function test_gallery_error_pages_and_rate_limits_respect_guest_locale(): void
    {
        $photo = $this->ready('a.jpg');
        config(['ftdsk.rate_limits.signed_links_per_minute' => 1]);

        $en = fn () => $this->withCredentials()->withCookie(GuestLocale::cookieName(), 'en');

        // 404 neegzistuojančioje galerijoje ir neegzistuojančioje nuotraukoje.
        $en()->get('/jonas/nerasta-galerija')
            ->assertNotFound()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.not_found.title', [], 'en'));

        $en()->get('/jonas/'.$this->album->slug.'/'.str_repeat('0', 26))
            ->assertNotFound()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.not_found.title', [], 'en'));

        // 403 tik peržiūros režime bandant atsisiųsti originalą.
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $en()->get($this->downloadUrlOf($photo))
            ->assertForbidden()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.forbidden.title', [], 'en'));

        // 429 atsisiuntimų riba HTML ir JSON pavidaluose angliškai, kai slapukas en.
        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/download')
            ->assertNotFound();

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/download')
            ->assertStatus(429)
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.too_many_requests.title', [], 'en'))
            ->assertSeeText(__('ftdsk.errors.too_many_requests.text', [], 'en'));

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.2'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/download')
            ->assertNotFound();

        $this->assertSame('lt', GuestLocale::fromAcceptLanguage(null));
        $this->assertSame('lt', GuestLocale::fromAcceptLanguage(''));

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.2'])
            ->getJson('/jonas/nerasta/'.str_repeat('0', 26).'/download')
            ->assertStatus(429)
            ->assertJson(['message' => __('ftdsk.errors.too_many_requests.text', [], 'en')]);

        // Web size adresas (D-283): 404, 403 ir 429 (HTML ir JSON) taip pat vyksta svečio kalba.
        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.5'])
            ->get('/jonas/'.$this->album->slug.'/'.str_repeat('0', 26).'/web')
            ->assertNotFound()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.not_found.title', [], 'en'));

        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);

        $webUrl = route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);
        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.6'])
            ->get($webUrl)
            ->assertForbidden()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.forbidden.title', [], 'en'));

        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.3'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/web')
            ->assertNotFound();

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.3'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/web')
            ->assertStatus(429)
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.errors.too_many_requests.title', [], 'en'));

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.4'])
            ->get('/jonas/nerasta/'.str_repeat('0', 26).'/web')
            ->assertNotFound();

        $en()->withServerVariables(['REMOTE_ADDR' => '10.9.9.4'])
            ->getJson('/jonas/nerasta/'.str_repeat('0', 26).'/web')
            ->assertStatus(429)
            ->assertJson(['message' => __('ftdsk.errors.too_many_requests.text', [], 'en')]);
    }

    public function test_cabinet_login_invite_and_landing_ignore_guest_locale_cookie_and_header(): void
    {
        $invite = $this->issueInvite();
        $token = $invite['token'];
        $device = $this->signIn();

        $asEnglishGuest = fn () => $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->withCookie(GuestLocale::cookieName(), 'en');

        // Pakvietimas (tiek galiojantis, tiek neegzistuojantis) – lietuviškai.
        $asEnglishGuest()->get(route('invite.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText(__('ftdsk.invite.title', [], 'lt'));

        $asEnglishGuest()->get(route('invite.show', ['token' => str_repeat('x', 43)]))
            ->assertNotFound()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText(__('ftdsk.invite.unusable.title', [], 'lt'));

        // Prisijungimas – lietuviškai.
        $asEnglishGuest()->get(route('login'))
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText(__('ftdsk.login.title', [], 'lt'));

        // Kabinetas – lietuviškai.
        foreach ([route('app.albums'), route('app.profile'), route('app.devices')] as $cabinetUrl) {
            $this->asDevice($device)
                ->withHeader('Accept-Language', 'en')
                ->withCookie(GuestLocale::cookieName(), 'en')
                ->get($cabinetUrl)
                ->assertOk()
                ->assertSee('<html lang="lt">', false)
                ->assertSeeText(__('ftdsk.nav.albums', [], 'lt'));
        }

        // Liko neįtakotas ir pradinis puslapis.
        config(['ftdsk.landing.enabled' => true]);
        $asEnglishGuest()->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText(__('landing.hero.title_line_1', [], 'lt'));

        $this->withHeader('Accept-Language', 'lt')
            ->withCookie(GuestLocale::cookieName(), 'lt')
            ->get(route('home.en'))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('landing.hero.title_line_1', [], 'en'));

        // Apsauga, kad neliktų neatitikimų su Invite modelio importu.
        $this->assertSame(1, Invite::query()->whereKey($invite['invite']->id)->count());
    }

    public function test_report_form_uses_guest_locale_cookie_and_accept_language_header(): void
    {
        $reportUrl = route('report', ['url' => $this->urlOf($this->album)]);

        // Numatytoji kalba – lietuvių.
        $this->get($reportUrl)
            ->assertOk()
            ->assertSee('<html lang="lt">', false)
            ->assertSeeText(__('ftdsk.report.title', [], 'lt'))
            ->assertSeeText(__('ftdsk.report.category_label', [], 'lt'))
            ->assertSeeText(__('ftdsk.report.good_faith', [], 'lt'))
            ->assertSeeText(__('ftdsk.report.submit', [], 'lt'));

        // Pirmas užėjimas su Accept-Language: en – anglų kalba.
        $enResponse = $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get($reportUrl)
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.report.title', [], 'en'))
            ->assertSeeText(__('ftdsk.report.lead', [], 'en'))
            ->assertSeeText(__('ftdsk.report.url', [], 'en'))
            ->assertSeeText(__('ftdsk.report.category_label', [], 'en'))
            ->assertSeeText(__('ftdsk.report.explanation', [], 'en'))
            ->assertSeeText(__('ftdsk.report.name', [], 'en'))
            ->assertSeeText(__('ftdsk.report.email', [], 'en'))
            ->assertSeeText(__('ftdsk.report.email_hint', [], 'en'))
            ->assertSeeText(__('ftdsk.report.good_faith', [], 'en'))
            ->assertSeeText(__('ftdsk.report.submit', [], 'en'))
            ->assertSeeText(__('ftdsk.report.contact', ['email' => (string) config('ftdsk.landing.contact_email')], 'en'));

        foreach (ReportCategory::cases() as $category) {
            $enResponse->assertSeeText(__('ftdsk.report.category.'.$category->value, [], 'en'));
        }

        // Slapukas „en“ stipresnis už Accept-Language: lt.
        $this->withHeader('Accept-Language', 'lt-LT,lt;q=0.9')
            ->withCookie(GuestLocale::cookieName(), 'en')
            ->get($reportUrl)
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.report.title', [], 'en'));
    }

    public function test_report_form_validation_errors_follow_english_guest_locale(): void
    {
        $started = Crypt::encryptString((string) Carbon::now()->subSeconds(10)->getTimestamp());

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->from(route('report'))
            ->followingRedirects()
            ->post(route('report.store'), [
                'url' => '',
                'category' => 'invalid',
                'explanation' => '',
                'reporter_email' => 'not-an-email',
                'started' => $started,
            ])
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.report.error.url', [], 'en'))
            ->assertSeeText(__('ftdsk.report.error.category', [], 'en'))
            ->assertSeeText(__('ftdsk.report.error.explanation', [], 'en'))
            ->assertSeeText(__('ftdsk.report.error.email', [], 'en'))
            ->assertSeeText(__('ftdsk.report.error.good_faith', [], 'en'));

        $maxExplanation = (int) config('ftdsk.reports.explanation_max_length');

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->from(route('report'))
            ->followingRedirects()
            ->post(route('report.store'), [
                'url' => 'https://example.com/item',
                'category' => ReportCategory::Other->value,
                'explanation' => str_repeat('a', $maxExplanation + 1),
                'reporter_name' => str_repeat('b', 201),
                'reporter_email' => 'reporter@example.com',
                'good_faith' => '1',
                'started' => $started,
            ])
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.report.error.explanation_max', ['max' => $maxExplanation], 'en'))
            ->assertSeeText(__('ftdsk.report.error.name', [], 'en'));
    }

    public function test_report_form_submission_with_english_cookie_stores_identical_report_and_sends_lithuanian_mail(): void
    {
        $this->app->instance(AlertChannel::class, new FakeAlertChannel);
        Queue::fake();
        Mail::fake();

        $photo = $this->ready('a.jpg');
        $targetUrl = $this->photoUrlOf($photo);
        $started = Crypt::encryptString((string) Carbon::now()->subSeconds(10)->getTimestamp());

        $payload = [
            'url' => $targetUrl,
            'category' => ReportCategory::Copyright->value,
            'explanation' => 'Unauthorized photo publication.',
            'reporter_name' => 'Ona Žėrutė',
            'reporter_email' => 'ona@example.lt',
            'good_faith' => '1',
            'started' => $started,
        ];

        $this->from(route('report'))
            ->post(route('report.store'), $payload)
            ->assertRedirect(route('report'));

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->from(route('report'))
            ->post(route('report.store'), $payload)
            ->assertRedirect(route('report'));

        $this->withCookie(GuestLocale::cookieName(), 'en')
            ->get(route('report'))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSeeText(__('ftdsk.report.sent', [], 'en'))
            ->assertDontSee('name="good_faith"', false);

        [$ltReport, $enReport] = ContentReport::query()->orderBy('id')->get()->all();

        $this->assertSame($ltReport->url, $enReport->url);
        $this->assertSame($ltReport->album_id, $enReport->album_id);
        $this->assertSame($ltReport->photo_id, $enReport->photo_id);
        $this->assertSame($ltReport->category, $enReport->category);
        $this->assertSame($ltReport->explanation, $enReport->explanation);
        $this->assertSame($ltReport->reporter_name, $enReport->reporter_name);
        $this->assertSame($ltReport->reporter_email, $enReport->reporter_email);
        $this->assertSame(ReportStatus::New, $enReport->status);
        $this->assertNotNull($enReport->good_faith_at);

        Queue::assertPushed(SendReportReceipt::class, fn (SendReportReceipt $job): bool => $job->reportId === $enReport->id);

        App::setLocale('en');
        try {
            (new SendReportReceipt($enReport->id))->handle();
        } finally {
            App::setLocale('lt');
        }

        Mail::assertSentCount(1);
        Mail::assertSent(ReportReceived::class, function (ReportReceived $mail): bool {
            $rendered = $mail->render();

            return $mail->hasTo('ona@example.lt')
                && $mail->locale === 'lt'
                && $mail->envelope()->subject === __('ftdsk.report.mail.subject', [], 'lt')
                && str_contains($rendered, 'Gavome jūsų pranešimą dėl turinio adresu')
                && str_contains($rendered, __('ftdsk.report.mail.signature', [], 'lt'));
        });
    }

    public function test_lithuanian_and_english_guest_translation_trees_and_placeholders_match(): void
    {
        /** @var array<string, mixed> $lt */
        $lt = require lang_path('lt/ftdsk.php');
        /** @var array<string, mixed> $en */
        $en = require lang_path('en/ftdsk.php');

        // Tik svečio raktai: likusio failo pilnumą tikrina Lang/CompletenessTest (LOC3).
        $guestSlice = static function (array $messages): array {
            $slice = array_intersect_key($messages, array_flip(['brand', 'gallery', 'errors']));
            $report = $messages['report'];
            $blocked = $messages['blocked'];
            assert(is_array($report) && is_array($blocked));
            $slice['report'] = array_intersect_key(
                $report,
                array_flip([
                    'link',
                    'title',
                    'lead',
                    'url',
                    'category_label',
                    'category',
                    'explanation',
                    'name',
                    'email',
                    'email_hint',
                    'good_faith',
                    'submit',
                    'sent',
                    'contact',
                    'error',
                ]),
            );
            $slice['blocked'] = [
                'title' => $blocked['title'],
                'guest' => $blocked['guest'],
            ];

            return $slice;
        };

        $this->assertTranslationTreesMatch($guestSlice($lt), $guestSlice($en), 'ftdsk');

        foreach (ReportCategory::cases() as $category) {
            $key = 'ftdsk.report.category.'.$category->value;
            $this->assertNotSame($key, __($key, [], 'lt'));
            $this->assertNotSame($key, __($key, [], 'en'));
        }

        // Kiekvienas vertimo raktas svečio ir /pranesti šablonuose, klaidose bei valdikliuose turi būti tik iš leidžiamų raktų.
        $files = [
            base_path('app/Http/Controllers/GalleryController.php'),
            base_path('app/Http/Controllers/ReportController.php'),
        ];
        foreach ([resource_path('views/gallery'), resource_path('views/report'), resource_path('views/errors')] as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        $allowedExtraKeys = ['ftdsk.blocked.title', 'ftdsk.blocked.guest'];

        foreach ($files as $path) {
            $contents = (string) file_get_contents($path);
            preg_match_all('/(?:__|trans_choice)\(\s*[\'"]([^\'"]+)[\'"]/', $contents, $matches);
            foreach ($matches[1] as $key) {
                if (str_ends_with($key, '.')) {
                    continue;
                }
                if (! in_array($key, $allowedExtraKeys, true)) {
                    $this->assertMatchesRegularExpression(
                        '/^(ftdsk\.(brand|gallery|errors|report\.(?!mail\.|decision\.))|guests\.gallery(\.|$))/',
                        $key,
                        "Unexpected translation key {$key} in {$path}",
                    );
                }
                $this->assertNotSame($key, __($key, [], 'lt'), "Missing lt translation for {$key}");
                $this->assertNotSame($key, __($key, [], 'en'), "Missing en translation for {$key}");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    private function assertTranslationTreesMatch(array $expected, array $actual, string $prefix): void
    {
        $expectedKeys = array_keys($expected);
        $actualKeys = array_keys($actual);
        sort($expectedKeys);
        sort($actualKeys);

        $this->assertSame($expectedKeys, $actualKeys, "Key mismatch at {$prefix}");

        foreach ($expected as $key => $value) {
            $path = "{$prefix}.{$key}";
            if (is_array($value)) {
                $this->assertIsArray($actual[$key], "Expected array at {$path}");
                $this->assertTranslationTreesMatch($value, $actual[$key], $path);

                continue;
            }

            $this->assertIsString($value, "Expected string at {$path}");
            $this->assertIsString($actual[$key], "Expected string at {$path}");
            $this->assertNotSame('', trim($actual[$key]), "Empty translation at {$path}");

            preg_match_all('/:[a-z_]+/', $value, $ltPlaceholders);
            preg_match_all('/:[a-z_]+/', $actual[$key], $enPlaceholders);
            $ltVars = array_values(array_unique($ltPlaceholders[0]));
            $enVars = array_values(array_unique($enPlaceholders[0]));
            sort($ltVars);
            sort($enVars);
            $this->assertSame($ltVars, $enVars, "Placeholder mismatch at {$path}");
        }
    }
}
