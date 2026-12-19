<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sąskaitų numeracija be spragų ir be pasikartojimų (docs/billing.md, `document_sequences`). Numeris imamas toje pačioje
 * transakcijoje, kurioje įrašomas dokumentas: eilutė užrakinama, todėl du vienalaikiai Stripe įvykiai negauna to paties
 * numerio, o atšaukta transakcija grąžina ir numerį. Iškvietimas už transakcijos ribų nesuteikia spragų apsaugos.
 */
final class DocumentNumbers
{
    /**
     * Kitas laisvas serijos numeris.
     *
     * @throws InvalidArgumentException jei serija nėra viena iš config('ftdsk.billing') serijų
     */
    public function next(string $series): int
    {
        if (! in_array($series, [config('ftdsk.billing.invoice.series'), config('ftdsk.billing.credit_note.series')], true)) {
            throw new InvalidArgumentException('Unknown document series.');
        }

        return DB::transaction(function () use ($series): int {
            DB::table('document_sequences')->insertOrIgnore(['series' => $series, 'next_number' => 1]);

            $current = (int) DB::table('document_sequences')->where('series', $series)->lockForUpdate()->value('next_number');

            DB::table('document_sequences')->where('series', $series)->update(['next_number' => $current + 1]);

            return $current;
        });
    }

    /**
     * Kaip numeris atspausdintas dokumente. Galutinis formatas laukia VMI atsakymo (Q-087): kol kas serija, brūkšnys,
     * numeris su nuliais.
     */
    public function format(string $series, int $number): string
    {
        return $series.'-'.str_pad((string) $number, (int) config('ftdsk.billing.number_digits'), '0', STR_PAD_LEFT);
    }
}
