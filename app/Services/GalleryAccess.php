<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Enums\GuestAccess;
use App\Models\Album;
use App\Support\Limits;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use LogicException;

/**
 * Viena vieta, kuri sprendžia, ką svečias gali su paskelbta galerija (D-131, D-132, D-139). Įvestas teisingas
 * slaptažodis įsimenamas sesijoje kaip slaptažodžio maišos atspaudas: fotografui pakeitus slaptažodį ar režimą,
 * atspaudas nebesutampa ir svečias vėl turi įvesti naują slaptažodį.
 *
 * Atsisiuntimo PIN (D-446…D-449) – papildoma sąlyga virš of(): ji tik atima, niekada neprideda. Todėl needsPin() klausiama
 * tik svečio, kuriam of() jau leido atsisiųsti, o laikinas slaptažodis (D-139) lieka „tik peržiūra“ ir žinant PIN.
 */
class GalleryAccess
{
    public function of(Album $album, Session $session): GuestAccess
    {
        return match ($album->access_mode) {
            AccessMode::Open => GuestAccess::Download,
            AccessMode::Password => $this->guarded($album, $session, $album->password_hash, GuestAccess::Download),
            AccessMode::Temporary => $this->temporaryExpired($album)
                ? GuestAccess::Closed
                : $this->guarded($album, $session, $album->temp_password_hash, GuestAccess::View),
            AccessMode::Closed, null => GuestAccess::Closed,
        };
    }

    /**
     * RAW svečiui (D-374, Q-104): tik kai fotografas įjungė šiai galerijai, ji su nuolatiniu slaptažodžiu, o
     * fotografas dar turi ftdsk+. Atvira galerija RAW neduoda: kitaip bet kas su nuoroda parsisiųstų šimtus GB.
     * Ar svečias slaptažodį įvedė, sako of().
     */
    public function offersRaw(Album $album): bool
    {
        return $album->raw_for_guests && $album->access_mode === AccessMode::Password
            && Limits::for($album->account)->rawQuotaBytes() > 0;
    }

    /**
     * Ar svečias gali žymėti širdelėmis (D-282): kas galeriją mato. Laikinas slaptažodis irgi tinka: žymos failų
     * neatveria, o D-139 „tik peržiūra“ riboja atsisiuntimą, ne žymėjimą (patikslinimas, ADR PROPOSED). Pasibaigus
     * laikinam slaptažodžiui galerija uždaryta, todėl žymų nepriima. Atsisiuntimo teisės nereikia: PIN
     * širdelių nestabdo (P1). $album lieka parašyje: taisyklė gali vėl priklausyti nuo galerijos nustatymų.
     */
    public function acceptsMarks(Album $album, GuestAccess $access): bool
    {
        return $access->canView();
    }

    /**
     * Tikrina svečio įvestą slaptažodį ir, jei jis teisingas, įsimena jį sesijoje. Bandymų ribą laiko kviečiantysis.
     */
    public function unlock(Album $album, Session $session, string $password): bool
    {
        $hash = $this->currentHash($album);

        if ($hash === null || ! Hash::check($password, $hash)) {
            return false;
        }

        $session->put($this->sessionKey($album), $this->fingerprint($hash));

        return true;
    }

    /**
     * Ar šiam atsisiuntimui svečias dar turi įvesti PIN. Numatyta – uždaryta viskas (P1); du fotografo jungikliai (P2)
     * atleidžia tik savo dalį: $single – viena nuotrauka (bet kurio dydžio), $web – web dydis (vienos nuotraukos ar ZIP).
     * RAW nėra nei viena, nei kita, todėl jam PIN reikia visada.
     */
    public function needsPin(Album $album, Session $session, bool $single, bool $web): bool
    {
        $cipher = $this->pinCipher($album);

        if ($cipher === null || ($single && $album->pin_singles_free) || ($web && $album->pin_web_free)) {
            return false;
        }

        $remembered = $session->get($this->pinSessionKey($album));

        return ! is_string($remembered) || ! hash_equals($this->fingerprint($cipher), $remembered);
    }

