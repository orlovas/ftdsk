<?php

use App\Alerts\Heartbeat;
use App\Console\Commands\ArchiveOriginals;
use App\Console\Commands\CheckSecondCopy;
use App\Console\Commands\CreateInvoicePdfs;
use App\Console\Commands\DumpDatabase;
use App\Console\Commands\ExpirePlans;
use App\Console\Commands\ForgetDeviceBrowsers;
use App\Console\Commands\PrepareExports;
use App\Console\Commands\PrepareShareImages;
use App\Console\Commands\ProcessPending;
use App\Console\Commands\PruneEmailChanges;
use App\Console\Commands\PruneRegistrations;
use App\Console\Commands\PruneReports;
use App\Console\Commands\PublishAlbums;
use App\Console\Commands\PurgeTrash;
use App\Console\Commands\ReconcileZips;
use App\Console\Commands\RegisterAlert;
use App\Console\Commands\ServerStarted;
use App\Console\Commands\SweepUploads;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Šlavėjas (D-027). Vietoje jį kas minutę žadina compose paslauga „scheduler“.
// Mutekso galiojimas 60 min., ne numatytoji para: nutraukus komandą (išleidimas, perkrovimas 04:00) užraktas liktų, o be šlavėjo
// galerija su nutrūkusiu įkėlimu nebūtų paskelbta. Valanda – su atsarga: komanda kiekvienam failui klausia saugyklos.
Schedule::command(SweepUploads::class)
    ->cron('*/'.(int) config('ftdsk.upload.sweep_every_minutes').' * * * *')
    ->withoutOverlapping(60);

