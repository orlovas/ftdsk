<?php

namespace App\Http\Controllers;

use App\Enums\ExportReason;
use App\Enums\PhotoStatus;
use App\Enums\ZipPartState;
use App\Enums\ZipVariant;
use App\Exceptions\ExportRefused;
use App\Http\CurrentDevice;
use App\Models\Account;
use App\Models\AccountExport;
use App\Models\Album;
use App\Models\ZipPart;
use App\Services\AccountExports;
use App\Services\ExportPreparer;
use App\Storage\OriginalStore;
use App\Support\DisplayTime;
use App\Zip\ZipOffer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Kabineto puslapis „Atsisiųsti visus albumus“ (D-450…D-452, ToS 7.4). Baitai per programą neina (4 invariantas): kiekviena
 * nuoroda nukreipia į pasirašytą saugyklos adresą, galiojantį iki eksporto pabaigos.
 */
final class ExportController extends Controller
{
    public function show(Request $request, AccountExports $exports): View
    {
        $account = CurrentDevice::of($request)->account;
        $export = $exports->available($account);
        $kept = Album::query()->where('account_id', $account->id)->whereNull('trashed_at');

        return view('app.export', [
            'canAsk' => $this->canAsk($account),
            'pending' => $exports->pending($account),
            'until' => DisplayTime::format($export?->expires_at),
            'albums' => $export === null ? [] : $this->albums($account),
            'blocked' => (clone $kept)->whereNotNull('blocked_at')->pluck('title')->all(),
            // Šių failų ZIP nėra: fotografas turi žinoti, kad jų archyve neras.
            'failed' => $export === null ? [] : (clone $kept)->whereNull('blocked_at')->withCount(['photos as failed_count' => fn ($photos) => $photos
                ->whereNull('deleted_at')->whereNotNull('uploaded_seq')->where('status', PhotoStatus::Failed)])
                ->get()->where('failed_count', '>', 0)->map(fn (Album $album): array => ['title' => $album->title, 'count' => (int) $album->getAttribute('failed_count')])->all(),
            'nextAt' => DisplayTime::format($exports->nextRegularAt($account)),
        ]);
    }

    public function store(Request $request, AccountExports $exports): RedirectResponse
    {
        $account = CurrentDevice::of($request)->account;
        $back = redirect()->route('app.export');

        if (! $this->canAsk($account)) {
            return $back->withErrors(['export' => (string) __('export.email_required')]);
        }

        try {
            $exports->request($account, ExportReason::Regular);
        } catch (ExportRefused $refused) {
            return $refused->nextAt === null
                ? $back
                : $back->withErrors(['export' => (string) __('export.too_soon', ['date' => DisplayTime::format($refused->nextAt)])]);
        }

        return $back;
    }

    public function data(Request $request, AccountExports $exports, OriginalStore $originals): RedirectResponse
    {
        $export = $this->available($request, $exports);

        return $this->away($originals, (string) $export->manifest_key, 'ftdsk-'.$export->ready_at?->format('Y-m-d').'.json', 'application/json', $export);
    }

    /** Dalis, kurios albume nebėra (jis tuo tarpu pasikeitė), grąžina į sąrašą: seno turinio neduodame (ZipOffer). */
    public function part(Request $request, string $part, AccountExports $exports, ZipOffer $offer, OriginalStore $originals): RedirectResponse
    {
        $export = $this->available($request, $exports);
        $found = ZipPart::query()->where('variant', ZipVariant::Original)->find($part);
        $album = $found === null ? null : ExportPreparer::albums($export->account_id)->find($found->album_id);
        abort_if($found === null || $album === null, 404);

        return in_array($found->id, array_map(fn (array $offered) => $offered['part']?->id, $offer->of($album)), true)
            ? $this->away($originals, $found->key, self::name($album, $found), 'application/zip', $export)
            : redirect()->route('app.export')->withErrors(['export' => (string) __('export.changed')]);
    }

    /** Be el. pašto nėra kur pranešti; be jo ar adreso albumai neskelbiami, todėl jų ZIP dalių nebūtų (AlbumPublisher). */
    private function canAsk(Account $account): bool
    {
        return $account->email !== null && $account->slug !== null;
    }

    private function available(Request $request, AccountExports $exports): AccountExport
    {
        return $exports->available(CurrentDevice::of($request)->account) ?? abort(404);
    }

    private function away(OriginalStore $originals, string $key, string $name, string $type, AccountExport $export): RedirectResponse
    {
        abort_if($export->expires_at === null, 404);
        $response = redirect()->away($originals->downloadUrl($key, $name, $type, $export->expires_at));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Visoms galerijoms – kelios užklausos: ZipOffer planas šimtams albumų užtruktų dešimtis sekundžių. Tikslią sudėtį prieš
     * atiduodama patikrina part(), o čia tik nenutylima, kad albumas dar keičiasi ir dalių gali trūkti.
     *
     * @return list<array{title: string, changing: bool, parts: list<array{name: string, size: string, url: string}>}>
     */
    private function albums(Account $account): array
    {
        $albums = ExportPreparer::albums($account->id)->get();
        // Pasikeitęs albumas naujų dalių laukia, kol nurims ir ateis ftdsk:reconcile-zips: iki tol eilutės dar rodo seną sudėtį.
        // Lyginama su dalių laiku, kad ką tik pastatytos dalys neatrodytų pasenusios.
        $minutes = (int) config('ftdsk.publication.quiet_minutes') + (int) config('ftdsk.zip.check_every_minutes');
        $settled = Album::query()->whereKey($albums->modelKeys())->settled()
            ->whereDoesntHave('photos', fn ($photos) => $photos->where('photos.updated_at', '>', now()->subMinutes($minutes))
                ->where('photos.updated_at', '>=', ZipPart::query()->selectRaw('max(updated_at)')->whereColumn('zip_parts.album_id', 'photos.album_id')
                    ->where('variant', ZipVariant::Original)->where('state', ZipPartState::Ready)))
            ->pluck('id')->flip();
        $parts = ZipPart::query()->whereIn('album_id', $albums->modelKeys())->where('variant', ZipVariant::Original)
            ->whereIn('state', [ZipPartState::Ready, ZipPartState::Building])->orderBy('number')->get()->groupBy('album_id');

        return array_values($albums->map(function (Album $album) use ($settled, $parts): array {
            $current = ($parts->get($album->id) ?? new Collection)->where('epoch', (int) $album->epoch);
            $ready = $current->where('state', ZipPartState::Ready);

            return [
                'title' => $album->title,
                'changing' => ! $settled->has($album->id) || $ready->isEmpty() || $ready->count() !== $current->count(),
                'parts' => array_values($ready->map(fn (ZipPart $part): array => [
                    'name' => self::name($album, $part),
                    'size' => Number::fileSize($part->bytes, precision: 1),
                    'url' => route('app.export.part', ['part' => $part->id]),
                ])->all()),
            ];
        })->all());
    }

    private static function name(Album $album, ZipPart $part): string
    {
        return $album->slug.'-'.$part->number.'.zip';
    }
}
