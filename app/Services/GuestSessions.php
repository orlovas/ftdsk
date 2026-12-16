<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Guest;
use Illuminate\Contracts\Session\Session;

/**
 * Kas yra šis svečias šioje galerijoje (D-282). Vienintelė vieta, kuri tai įrašo ir skaito: svečio identifikatorius
 * gyvena tik sesijoje, iš naršyklės užklausos jis nepriimamas (F4).
 */
final class GuestSessions
{
    /**
     * @param  string  $email  sutvarkytas ir patikrintas adresas; jis nepatvirtintas
     * @return Guest|null null – galerijoje nebėra vietos naujam svečiui
     */
    public function identify(Album $album, Session $session, string $email): ?Guest
    {
        $guest = $album->guests()->where('email', $email)->first();

        if ($guest === null) {
            if ($album->guests()->count() >= (int) config('ftdsk.favorites.max_guests_per_album')) {
                return null;
            }

            // Du tuo pačiu metu atėję prašymai su tuo pačiu adresu gauna tą pačią eilutę.
            $guest = Guest::query()->createOrFirst(['album_id' => $album->id, 'email' => $email]);
        }

        $session->put($this->key($album), $guest->id);

        return $guest;
    }

    /** Null – dar neprisistatęs arba fotografas jį ištrynė. */
    public function current(Album $album, Session $session): ?Guest
    {
        $id = $session->get($this->key($album));

        return is_string($id) ? $album->guests()->whereKey($id)->first() : null;
    }

    private function key(Album $album): string
    {
        return 'gallery_guest.'.$album->id;
    }
}