    /**
     * Tikrina svečio įvestą PIN ir, jei jis teisingas, įsimena sesijoje. Įsimenamas šifro atspaudas, ne PIN: keturis
     * skaitmenis iš paprastos maišos atspėtų bet kas, o šifras pasikeičia kiekvieną kartą, kai fotografas nustato kitą PIN,
     * todėl senas leidimas baigiasi savaime. Bandymų ribą ir teisę atsisiųsti tikrina kviečiantysis.
     */
    public function unlockDownloads(Album $album, Session $session, string $pin): bool
    {
        $cipher = $this->pinCipher($album);

        if ($cipher === null || $pin === '' || ! hash_equals((string) $album->download_pin_encrypted, $pin)) {
            return false;
        }

        $session->put($this->pinSessionKey($album), $this->fingerprint($cipher));

        return true;
    }

    /**
     * Ar dabar yra slaptažodis, kuris atidaro galeriją. Ne – režimas be slaptažodžio arba su slaptažodžiu, bet maišos
     * nėra ar laikinas baigė galioti (tada svečiui galerija uždaryta). Tai rodo fotografo ekranas.
     */
    public function acceptsPassword(Album $album): bool
    {
        $hash = $this->currentHash($album);

        return $hash !== null && $hash !== '';
    }

    /**
     * Kieno vardu skaičiuojami slaptažodžio bandymai. IPv4 – adresas (ir tada, kai jis ateina kaip ::ffff:a.b.c.d).
     * IPv6 – /64 tinklas: vienas ryšys gauna visą tinklą ir galėtų keisti adresą kiekvienam bandymui. Kitas prefiksas
     * (kartotinis 8) – kai kainuoja ir tinklų keitimas: namų ryšys dažnai gauna /56, tunelis – /48.
     */
    public function network(string $ip, int $ipv6Prefix = 64): string
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);

        if ($packed === false || strlen($packed) === 4) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return bin2hex(substr($packed, 0, intdiv($ipv6Prefix, 8))).'::/'.$ipv6Prefix;
    }

    /**
     * Užklausos tinklas prisijungimo ribotuvams (LoginController, AdminLoginController): IPv6 pagal ftdsk.login.ipv6_prefix.
     */
    public function loginNetwork(Request $request): string
    {
        return $this->network((string) $request->ip(), (int) config('ftdsk.login.ipv6_prefix'));
    }

    /**
     * Svečio tinklas pasirašytų nuorodų ribotuvams (AppServiceProvider): IPv6 pagal ftdsk.rate_limits.guest_ipv6_prefix,
     * ne pagal prisijungimo prefiksą.
     */
    public function guestNetwork(Request $request): string
    {
        return $this->network((string) $request->ip(), (int) config('ftdsk.rate_limits.guest_ipv6_prefix'));
    }

    /**
     * Kurią maišą dabar priima galerija: nuolatinio slaptažodžio, laikino (kol galioja) arba jokios.
     */
    private function currentHash(Album $album): ?string
    {
        return match ($album->access_mode) {
            AccessMode::Password => $album->password_hash,
            AccessMode::Temporary => $this->temporaryExpired($album) ? null : $album->temp_password_hash,
            default => null,
        };
    }

    /**
     * Be nustatytos maišos (fotografas režimą pasirinko, slaptažodžio ne) galerija laikoma uždaryta, ne atvira.
     */
    private function guarded(Album $album, Session $session, ?string $hash, GuestAccess $granted): GuestAccess
    {
        if ($hash === null || $hash === '') {
            return GuestAccess::Closed;
        }

        $remembered = $session->get($this->sessionKey($album));

        return is_string($remembered) && hash_equals($this->fingerprint($hash), $remembered)
            ? $granted
            : GuestAccess::Locked;
    }

    private function temporaryExpired(Album $album): bool
    {
        return $album->temp_password_expires_at === null || $album->temp_password_expires_at->isPast();
    }

    private function sessionKey(Album $album): string
    {
        return 'gallery_access.'.$album->id;
    }

    private function pinSessionKey(Album $album): string
    {
        return 'gallery_pin.'.$album->id;
    }

    /**
     * PIN šifras, kaip jis guli bazėje (neiššifruotas); null – PIN išjungtas. Albumas, užkrautas be šio stulpelio, – klaida, o
     * ne „be PIN“: kitaip susiaurinta užklausa tyliai atidarytų atsisiuntimus.
     */
    private function pinCipher(Album $album): ?string
    {
        $attributes = $album->getAttributes();

        if (! array_key_exists('download_pin_encrypted', $attributes)) {
            throw new LogicException('The album was loaded without its download PIN.');
        }

        $cipher = $attributes['download_pin_encrypted'];

        return is_string($cipher) ? $cipher : null;
    }

    private function fingerprint(string $hash): string
    {
        return hash('sha256', $hash);
    }
}
