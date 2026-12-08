<?php

namespace App\Admin;

use App\Models\Album;
use App\Support\DisplayTime;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;

/**
 * Albumų lentelė administravimui (C2): būsenos žodžiai ir nuotraukų skaičiai – tie patys kaip fotografo
 * kabinete (Album::state(), Album::withPhotoCounts()). Naudoja AlbumsController (visi albumai) ir
 * AccountController (vienos paskyros albumai, C1), kad kolonėlės ir skaičiavimas nesidubliuotų.
 */
final class AlbumTable
{
    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            __('admin.albums.column.account'),
            __('admin.albums.column.title'),
            __('admin.albums.column.state'),
            __('admin.albums.column.photos'),
            __('admin.albums.column.published'),
            __('admin.albums.column.trashed'),
            __('admin.albums.column.access'),
            __('admin.albums.column.epoch'),
            __('admin.albums.column.created'),
        ];
    }

    /**
     * @param  iterable<Album>  $albums
     * @return list<list<string|HtmlString>>
     */
    public static function rows(iterable $albums): array
    {
        $none = (string) __('admin.table.none');

        $rows = [];
        foreach ($albums as $album) {
            $rows[] = [
                $album->account->slug ?? $none,
                // Kortelė (R2): blokavimas ir šio albumo pranešimai.
                new HtmlString('<a class="link" href="'.e(route('admin.albums.show', ['id' => $album->id])).'">'.e($album->title).'</a>'),
                $album->state()?->label() ?? $none,
                self::photoCounts($album),
                DisplayTime::format($album->published_at) ?? $none,
                DisplayTime::format($album->trashed_at) ?? $none,
                $album->access_mode?->label() ?? $none,
                (string) $album->epoch,
                DisplayTime::format($album->created_at) ?? $none,
            ];
        }

        return $rows;
    }

    /**
     * Aiškūs stulpeliai (brifo 2 taisyklė, be maišų) plius nuotraukų skaičių išraiškos iš withPhotoCounts().
     * withPhotoCounts() skaičiai – subužklausos su ryšiais; select() po jų ištrintų ir stulpelius, ir ryšius,
     * todėl skaičių išraiškos pridedamos per viešus addSelect() / addBinding().
     *
     * @return Builder<Album>
     */
    public static function query(): Builder
    {
        $counts = Album::withPhotoCounts()->getQuery();

        $query = Album::query()->select([
            'id', 'account_id', 'title', 'published_at', 'trashed_at', 'access_mode', 'epoch', 'created_at',
        ]);

        foreach ($counts->columns ?? [] as $column) {
            if ($column instanceof Expression) {
                $query->addSelect($column);
            }
        }
        $query->addBinding($counts->bindings['select'], 'select');

        return $query->with(['account' => fn (BelongsTo $account) => $account->select(['id', 'slug'])]);
    }

    /**
     * Nuotraukų skaičiai pagal būseną vienoje eilutėje. Žodžiai – tie patys kaip kabinete
     * (lang/lt/ftdsk.php „status“); „Be kopijos“ – paruoštos be archived_at, „Problemos“ – failed ir rejected.
     */
    private static function photoCounts(Album $album): string
    {
        return implode(' · ', [
            __('ftdsk.status.uploading').' '.(int) $album->photos_uploading,
            __('ftdsk.status.processing').' '.(int) $album->photos_processing,
            __('ftdsk.status.ready').' '.(int) $album->photos_ready,
            __('admin.albums.unarchived').' '.(int) $album->photos_unarchived,
            __('admin.albums.problem').' '.(int) $album->photos_problem,
        ]);
    }
}
