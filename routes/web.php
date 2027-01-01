<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminLoginController;
use App\Http\Controllers\AlbumAccessController;
use App\Http\Controllers\AlbumController;
use App\Http\Controllers\AlbumCoverController;
use App\Http\Controllers\AlbumDetailsController;
use App\Http\Controllers\AlbumGuestsController;
use App\Http\Controllers\AlbumOrderController;
use App\Http\Controllers\AlbumPhotosController;
use App\Http\Controllers\AlbumPhotoSectionController;
use App\Http\Controllers\AlbumPinController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingSubscriptionController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FavoritesController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\GalleryPinController;
use App\Http\Controllers\GuestLocaleController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LightroomController;
use App\Http\Controllers\LocalPreviewController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PhotographerController;
use App\Http\Controllers\RawFilesController;
use App\Http\Controllers\RawUploadController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SiteFilesController;
use App\Http\Controllers\SlugController;
use App\Http\Controllers\TrashController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthenticateDevice;
use App\Http\Middleware\EnsureAlbumOwner;
use App\Http\Middleware\SetAccountLocale;
use App\Http\Middleware\SetLocale;
use App\Support\HelpHost;
use App\Support\Locales;
use App\Support\Subdomains;
use Illuminate\Support\Facades\Route;

// Raudona zona (CLAUDE.md): čia sprendžiama, kuri maršrutų grupė kokį middleware turi, t. y. kas pasiekiama be prisijungimo.
// Kiekvieną grupę paaiškina komentaras prie jos; galerijos adresai {fotografas}/{galerija} ir fotografo puslapis – paskutiniai.

// Pagalbos serveris (HelpHost): pirmas, nes vietoje help.localhost tiktų ir fotografo subdomenui. Be „web“ grupės – jame
// nėra sesijos, slapukų ir formų. Kas jame atidaroma, sprendžia HelpHost::guard. /pagalba ir /help – nuoroda į pagalbą iš
// pagrindinio domeno, kol pagalba išjungta – 404. Be FTDSK_HELP_HOST nė vieno iš šių maršrutų nėra.
if (HelpHost::name() !== '') {
    Route::domain(HelpHost::name())->withoutMiddleware('web')->group(base_path('routes/help.php'));
    Route::get('/pagalba', [HelpController::class, 'link']);
    Route::get('/help', [HelpController::class, 'link']);
}

// Fotografo puslapis subdomene „/“: prieš pradinį puslapį, nes šis maršrutas be domeno tiktų ir subdomenui.
if (Subdomains::root() !== '') {
    Route::domain('{photographer}.'.Subdomains::root())
        ->get('/', PhotographerController::class)
        ->middleware(SetLocale::class)
        ->name('gallery.sub.author');
}

// Failai robotams: be „web“ grupės – nei slapukų, nei sesijos. robots.txt atsako kiekvienam serveriui savaip, todėl veikia ir
// subdomene (Subdomains::SHARED_ROUTES); sitemap.xml – tik pagrindiniame domene.
Route::withoutMiddleware('web')->group(function () {
    Route::get('/robots.txt', [SiteFilesController::class, 'robots'])->name('robots');
    Route::get('/sitemap.xml', [SiteFilesController::class, 'sitemap'])->name('sitemap');
});