// Užstrigusios „processing“ nuotraukos (dingusi užduotis, nepaleisti darbuotojai) pastatomos iš naujo.
// Mutekso galiojimas 10 min.: jei komandą nutrauktų SIGKILL, užraktas nelaikytų jos užblokuotos parą.
Schedule::command(ProcessPending::class)
    ->cron('*/'.(int) config('ftdsk.processing.pending_check_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// Baigti albumai skelbiami patys (D-074); sąlygos – AlbumPublisher.
Schedule::command(PublishAlbums::class)
    ->cron('*/'.(int) config('ftdsk.publication.check_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// Galerijų nuorodos paveikslai, kurių trūksta po viršelio ar kalbos pakeitimo (App\Services\ShareImages).
Schedule::command(PrepareShareImages::class)
    ->cron('*/'.(int) config('ftdsk.share_image.check_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// ZIP dalys sulyginamos su albumų sudėtimi ir pastatomos jų sudarymo užduotys (jungtis „zip“, vienas darbuotojas).
Schedule::command(ReconcileZips::class)
    ->cron('*/'.(int) config('ftdsk.zip.check_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// Visų albumų eksportai laukia, kol paruoštos ZIP dalys (D-450). Fone: didelės paskyros duomenų failas rašomas ilgiau nei minutę.
Schedule::command(PrepareExports::class)
    ->cron('*/'.(int) config('ftdsk.export.check_every_minutes').' * * * *')
    ->withoutOverlapping(60)
    ->runInBackground();

// Originalai kopijuojami į antrą saugyklą (D-110, jungtis „archive“, vienas darbuotojas). Tik su ARCHIVE_COPY_ENABLED=true;
// sąlyga tikrinama kiekvieną kartą, todėl pakanka pakeisti nustatymą ir perkrauti scheduler.
Schedule::command(ArchiveOriginals::class)
    ->cron('*/'.(int) config('ftdsk.archive.copy.check_every_minutes').' * * * *')
    ->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('ftdsk.archive.copy.enabled'));

// Perspėjimai apie antrą kopiją (D-036, D-172): nuotrauka per ilgai be kopijos, sumų neatitikimas. Ta pati sąlyga kaip
// kopijavimo: be ARCHIVE_COPY_ENABLED=true nieko netikrinama. Jei kas nors sustotų visai (scheduler, kopijavimo darbuotojas),
// šita komanda irgi nebūtų paleista: tam skirtas išorinis heartbeat (Q-076, PR 7).
Schedule::command(CheckSecondCopy::class)
    ->cron('*/'.(int) config('ftdsk.alerts.second_copy.check_every_minutes').' * * * *')
    ->withoutOverlapping(10)
    ->when(fn (): bool => (bool) config('ftdsk.archive.copy.enabled'))
    ->onSuccess(fn () => Heartbeat::ping('second_copy_url'));

// Duomenų bazės iškrova į antrą saugyklą (D-147). Fone, kad nelaikytų kitų komandų. Tik su DATABASE_DUMP_ENABLED=true.
Schedule::command(DumpDatabase::class)
    ->dailyAt((string) config('ftdsk.database_dump.daily_at'))
    ->withoutOverlapping(60)
    ->runInBackground()
    ->when(fn (): bool => (bool) config('ftdsk.database_dump.enabled'))
    ->onSuccess(fn () => Heartbeat::ping('database_dump_url'));

// Nepatvirtintos registracijos (D-316, G3): po register.unverified_days dienų ištrinamos, operatoriui – kasdienis skaičių perspėjimas.
Schedule::command(PruneRegistrations::class)
    ->dailyAt((string) config('ftdsk.register.prune_at'))
    ->withoutOverlapping(10);

// Registracijų šuolis (D-347): kas valandą, kad perspėjimas neatsiliktų visa para; pats siunčia ne dažniau kaip kartą per parą.
Schedule::command(RegisterAlert::class)
    ->hourly()
    ->withoutOverlapping(10);

// Išorinis heartbeat (Q-076): kol tvarkaraštis gyvas ir pasiekia duomenų bazę bei talpyklą, healthchecks.io gauna pingą.
// Sustojus tvarkaraščiui, bazei ar visam serveriui pingai nutrūksta, ir perspėja pats healthchecks.io (vidinis perspėjimas
// tada nieko nebesiųstų). Nepavykus užklausai iškvietimas meta klaidą, ir onSuccess nepinginama.
Schedule::call(function (): void {
    DB::select('select 1');
    Cache::put('heartbeat:scheduler', now()->getTimestamp(), 600);
})
    ->name('heartbeat')
    ->cron('*/'.(int) config('ftdsk.heartbeat.every_minutes').' * * * *')
    ->onSuccess(fn () => Heartbeat::ping('scheduler_url'));

// Žinutė, kad serveris buvo perkrautas ir vėl veikia (automatinis atnaujinimas 04:00, gedimas, rankinis perkrovimas).
Schedule::command(ServerStarted::class)
    ->cron('*/'.(int) config('ftdsk.alerts.server_started.check_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// Pranešimai apie turinį ištrinami po reports.keep_years (D-304).
Schedule::command(PruneReports::class)
    ->dailyAt((string) config('ftdsk.reports.prune_at'))
    ->withoutOverlapping(10);

// Išduotų sąskaitų ir kreditinių dokumentų PDF (D-459).
Schedule::command(CreateInvoicePdfs::class)
    ->cron('*/'.(int) config('ftdsk.billing.pdf_every_minutes').' * * * *')
    ->withoutOverlapping(10);

// Pasibaigęs ftdsk+ ir laiškai prieš pabaigą (D-327).
Schedule::command(ExpirePlans::class)
    ->dailyAt((string) config('ftdsk.plan.expire_at'))
    ->withoutOverlapping(10);

// Šiukšlinės turinys, išbuvęs terminą, ištrinamas fiziškai (D-358; tik su FTDSK_TRASH_PURGE=true) ir senėja duomenų
// bazės kopijos bei eksportų duomenų failai (D-365, D-502; visada). Ką trinti, sprendžia komanda.
Schedule::command(PurgeTrash::class)
    ->dailyAt((string) config('ftdsk.trash.purge_at'))
    ->withoutOverlapping(120);

// Seni el. pašto keitimo prašymai (D-306).
Schedule::command(PruneEmailChanges::class)
    ->dailyAt((string) config('ftdsk.email_change.prune_at'))
    ->withoutOverlapping(10);

// Atjungtų įrenginių naršyklės duomenys (/privatumas: „kol įrenginys prijungtas“).
Schedule::command(ForgetDeviceBrowsers::class)
    ->dailyAt((string) config('ftdsk.device.forget_at'))
    ->withoutOverlapping(10);

// Nepavykusios užduotys: dalies jų duomenyse yra el. paštas (SendLoginLink, SendEmailChangeLink, SendEmailChangedNotice).
Schedule::command('queue:prune-failed', ['--hours='.(int) config('ftdsk.failed_jobs.keep_days') * 24])
    ->dailyAt((string) config('ftdsk.failed_jobs.prune_at'))
    ->withoutOverlapping(10);
