<?php

namespace App\Services;

use App\Enums\GuestEmailAsk;
use App\Models\Album;
use Illuminate\Contracts\Session\Session;

/**
 * Ką atsisiuntė prisistatęs svečias (D-282) ir ar prieš atsisiuntimą jo dar reikia paklausti adreso. Teisę atsisiųsti
 * patikrina kviečiantysis; neprisistatęs neįrašomas. Tas pats dalykas įrašomas vieną kartą, todėl kartojimas žurnalo
 * neaugina.
 */
final class GuestDownloads
{
    public function __construct(private readonly GuestSessions $sessions) {}

    /**
     * Ar svečio dar reikia paklausti adreso prieš atsisiuntimą: galerija to prašo (GuestEmailAsk::Download), o sesijoje
     * nėra pasisakiusio svečio (neprisistatė arba fotografas jį ištrynė). Teisę atsisiųsti tikrina kviečiantysis.
     */
    public function needsName(Album $album, Session $session): bool
    {
        return $album->guest_email_ask === GuestEmailAsk::Download && $this->sessions->current($album, $session) === null;
    }

    /**
     * @param  string  $kind  „photo“, „web“, „zip“ arba „raw“
     */
    public function record(Album $album, Session $session, string $kind, ?string $photoId = null, ?string $rawFileId = null): void
    {
        $this->sessions->current($album, $session)
            ?->downloads()->firstOrCreate(['kind' => $kind, 'photo_id' => $photoId, 'raw_file_id' => $rawFileId]);
    }
}