// Pradinis puslapis, kainos ir perkėlimas kiekvienai kalbai (ftdsk.locales): numatytoji – „/“ ir „/kainos“, kitos – po „/<kalba>“; kalba –
// iš adreso (Locales::resolve). Vieši, tik skaitomi puslapiai; kol pradinis puslapis išjungtas, visi, išskyrus „/“, – 404.
foreach (Locales::all() as $locale) {
    $default = $locale === Locales::default();
    Route::get($default ? '/' : '/'.$locale, [LandingController::class, 'show'])
        ->defaults('locale', $locale)
        ->middleware(SetLocale::class)
        ->name(Locales::homeRoute($locale));
    Route::get($default ? '/kainos' : '/'.$locale.'/pricing', [LandingController::class, 'pricing'])
        ->defaults('locale', $locale)
        ->middleware(SetLocale::class)
        ->name(Locales::pageRoute('pricing', $locale));
    Route::get($default ? '/perkelti-galerijas' : '/'.$locale.'/move-galleries', [LandingController::class, 'move'])
        ->defaults('locale', $locale)
        ->middleware(SetLocale::class)
        ->name(Locales::pageRoute('move', $locale));
}
// Teisiniai puslapiai (24-LEGAL-PROD.md): sąlygos, jų priedas DPA, privatumo politika, subtvarkytojai. Vieši, kalba – kaip
// svečio (D-331), prisijungusiam fotografui – paskyros (LegalController). Pirmi segmentai „salygos“, „privatumas“,
// „subtvarkytojai“ rezervuoti, todėl su galerijomis nesikerta.
Route::middleware(SetLocale::class)->group(function () {
    Route::get('/salygos', [LegalController::class, 'terms'])->name('legal.terms');
    Route::get('/salygos/duomenu-tvarkymas', [LegalController::class, 'dpa'])->name('legal.dpa');
    Route::get('/privatumas', [LegalController::class, 'privacy'])->name('legal.privacy');
    Route::get('/subtvarkytojai', [LegalController::class, 'subprocessors'])->name('legal.subprocessors');
});
// Pranešimas apie neteisėtą turinį (DSA 16 str., D-273, D-320). Riba vienam tinklui – throttle:reports (AppServiceProvider).
Route::middleware(SetLocale::class)->group(function () {
    Route::get('/pranesti', [ReportController::class, 'create'])->name('report');
    Route::post('/pranesti', [ReportController::class, 'store'])->middleware('throttle:reports')->name('report.store');
});

// Atvira registracija (D-316…D-318, D-415, G2): kalba – kaip svečio (slapukas, Accept-Language). Patvirtinimo nuoroda –
// /login/{token}. Riba vienam tinklui (IPv6 /48) – throttle:register (AppServiceProvider); laiškų riba adresui – LoginMailLimiter.
Route::middleware(SetLocale::class)->group(function () {
    Route::get('/registracija', [RegisterController::class, 'create'])->name('register');
    Route::post('/registracija', [RegisterController::class, 'store'])->middleware('throttle:register')->name('register.store');
});

// Puslapiai iki prisijungimo: pakvietimas, nuoroda iš laiško, el. pašto patvirtinimas. Grupė parenka tik kalbą – kaip svečio
// (slapukas, Accept-Language); užklausų ribos – prie kiekvieno maršruto.
Route::middleware(SetLocale::class)->group(function () {
    Route::get('/invite/{token}', [InviteController::class, 'show'])->middleware('throttle:30,1,token-page')->name('invite.show');
    Route::post('/invite/{token}', [InviteController::class, 'activate'])
        ->middleware('throttle:10,1')
        ->name('invite.activate');

    // Prisijungimas naujame įrenginyje nuoroda iš laiško (D-073); užklausų ir laiškų ribos – LoginController::send().
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'send'])->name('login.send');
    Route::get('/login/{token}', [LoginController::class, 'show'])->middleware('throttle:30,1,token-page')->name('login.show');
    Route::post('/login/{token}', [LoginController::class, 'activate'])
        ->middleware('throttle:10,1')
        ->name('login.activate');

    // El. pašto keitimo patvirtinimas (W5b, D-208): GET parodo, POST pritaiko. Trys dalys, žetonas 64 ženklai – su galerijos
    // nuotraukos adresu (26 ženklai) nesikerta, o „login“ – rezervuotas žodis.
    Route::get('/login/email/{token}', [EmailChangeController::class, 'show'])
        ->middleware('throttle:10,1')
        ->name('email-change.show');
    Route::post('/login/email/{token}', [EmailChangeController::class, 'apply'])
        ->middleware('throttle:10,1')
        ->name('email-change.apply');
});

// Paslaugos savininko administravimas (ADR-B17, D-200): tik su ADMIN_ENABLED=true ir būtinai prieš galerijos
// maršrutus, nes /admin/x tinka galerijos šablonui. Visi routes/admin.php maršrutai gauna AuthenticateAdmin čia;
// kad nė vienas jo nenusiima, tikrina AdminLoginTest ir tests/Architecture. Rašymo maršrutai – tik prisijungimas ir atsijungimas;
// veiksmai (W3+) – tik su AuthorizeAdminAction::for(AdminAction::...) (AdminActionRoutesTest).
if (config('ftdsk.admin.enabled')) {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'store'])->name('login.store');

        Route::middleware(AuthenticateAdmin::class)->group(function () {
            Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');
            Route::group([], base_path('routes/admin.php'));
        });
    });
}

