<?php

namespace App\Services;

use App\Enums\PhotoStatus;
use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Support\PhotoOrder;
use App\Support\Sections;
use App\Uploads\DeclaredFile;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Albumo skyriai. Atskiros lentelės nėra: skyrius – pirmas original_name aplankas arba tas, į kurį nuotrauka perkelta
 * (Photo::sectionName), o tuščias skyrius gyvena tik albums.section_order. Pervadinimas keičia nuotraukų vardus; ZIP dalys pasistato iš naujo pačios,
 * nes vardai įeina į jų sudėties maišą.
 */
final class AlbumSections
{
    public const NAME_LENGTH = 100;

    /** Skyriumi gali būti bet koks įkeltas aplankas: ilgis – kaip photos.section. */
    public const FOLDER_LENGTH = 512;

    public const RENAMED = 'renamed';

    public const NOT_FOUND = 'not_found';

    public const EXISTS = 'section_exists';

    public const TOO_LONG = 'invalid_request';

    /**
     * @return list<string> galerijos tvarka
     */
    public function names(Album $album): array
    {
        $order = $album->section_order ?? [];
        $items = $album->photos()->whereNull('deleted_at')->whereNotIn('status', [PhotoStatus::Failed, PhotoStatus::Rejected])
            ->get(['id', 'original_name', 'section'])
            ->toBase()
            ->map(fn (Photo $photo) => $photo->sectionName())
            ->concat($order)
            ->reject(fn (string $name) => $name === '')
            ->uniqueStrict()
            ->map(fn (string $name) => ['section' => $name])
            ->values();

        return array_values(Sections::sort($items, $order)->map(fn (array $item) => $item['section'])->all());
    }

    /**
     * @return bool false – toks skyrius (nepaisant raidžių dydžio) jau yra
     */
    public function add(Album $album, string $name): bool
    {
        return $this->locked($album, function () use ($album, $name): bool {
            $names = $this->names($album);

            if ($this->match($names, $name) !== null) {
                return false;
            }

            $this->write($album, [...$names, $name]);

            return true;
        });
    }

    /**
     * Nuotraukos perkeliamos į skyrių; naujas skyrius atsiranda paskutinis. Rankinėje tvarkoje jos stoja skyriaus gale ta
     * pačia tarpusavio tvarka. Jau esančių tame skyriuje neperkelia.
     *
     * @param  list<string>  $ids
     * @param  string  $to  tuščias – be skyriaus
     * @return array<string, mixed>|null ką reikia žinoti moveBack(), „sections“ – perkeltos; null – kurios nors nuotraukos
     *                                   albume nėra, nieko nepakeista
     */
    public function move(Album $album, array $ids, string $to): ?array
    {
        return $this->locked($album, function () use ($album, $ids, $to): ?array {
            $live = $album->photos()->whereNull('deleted_at')->get();
            $photos = $live->only($ids);

            if ($photos->count() !== count(array_unique($ids))) {
                return null;
            }

            $names = $this->names($album);
            // Aplanko varde tarpai gale galimi, o užklausoje jie apkarpyti.
            $known = in_array($to, ['', ...$names], true) ? $to
                : Arr::first($names, fn (string $name) => mb_strtolower(trim($name)) === mb_strtolower(trim($to)));
            $to = $known ?? $to;
            $photos = $photos->filter(fn (Photo $photo) => $photo->sectionName() !== $to);
            $before = ['to' => $to, 'sections' => $photos->pluck('section', 'id')->all(), 'places' => [], 'order' => null];

            if ($known === null) {
                $before['order'] = ['was' => $album->section_order];
                $this->write($album, [...$names, $to]);
                $before['order']['now'] = $album->section_order;
            }

            if ($album->sort_mode === PhotoOrder::MANUAL && $photos->isNotEmpty()) {
                $before['places'] = $this->toTheEnd($live, $photos, $to);
            }

            foreach ($photos as $photo) {
                $photo->moveToSection($to);
                $photo->save();
            }

            return $before;
        });
    }

    /**
     * Vietos skyriaus gale: pirma tos, kurios jame dar be vietos (įkeltos vėliau, D-370), po jų – perkeliamos.
     *
     * @param  Collection<int, Photo>  $live
     * @param  Collection<int, Photo>  $moved
     * @return array<string, array{int|null, int}> nuotrauka => vieta prieš ir po
     */
    private function toTheEnd(Collection $live, Collection $moved, string $to): array
    {
        $next = (int) $live->max('position');
        $places = [];
        $late = $live->filter(fn (Photo $photo) => $photo->position === null && $photo->sectionName() === $to);

        foreach (PhotoOrder::sort($late->toBase(), PhotoOrder::MANUAL)->concat(PhotoOrder::sort($moved->toBase(), PhotoOrder::MANUAL)) as $photo) {
            $places[$photo->id] = [$photo->position, ++$next];
            // Neliečiant updated_at – kaip ManualOrder.
            Photo::query()->whereKey($photo->id)->toBase()->update(['position' => $next]);
        }

        return $places;
    }

