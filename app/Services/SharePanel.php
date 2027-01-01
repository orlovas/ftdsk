<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Album;

/**
 * Ką albumo lange „Bendrinti“ pakeitus prieigą, PIN ar el. pašto klausimą turi pasikeisti ekrane: JSON atsakymas
 * vietoj nukreipimo. Slaptažodžio ir PIN reikšmės čia nėra – nei tiesiogiai, nei tekste klientui (D-139, D-446).
 * Nieko nekeičia.
 */
final class SharePanel
{
    public function __construct(private readonly GalleryShare $shares, private readonly AlbumScreen $screen) {}

    /**
     * @return array{url: string|null, state: string, message: string|null, status: string, mode: string, access: string, pin_on: bool, ask: string, ask_label: string}
     */
    public function of(Album $album): array
    {
        $share = $this->shares->of($album);
        $mode = $album->access_mode ?? AccessMode::Closed;

        return [
            'url' => $share['url'],
            'state' => $share['state'],
            'message' => $share['message'],
            'status' => $this->screen->head($album)['status'],
            'mode' => $mode->value,
            'access' => $mode->label(),
            'pin_on' => $album->download_pin_encrypted !== null,
            'ask' => $album->guest_email_ask->value,
            'ask_label' => (string) __('guests.ask.'.$album->guest_email_ask->value),
        ];
    }
}
