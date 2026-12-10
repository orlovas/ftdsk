<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Enums\ZipPartState;
use App\Models\ZipPart;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * C5: ZIP dalių sąrašas administravimui (ADR-B17, D-198). Tik skaito, objekto rakto („key“) ir sudėties
 * maišos nerodo ir nuorodų į saugyklą neduoda. „Building“ dalis, užsibuvusi ilgiau nei LONG_BUILD_MINUTES,
 * pažymima žodžiu „Ilgai“. Bendras sąrašas per visas paskyras: peržiūros į žurnalą nerašo.
 */
final class ZipPartsController
{
    /** Brifo C5 riba: po kiek minučių „building“ dalis laikoma užtrukusia („Ilgai“). Vieša, kad pernaudotų ir E1. */
    public const LONG_BUILD_MINUTES = 60;

    public function __invoke(): View
    {
        $parts = ZipPart::query()
            ->select(['id', 'album_id', 'variant', 'number', 'state', 'bytes', 'files', 'epoch', 'created_at', 'updated_at'])
            ->with(['album' => fn (BelongsTo $album) => $album->select(['id', 'title'])])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(PageSize::ROWS);

        $longBefore = Carbon::now()->subMinutes(self::LONG_BUILD_MINUTES);
        $none = (string) __('admin.table.none');

        $rows = [];
        foreach ($parts->items() as $part) {
            $rows[] = [
                $part->album->title,
                (string) $part->number,
                $part->variant->value,
                $this->stateCell($part, $longBefore),
                (string) $part->bytes,
                (string) $part->files,
                (string) $part->epoch,
                DisplayTime::format($part->created_at) ?? $none,
                DisplayTime::format($part->updated_at) ?? $none,
            ];
        }

        return view('admin.zip-parts', [
            'columns' => [
                __('admin.zip_parts.column.album'),
                __('admin.zip_parts.column.number'),
                __('admin.zip_parts.column.variant'),
                __('admin.zip_parts.column.state'),
                __('admin.zip_parts.column.bytes'),
                __('admin.zip_parts.column.files'),
                __('admin.zip_parts.column.epoch'),
                __('admin.zip_parts.column.created'),
                __('admin.zip_parts.column.updated'),
            ],
            'rows' => $rows,
            'paginator' => $parts,
        ]);
    }

    /**
     * Kiek laiko dalis stovi „building“, skaičiuojama nuo updated_at: ZipPartTransitions::rebuild() grąžina
     * „stale“ eilutę į „building“ nepakeisdama created_at, o kol dalis statoma, eilutė daugiau neatnaujinama.
     */
    private function stateCell(ZipPart $part, Carbon $longBefore): string|HtmlString
    {
        if ($part->state === ZipPartState::Building && $part->updated_at !== null && $part->updated_at->lte($longBefore)) {
            return new HtmlString(e($part->state->value).' <span class="error">'.e((string) __('admin.zip_parts.long')).'</span>');
        }

        return $part->state->value;
    }
}
