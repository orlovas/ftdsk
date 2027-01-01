<?php

namespace App\Providers;

use App\Alerts\AlertChannel;
use App\Alerts\AlertSender;
use App\Alerts\LogAlertChannel;
use App\Alerts\TelegramAlertChannel;
use App\Http\Composers\CabinetNav;
use App\Http\DeviceCookie;
use App\Media\MediaRegistry;
use App\Processing\PreviewRenderer;
use App\Processing\ShareRenderer;
use App\Processing\VipsShareRenderer;
use App\Services\Billing\AfterCommitAlerts;
use App\Services\GalleryAccess;
use App\Services\PaymentGateway;
use App\Services\StripePaymentGateway;
use App\Storage\ArchiveStore;
use App\Storage\BunnyPreviewStore;
use App\Storage\FolderPreviewStore;
use App\Storage\OriginalStore;
use App\Storage\PreviewStore;
use App\Storage\S3OriginalStore;
use App\Storage\SftpArchiveStore;
use App\Support\HelpHost;
use App\Support\SecretToken;
use App\Support\Subdomains;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(S3OriginalStore::class, fn () => new S3OriginalStore(config('ftdsk.originals')));
        $this->app->bind(OriginalStore::class, S3OriginalStore::class);

        $this->app->singleton(ArchiveStore::class, function (): SftpArchiveStore {
            // Be serverio rakto atspaudo prisijungimą galima pasiklausyti, o per jį keliauja visi originalai.
            if (! $this->app->environment(['local', 'testing']) && blank(config('ftdsk.archive.host_fingerprint'))) {
                throw new InvalidArgumentException('ARCHIVE_HOST_FINGERPRINT is required outside local and testing.');
            }

            return new SftpArchiveStore(config('ftdsk.archive'));
        });

        // Mokėjimai (D-482): Stripe tik per šį jungimą; testai pakeičia šliuzą FakePaymentGateway.
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => new StripePaymentGateway((string) config('ftdsk.billing.stripe_secret')));
        $this->app->scoped(AfterCommitAlerts::class, fn (): AfterCommitAlerts => new AfterCommitAlerts($this->app->make(AlertSender::class)));

        $this->app->bind(AlertChannel::class, fn (): AlertChannel => match (config('ftdsk.alerts.driver')) {
            'log' => new LogAlertChannel,
            'telegram' => $this->telegramChannel(),
            default => throw new InvalidArgumentException('Unknown alerts driver: '.config('ftdsk.alerts.driver')),
        });

        $this->app->bind(PreviewStore::class, fn () => match (config('ftdsk.previews.driver')) {
            'folder' => new FolderPreviewStore(config('ftdsk.previews.folder.path')),
            'bunny' => new BunnyPreviewStore(config('ftdsk.previews.bunny')),
            default => throw new InvalidArgumentException('Unknown previews driver: '.config('ftdsk.previews.driver')),
        });

        $this->app->bind(MediaRegistry::class, fn () => new MediaRegistry((array) config('ftdsk.media.types')));

        $this->app->bind(PreviewRenderer::class, fn () => new PreviewRenderer(
            config('ftdsk.processing.variants'),
            config('ftdsk.processing.fail_on'),
            config('ftdsk.processing.background'),
            (int) config('ftdsk.processing.max_image_pixels'),
        ));

        $this->app->bind(ShareRenderer::class, fn () => new VipsShareRenderer(config('ftdsk.share_image')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('app._nav', CabinetNav::class);

        if ((bool) config('ftdsk.landing.enabled') && blank(config('ftdsk.landing.contact_email'))) {
            throw new InvalidArgumentException('LANDING_CONTACT_EMAIL is required when LANDING_ENABLED=true.');
        }

        // „__Host-“ slapuką naršyklė atmeta be Secure, su domain ar ne kelyje „/“: visi liktų neprisijungę, o klaidos nebūtų matyti.
        if ((str_starts_with((string) config('session.cookie'), '__Host-') || str_starts_with(DeviceCookie::name(), '__Host-'))
            && (config('session.domain') !== null || config('session.secure') !== true || config('session.path') !== '/')) {
            throw new InvalidArgumentException('A __Host- session cookie needs SESSION_DOMAIN empty, SESSION_SECURE_COOKIE=true and SESSION_PATH=/ (or set FTDSK_COOKIE_PREFIX empty).');
        }

        // Subdomene (G4) galima tik galerija: kitus maršrutus atmeta Subdomains::guard, kol jie dar
        // nepaleido middleware. Pagalbos serverį anksčiau patikrina HelpHostGate, ir čia jis praleidžiamas: vietoje
        // help.localhost kitaip būtų laikomas fotografo subdomenu.
        Event::listen(RouteMatched::class, fn (RouteMatched $matched) => HelpHost::is($matched->request)
            ? null
            : Subdomains::guard($matched->request, $matched->route));

        // Pasirašytų nuorodų išdavimo ribos (ftdsk.rate_limits). Maršrutai – routes/web.php, middleware throttle:….
        // Svečiams – pagal tinklą; fotografui – pagal paskyrą. Laravel throttle paleidžia anksčiau už AuthenticateDevice
        // (middleware prioritetas), todėl paskyra imama iš įrenginio slapuko; be jo – pagal tinklą, o AuthenticateDevice atmes.
        RateLimiter::for('signed-links', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.signed_links_per_minute'))
            ->by('signed-links:'.$this->guestNetwork($request)));
        RateLimiter::for('raw-links', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.raw_links_per_minute'))
            ->by('raw-links:'.$this->guestNetwork($request)));
        RateLimiter::for('upload-links', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.upload_links_per_minute'))
            ->by('upload-links:'.(DeviceCookie::device($request)->account_id ?? $this->guestNetwork($request))));
        // Pirkimo forma (B4): atskira riba paskyrai, kad neteisingi pateikimai nesidalytų bendra throttle:10,1 korzina su pakvietimais.
        RateLimiter::for('billing-checkout', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.billing_checkout_per_minute'))
            ->by('billing-checkout:'.(DeviceCookie::device($request)->account_id ?? $this->guestNetwork($request))));
        // Stripe vebhukas (D-487): parašas tikrinamas valdiklyje, čia tik apsauga nuo užtvindymo.
        RateLimiter::for('stripe-webhook', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.stripe_webhook_per_minute'))
            ->by('stripe-webhook:'.$this->guestNetwork($request)));
        // Svečio širdelės (docs/favorites.md): rašymas be prisijungimo, todėl ribojama kiekviena užklausa.
        RateLimiter::for('guest-favorites', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.guest_favorites_per_minute'))
            ->by('guest-favorites:'.$this->guestNetwork($request)));
        RateLimiter::for('guest-identify', fn (Request $request): Limit => Limit::perMinute((int) config('ftdsk.rate_limits.guest_identify_per_minute'))
            ->by('guest-identify:'.$this->guestNetwork($request)));
        // Lightroom API: pagal tokeną (maišą, ne patį) ir atskirai pagal tinklą, kad netikri tokenai neapeitų ribos.
        RateLimiter::for('api', function (Request $request): array {
            $network = $this->guestNetwork($request);
            $secret = (string) $request->bearerToken();

            return [
                Limit::perMinute((int) config('ftdsk.rate_limits.api_per_network_per_minute'))->by('api-network:'.$network),
                Limit::perMinute((int) config('ftdsk.rate_limits.api_per_token_per_minute'))
                    ->by('api-token:'.($secret === '' ? $network : SecretToken::hash($secret))),
            ];
        });
        // Pranešimai apie turinį (D-273): pateikimai iš vieno tinklo per valandą; IP niekur kitur nesaugomas (D-304).
        RateLimiter::for('reports', fn (Request $request): Limit => Limit::perHour((int) config('ftdsk.reports.per_network_per_hour'))
            ->by('reports:'.$this->guestNetwork($request)));
        // Atvira registracija (D-415): pateikimai iš vieno tinklo (IPv6 /48) per valandą.
        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour((int) config('ftdsk.register.per_network_per_hour'))
            ->by('register:'.$this->app->make(GalleryAccess::class)->loginNetwork($request)));
    }

    private function guestNetwork(Request $request): string
    {
        return $this->app->make(GalleryAccess::class)->guestNetwork($request);
    }

    /**
     * Tikras čatas vietoje neskamba be aiškaus leidimo: vietinis .env dažnai rodo į tikrus tiekėjus (D-179).
     */
    private function telegramChannel(): TelegramAlertChannel
    {
        if ($this->app->environment(['local', 'testing']) && ! config('ftdsk.alerts.telegram.allow_in_local')) {
            throw new InvalidArgumentException('Telegram alerts are refused in local and testing environments (ALERTS_TELEGRAM_ALLOW_LOCAL=true allows them).');
        }

        return new TelegramAlertChannel(config('ftdsk.alerts.telegram'));
    }
}