    /**
     * „Atkurti“ po perkėlimo. Kas nuo tada pakeista (perkelta toliau, ištrinta, perrikiuota), lieka kaip yra.
     *
     * @param  array<string, mixed>  $before  move() atsakymas
     */
    public function moveBack(Album $album, array $before): void
    {
        $this->locked($album, function () use ($album, $before): void {
            foreach ($album->photos()->whereNull('deleted_at')->whereKey(array_keys($before['sections']))->get() as $photo) {
                if ($photo->sectionName() === $before['to']) {
                    $photo->section = $before['sections'][$photo->id];
                    $photo->save();
                }
            }

            foreach ($before['places'] as $id => [$was, $now]) {
                $album->photos()->whereKey($id)->where('position', $now)->toBase()->update(['position' => $was]);
            }

            $created = $before['order'] !== null && $album->section_order === $before['order']['now'];

            if ($created && $album->photos()->whereNull('deleted_at')->get()->doesntContain(fn (Photo $photo) => $photo->sectionName() === $before['to'])) {
                $album->section_order = $before['order']['was'];
                $album->save();
            }
        });
    }

    /**
     * Skyrius – aplankas vardo pradžioje, todėl be skyriklių, valdymo ženklų ir „.“ / „..“.
     *
     * @return list<string>
     */
    public static function nameRules(): array
    {
        return ['string', 'max:'.self::NAME_LENGTH, 'not_regex:#[/\\\\\x00-\x1F\x7F]|^\.\.?$#'];
    }

    /**
     * Nurodyti skyriai eina pradžioje šia tvarka, kiti – po jų, kaip buvo.
     *
     * @param  list<string>  $first
     */
    public function reorder(Album $album, array $first): void
    {
        $this->locked($album, fn () => $this->write($album, $first));
    }

    /**
     * @return self::RENAMED|self::NOT_FOUND|self::EXISTS|self::TOO_LONG
     */
    public function rename(Album $album, string $from, string $to): string
    {
        return $this->locked($album, function () use ($album, $from, $to): string {
            $names = $this->names($album);

            if (! in_array($from, $names, true)) {
                return self::NOT_FOUND;
            }

            if ($this->match(array_values(array_diff($names, [$from])), $to) !== null) {
                return self::EXISTS;
            }

            // Ir šiukšlinėje esančios: atkurtos grįžta į pervadintą skyrių.
            $photos = $album->photos()->whereNull('purged_at')->get()
                ->filter(fn (Photo $photo) => $photo->sectionName() === $from);
            // Perkeltos į šį skyrių savo aplanko vardo nekeičia, joms perrašomas tik skyrius.
            [$own, $moved] = $photos->partition(fn (Photo $photo) => $photo->section === null);
            $renamed = $own->map(fn (Photo $photo) => $to.substr($photo->original_name, strlen($from)));

            if ($renamed->contains(fn (string $name) => mb_strlen($name) > DeclaredFile::NAME_LENGTH)) {
                return self::TOO_LONG;
            }

            // Aplankas nauju vardu gali būti užimtas nuotraukos, perkeltos į kitą skyrių. Dvi gyvos tuo pačiu vardu ZIP
            // faile perrašytų viena kitą, o įkėlus dar kartą būtų pakeistos abi: tokiai keičiamas tik skyrius.
            $taken = $album->photos()->whereNull('deleted_at')->whereKeyNot($own->modelKeys())->pluck('original_name')->flip();

            foreach ($own as $key => $photo) {
                if ($taken->has((string) $renamed->get($key))) {
                    $photo->moveToSection($to);
                } else {
                    $photo->original_name = (string) $renamed->get($key);
                }

                $photo->save();
            }

            foreach ($moved as $photo) {
                $photo->moveToSection($to);
                $photo->save();
            }

            $album->section_order = array_map(fn (string $name) => $name === $from ? $to : $name, $names);
            $album->save();

            return self::RENAMED;
        });
    }

    /**
     * @param  list<string>  $first
     */
    private function write(Album $album, array $first): void
    {
        $album->section_order = array_values(array_unique([...$first, ...$this->names($album)]));
        $album->save();
    }

    /**
     * Ta pati paskyros eilutė, kurią rakina įkėlimas ir trynimas: vardai nesikeičia po kojomis, o albumas perskaitomas
     * jau po užrakto, todėl vienalaikė užklausa neperrašo svetimo pakeitimo.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    private function locked(Album $album, Closure $change): mixed
    {
        return DB::transaction(function () use ($album, $change) {
            Account::query()->lockForUpdate()->findOrFail($album->account_id);
            $album->refresh();

            return $change();
        });
    }

    /**
     * @param  list<string>  $names
     */
    private function match(array $names, string $name): ?string
    {
        foreach ($names as $existing) {
            if (mb_strtolower($existing) === mb_strtolower($name)) {
                return $existing;
            }
        }

        return null;
    }
}