Route::middleware([AuthenticateDevice::class, SetAccountLocale::class])->prefix('app')->group(function () {
    Route::get('/', [AlbumController::class, 'index'])->name('app.albums');

    Route::get('/albums/new', [UploadController::class, 'create'])->name('app.albums.create');
    Route::post('/albums', [AlbumController::class, 'store'])->name('app.albums.store');

    Route::middleware(EnsureAlbumOwner::class)->prefix('albums/{album}')->group(function () {
        Route::get('/', [UploadController::class, 'show'])->name('app.albums.show');
        Route::get('/share', [UploadController::class, 'share'])->name('app.albums.share');
        Route::get('/details', [AlbumDetailsController::class, 'edit'])->name('app.albums.details');
        Route::post('/details', [AlbumDetailsController::class, 'update'])->name('app.albums.details.update');
        Route::get('/photos', [AlbumPhotosController::class, 'index'])->name('app.albums.photos');
        Route::post('/photos/delete', [AlbumPhotosController::class, 'destroy'])->name('app.albums.photos.delete');
        // Pažymėtų perkėlimas į kitą skyrių ir jo „Atkurti“ (tik JSON).
        Route::post('/photos/section', [AlbumPhotoSectionController::class, 'update'])->name('app.albums.photos.section');
        Route::post('/photos/section/undo', [AlbumPhotoSectionController::class, 'undo'])->name('app.albums.photos.section.undo');
        // Šiukšlinė (F3): ištrintos šios galerijos nuotraukos ir pačios galerijos perkėlimas.
        Route::get('/trash', [TrashController::class, 'photos'])->name('app.albums.trash');
        Route::post('/trash', [TrashController::class, 'restorePhotos'])->name('app.albums.trash.restore');
        Route::get('/delete', [TrashController::class, 'confirm'])->name('app.albums.delete');
        Route::post('/delete', [TrashController::class, 'trashAlbum'])->name('app.albums.delete.store');
        Route::get('/access', [AlbumAccessController::class, 'edit'])->name('app.albums.access');
        Route::post('/access', [AlbumAccessController::class, 'update'])->name('app.albums.access.update');
        // PIN atsisiuntimui (D-446…D-449): atskira forma tame pačiame ekrane.
        Route::post('/access/pin', [AlbumPinController::class, 'update'])->name('app.albums.access.pin');
        // Svečiai ir jų atrankos (D-282, F2). Svečio id ieškomas tik šiame albume.
        Route::get('/guests', [AlbumGuestsController::class, 'index'])->name('app.albums.guests');
        Route::post('/guests', [AlbumGuestsController::class, 'store'])->name('app.albums.guests.store');
        Route::post('/guests/ask', [AlbumGuestsController::class, 'ask'])->name('app.albums.guests.ask');
        Route::post('/guests/{guest}/reopen', [AlbumGuestsController::class, 'reopen'])->name('app.albums.guests.reopen');
        Route::post('/guests/{guest}/delete', [AlbumGuestsController::class, 'destroy'])->name('app.albums.guests.delete');
        Route::get('/cover', [AlbumCoverController::class, 'edit'])->name('app.albums.cover');
        Route::post('/cover', [AlbumCoverController::class, 'update'])->name('app.albums.cover.update');
        Route::get('/order', [AlbumOrderController::class, 'edit'])->name('app.albums.order');
        Route::post('/order', [AlbumOrderController::class, 'update'])->name('app.albums.order.update');
        Route::post('/order/photos', [AlbumOrderController::class, 'photos'])->name('app.albums.order.photos');
        Route::post('/order/sections', [AlbumOrderController::class, 'sections'])->name('app.albums.order.sections');
        Route::post('/uploads/plan', [UploadController::class, 'plan'])->name('app.albums.uploads.plan');
        Route::post('/uploads', [UploadController::class, 'open'])->middleware('throttle:upload-links')->name('app.albums.uploads.open');
        Route::post('/photos/{photo}/uploaded', [UploadController::class, 'uploaded'])->name('app.albums.photos.uploaded');
        // RAW (D-352): įkelti – tik ftdsk+; sąrašas, trynimas ir atkūrimas veikia ir planui pasibaigus (tikrina valdikliai).
        Route::get('/raw', [RawFilesController::class, 'show'])->name('app.albums.raw');
        Route::post('/raw/delete', [RawFilesController::class, 'destroy'])->name('app.albums.raw.delete');
        Route::post('/raw/restore', [RawFilesController::class, 'restore'])->name('app.albums.raw.restore');
        Route::get('/raw/files', [RawFilesController::class, 'files'])->name('app.albums.raw.files');
        Route::get('/raw/{raw}/download', [RawFilesController::class, 'download'])->name('app.albums.raw.download');
        Route::post('/raw/guests', [RawFilesController::class, 'guests'])->name('app.albums.raw.guests');
        Route::post('/raw/plan', [RawUploadController::class, 'plan'])->name('app.albums.raw.plan');
        Route::post('/raw', [RawUploadController::class, 'open'])->middleware('throttle:upload-links')->name('app.albums.raw.open');
        Route::post('/raw/{raw}/uploaded', [RawUploadController::class, 'uploaded'])->name('app.albums.raw.uploaded');
    });

    Route::post('/account/email', [AccountController::class, 'email'])->middleware('throttle:10,1')->name('app.account.email');
    Route::get('/profile', [AccountController::class, 'profile'])->name('app.profile');
    Route::post('/profile', [AccountController::class, 'updateProfile'])->name('app.profile.update');

    // Šiukšlinė (F3). Perkelta galerija pro EnsureAlbumOwner nepraeina, todėl atkūrimas – čia, savininką tikrina valdiklis.
    Route::get('/trash', [TrashController::class, 'index'])->name('app.trash');
    Route::post('/trash/albums/{album}', [TrashController::class, 'restoreAlbum'])->name('app.trash.albums.restore');

    // Adreso dalies keitimas (D-346): tik kol nėra paskelbtos galerijos.
    Route::get('/address', [SlugController::class, 'edit'])->name('app.slug');
    Route::post('/address', [SlugController::class, 'update'])->middleware('throttle:10,1')->name('app.slug.update');

    // Lightroom įskiepio tokenai (L6, L7).
    Route::get('/lightroom', [LightroomController::class, 'index'])->name('app.lightroom');
    Route::post('/lightroom/tokens', [LightroomController::class, 'store'])->name('app.lightroom.tokens.store');
    Route::post('/lightroom/tokens/{token}/revoke', [LightroomController::class, 'revoke'])->name('app.lightroom.tokens.revoke');

    // Visų albumų eksportas (D-450…D-452): tik šios paskyros; failai – pasirašytomis saugyklos nuorodomis.
    Route::get('/export', [ExportController::class, 'show'])->name('app.export');
    Route::post('/export', [ExportController::class, 'store'])->middleware('throttle:10,1')->name('app.export.store');
    Route::get('/export/data', [ExportController::class, 'data'])->middleware('throttle:signed-links')->name('app.export.data');
    Route::get('/export/parts/{part}', [ExportController::class, 'part'])->middleware('throttle:signed-links')->name('app.export.part');

    // ftdsk+ pirkimas (B4, B10): forma, Checkout Session, grįžimas iš Stripe. Planą keičia tik Stripe vebhukas.
    Route::get('/billing', [BillingController::class, 'show'])->name('app.billing');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:billing-checkout')->name('app.billing.checkout');
    Route::get('/billing/return', [BillingController::class, 'returned'])->name('app.billing.return');
    // Sąskaitos (ToS 5.7): tik savo; veikia ir išjungus pirkimą; PDF – per pasirašytą saugyklos adresą.
    Route::get('/billing/invoices', [InvoiceController::class, 'index'])->name('app.billing.invoices');
    Route::get('/billing/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('throttle:signed-links')->name('app.billing.invoice');
    // Prenumeratos kabinetas: atšaukti, tęsti, kortelė, mėnuo ↔ metai. Tos pačios vėliavos ir užklausų riba kaip pirkimas; planą keičia tik atsisakymas per 14 dienų.
    Route::post('/billing/cancel', [BillingSubscriptionController::class, 'cancel'])->middleware('throttle:billing-checkout')->name('app.billing.cancel');
    Route::post('/billing/withdraw', [BillingSubscriptionController::class, 'withdraw'])->middleware('throttle:billing-checkout')->name('app.billing.withdraw');
    Route::post('/billing/resume', [BillingSubscriptionController::class, 'resume'])->middleware('throttle:billing-checkout')->name('app.billing.resume');
    Route::post('/billing/card', [BillingSubscriptionController::class, 'card'])->middleware('throttle:billing-checkout')->name('app.billing.card');
    Route::post('/billing/interval', [BillingSubscriptionController::class, 'interval'])->middleware('throttle:billing-checkout')->name('app.billing.interval');
    Route::post('/billing/interval/revert', [BillingSubscriptionController::class, 'revert'])->middleware('throttle:billing-checkout')->name('app.billing.interval.revert');

    Route::get('/devices', [DeviceController::class, 'index'])->name('app.devices');
    Route::post('/devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('app.devices.revoke');
});

// Vietoje Bunny peržiūras atiduoda pati programa; su kitu tvarkytuvu nei PREVIEWS_DRIVER=folder atsakymas 404.
Route::get('/_previews/{key}', [LocalPreviewController::class, 'show'])->where('key', 'p/.+')->name('previews.local');

// Svečio kalbos perjungiklis galerijoje (D-062, D-096): kelias su „_“, kad nesikirstų su fotografo adresu.
Route::post('/_locale', [GuestLocaleController::class, 'update'])->name('gallery.locale');

// Galerijos maršrutai – paskutiniai: bet koks kitas dviejų ar trijų dalių kelias gali būti galerija ar nuotrauka.
// Fotografo adreso dalis atitinka PhotographerSlug, o rezervuoti žodžiai (app, invite ...) negali tapti adresu.
// Tačiau šablonas /app/albums/{ulid} irgi tinka nuotraukai: nuo jo saugo tik tai, kad grupė /app aprašyta anksčiau
// (GalleryTest: test_the_photo_route_does_not_swallow_the_apps_three_part_addresses).
$slug = '[a-z0-9]+(?:-[a-z0-9]+)*';

// Tie patys galerijos maršrutai dviem būdais (G4): senu keliu ftd.sk/{fotografas}/{galerija} (nuorodos jau pas klientus,
// jos nekeičiamos) ir subdomene {fotografas}.ftd.sk/{galerija}. Subdomene „photographer“ – tas pats parametras, tik iš
// serverio vardo, todėl GalleryController abiem atvejais gauna tuos pačius argumentus. Vardai: gallery.* ir gallery.sub.*.
$galleryRoutes = function (string $prefix, string $name) use ($slug): void {
    $where = ['photographer' => $slug, 'gallery' => $slug];

    Route::middleware(SetLocale::class)->group(function () use ($prefix, $name, $where) {
        Route::get($prefix.'/{gallery}', [GalleryController::class, 'show'])
            ->where($where)
            ->name($name.'show');

        // Svečio slaptažodis (nuolatinis ar laikinas) tam pačiam adresui; bandymų riba – GalleryController::unlock().
        Route::post($prefix.'/{gallery}', [GalleryController::class, 'unlock'])
            ->where($where)
            ->name($name.'unlock');

        // Atsisiuntimo PIN (D-446…D-449): forma ir jos patikra; bandymų riba – GalleryPinController::check().
        Route::get($prefix.'/{gallery}/pin', [GalleryPinController::class, 'form'])
            ->where($where)
            ->name($name.'pin');

        Route::post($prefix.'/{gallery}/pin', [GalleryPinController::class, 'check'])
            ->where($where)
            ->name($name.'pin.check');

        // Visos galerijos ZIP: dalių sąrašas ir vienos dalies atsisiuntimas (nukreipimas į saugyklą).
        Route::get($prefix.'/{gallery}/zip', [GalleryController::class, 'zip'])
            ->where($where)
            ->name($name.'zip');

        Route::get($prefix.'/{gallery}/zip/{part}', [GalleryController::class, 'zipPart'])
            ->where($where + ['part' => '[0-9a-z]{26}'])
            ->middleware('throttle:signed-links')
            ->name($name.'zip.download');

        // RAW svečiui (Q-104): sąrašas ir vieno failo pasirašyta nuoroda; teisę tikrina GalleryController ir GalleryAccess.
        Route::get($prefix.'/{gallery}/raw', [GalleryController::class, 'raw'])
            ->where($where)
            ->name($name.'raw');

        Route::get($prefix.'/{gallery}/raw/files', [GalleryController::class, 'rawFiles'])
            ->where($where)
            ->name($name.'raw.files');

        Route::get($prefix.'/{gallery}/raw/{raw}', [GalleryController::class, 'rawDownload'])
            ->where($where + ['raw' => '[0-9a-z]{26}'])
            ->middleware('throttle:raw-links')
            ->name($name.'raw.download');

        // Svečio širdelės (D-282; docs/favorites.md): be prisijungimo, tik JSON; svečią atpažįsta sesija, ne adresas.
        Route::middleware('throttle:guest-favorites')->group(function () use ($prefix, $name, $where) {
            Route::get($prefix.'/{gallery}/favorites', [FavoritesController::class, 'favorites'])
                ->where($where)
                ->name($name.'favorites');

            Route::post($prefix.'/{gallery}/favorites/guest', [FavoritesController::class, 'identify'])
                ->where($where)
                ->middleware('throttle:guest-identify')
                ->name($name.'favorites.guest');

            Route::post($prefix.'/{gallery}/favorites/submit', [FavoritesController::class, 'submit'])
                ->where($where)
                ->name($name.'favorites.submit');

            Route::put($prefix.'/{gallery}/favorites/{photo}', [FavoritesController::class, 'mark'])
                ->where($where + ['photo' => '[0-9a-z]{26}'])
                ->name($name.'favorites.mark');

            Route::delete($prefix.'/{gallery}/favorites/{photo}', [FavoritesController::class, 'unmark'])
                ->where($where + ['photo' => '[0-9a-z]{26}'])
                ->name($name.'favorites.unmark');
        });

        // Atrinktų nuotraukų (širdelių ar skyriaus) sąrašas naršyklės atsisiuntimui (D-442, D-361); nuorodų jame nėra.
        Route::get($prefix.'/{gallery}/selection', [GalleryController::class, 'selection'])
            ->where($where)
            ->middleware('throttle:signed-links')
            ->name($name.'selection');

        // Nuotraukos adreso dalis – jos ULID mažosiomis raidėmis (taip jį saugo HasUlids).
        Route::get($prefix.'/{gallery}/{photo}', [GalleryController::class, 'photo'])
            ->where($where + ['photo' => '[0-9a-z]{26}'])
            ->name($name.'photo');

        // Web size atsisiuntimas (D-283): ta pati teisė kaip originalui, nukreipimas į peržiūrų saugyklą (variantas „web“).
        Route::get($prefix.'/{gallery}/{photo}/web', [GalleryController::class, 'webSize'])
            ->where($where + ['photo' => '[0-9a-z]{26}'])
            ->middleware('throttle:signed-links')
            ->name($name.'photo.web');

        // Originalo atsisiuntimas: patikrina prieigą ir nukreipia į pasirašytą saugyklos nuorodą (D-033); baitai programa neina.
        Route::get($prefix.'/{gallery}/{photo}/download', [GalleryController::class, 'download'])
            ->where($where + ['photo' => '[0-9a-z]{26}'])
            ->middleware('throttle:signed-links')
            ->name($name.'photo.download');
    });
};

// Subdomenai – prieš kelių maršrutus: {galerija}/{nuotrauka} subdomene kitaip pakliūtų į /{fotografas}/{galerija}.
// Ką dar galima subdomene, sprendžia Subdomains::guard (RouteMatched): visa kita ten – 404.
if (Subdomains::root() !== '') {
    Route::domain('{photographer}.'.Subdomains::root())->group(fn () => $galleryRoutes('', 'gallery.sub.'));
}

// Rekomendacijos nuoroda: vieša, be „web“ grupės – nei slapukų, nei sesijos. Po subdomeno (ten galerija „r“ lieka galerija)
// ir prieš galerijos kelius.
Route::get('/r/{photographer}', ReferralController::class)->withoutMiddleware('web')->name('referral');

$galleryRoutes('/{photographer}', 'gallery.');

// Fotografo puslapis keliu (vienas domenas ar išjungti subdomenai): paskutinis, nes tinka bet kuriam vienos dalies keliui.
Route::get('/{photographer}', PhotographerController::class)
    ->where('photographer', $slug)
    ->middleware(SetLocale::class)
    ->name('gallery.author');
