<?php

namespace App\Admin\Http\Controllers;

use App\Admin\QueueDepths;
use App\Admin\StuckPhotos;
use App\Enums\PhotoStatus;
use App\Enums\ReportStatus;
use App\Enums\ZipPartState;
use App\Models\ContentReport;
use App\Models\Invite;
use App\Models\Photo;
use App\Models\ZipPart;
use App\Services\RegistrationStats;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * E1: pradinis administravimo ekranas – suvestinė „Reikia dėmesio“ (ADR-B17, D-198).
 * Tik skaito: rodo nuorodas su skaičiais į esamus ekranus ir eilių gylį; skaičius laiko talpykloje 60 s.
 * Bendras ekranas per visas paskyras: peržiūros į žurnalą nerašo. Antros kopijos bloko čia nėra (D1).
 */
final class HomeController
{
    /** Raktas keičiasi, kai suvestinė gauna naujų laukų: po diegimo senas talpyklos įrašas nebesuskaitomas (v2: registracijos, G3). */
    public const CACHE_KEY = 'admin.home.summary.v2';

    /** Suvestinės talpyklos trukmė sekundėmis (brifo E1): skaičiai perskaičiuojami ne dažniau kaip kas minutę. */
    public const CACHE_SECONDS = 60;

    /** Brifo E1 riba dienomis: kvietimai, kurių expires_at patenka į artimiausias 7 dienas (be Invite::status() eilutėms). */
    public const INVITE_EXPIRING_DAYS = 7;

    public function __invoke(): View
    {
        /**
         * @var array{
         *     failed_jobs: int,
         *     photos_failed: int,
         *     photos_rejected: int,
         *     photos_stuck: int,
         *     zip_building_long: int,
         *     zip_stale: int,
         *     invites_expiring: int,
         *     reports_new: int,
         *     registrations_day: int,
         *     registrations_waiting: int,
         *     queues: array<string, int>,
         * } $summary
         */
        $summary = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->counts());

        $items = [
            [
                'label' => (string) __('admin.home.failed_jobs'),
                'url' => route('admin.jobs'),
                'count' => $summary['failed_jobs'],
            ],
            [
                'label' => (string) __('admin.home.photos_failed'),
                'url' => route('admin.photos', ['status' => PhotoStatus::Failed->value]),
                'count' => $summary['photos_failed'],
            ],
            [
                'label' => (string) __('admin.home.photos_rejected'),
                'url' => route('admin.photos', ['status' => PhotoStatus::Rejected->value]),
                'count' => $summary['photos_rejected'],
            ],
            [
                'label' => (string) __('admin.home.photos_stuck'),
                'url' => route('admin.photos', ['stuck' => '1']),
                'count' => $summary['photos_stuck'],
            ],
            [
                'label' => (string) __('admin.home.zip_building_long'),
                'url' => route('admin.zip-parts'),
                'count' => $summary['zip_building_long'],
            ],
            [
                'label' => (string) __('admin.home.zip_stale'),
                'url' => route('admin.zip-parts'),
                'count' => $summary['zip_stale'],
            ],
            [
                'label' => (string) __('admin.home.reports_new'),
                'url' => route('admin.reports', ['status' => ReportStatus::New->value]),
                'count' => $summary['reports_new'],
            ],
            [
                'label' => (string) __('register.admin.registrations_day'),
                'url' => route('admin.accounts'),
                'count' => $summary['registrations_day'],
            ],
            [
                'label' => (string) __('register.admin.registrations_waiting'),
                'url' => route('admin.accounts'),
                'count' => $summary['registrations_waiting'],
            ],
            [
                'label' => (string) __('admin.home.invites_expiring'),
                'url' => route('admin.invites'),
                'count' => $summary['invites_expiring'],
            ],
        ];

        return view('admin.home', [
            'items' => $items,
            'queues' => $summary['queues'],
        ]);
    }

    /**
     * Talpykloje laikomi tik skaičiai (config/cache.php serializable_classes=false).
     * Kvietimai skaičiuojami tik pagal expires_at, neatkartojant eilutės lygio Invite::status() SQL užklausoje.
     *
     * @return array{
     *     failed_jobs: int,
     *     photos_failed: int,
     *     photos_rejected: int,
     *     photos_stuck: int,
     *     zip_building_long: int,
     *     zip_stale: int,
     *     invites_expiring: int,
     *     reports_new: int,
     *     registrations_day: int,
     *     registrations_waiting: int,
     *     queues: array<string, int>,
     * }
     */
    private function counts(): array
    {
        $registrations = new RegistrationStats;
        $now = Carbon::now();
        $longBuildBefore = $now->copy()->subMinutes(ZipPartsController::LONG_BUILD_MINUTES);

        return [
            'failed_jobs' => DB::table('failed_jobs')->count(),
            'photos_failed' => Photo::query()->where('status', PhotoStatus::Failed)->count(),
            'photos_rejected' => Photo::query()->where('status', PhotoStatus::Rejected)->count(),
            'photos_stuck' => StuckPhotos::apply(Photo::query())->count(),
            'zip_building_long' => ZipPart::query()
                ->where('state', ZipPartState::Building)
                ->where('updated_at', '<=', $longBuildBefore)
                ->count(),
            'zip_stale' => ZipPart::query()
                ->where('state', ZipPartState::Stale)
                ->count(),
            'invites_expiring' => Invite::query()
                ->where('expires_at', '>', $now)
                ->where('expires_at', '<=', $now->copy()->addDays(self::INVITE_EXPIRING_DAYS))
                ->count(),
            'reports_new' => ContentReport::query()->where('status', ReportStatus::New)->count(),
            'registrations_day' => $registrations->lastDay(),
            'registrations_waiting' => $registrations->waiting(),
            'queues' => QueueDepths::counts(),
        ];
    }
}
