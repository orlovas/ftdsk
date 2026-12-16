<?php

namespace App\Services;

use App\Models\Album;
use Illuminate\Contracts\Session\Session;

/**
 * Ką atsisiuntė prisistatęs svečias (D-282). Teisę atsisiųsti patikrina kviečiantysis; neprisistatęs neįrašomas. Tas pats
 * dalykas įrašomas vieną kartą, todėl kartojimas žurnalo neaugina.
 */
final class GuestDownloads
{
    public function __construct(private readonly GuestSessions $sessions) {}

    /**
     * @param  string  $kind  „photo“, „web“, „zip“ arba „raw“
     */
    public function record(Album $album, Session $session, string $kind, ?string $photoId = null, ?string $rawFileId = null): void
    {
        $this->sessions->current($album, $session)
            ?->downloads()->firstOrCreate(['kind' => $kind, 'photo_id' => $photoId, 'raw_file_id' => $rawFileId]);
    }
}
