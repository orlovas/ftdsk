<?php

namespace App\Support;

use App\Models\Album;
use Illuminate\Support\Collection;

/**
 * Viršelio kadras: ką priima forma, kaip saugoma ir kada nunyksta. Kadras – taškas nuotraukoje (x, y nuo 0 iki 1)
 * ir mastelis; telefonui dar režimas: visa nuotrauka arba per visą ekraną. Null – rodoma be kadro.
 * Kadras priklauso konkrečiai nuotraukai, todėl ją pakeitus (o ne įkėlus to paties vardo failą) ištrinamas.
 */
final class CoverFrame
{
    public const PHONE_WHOLE = 'whole';

    public const PHONE_FILL = 'fill';

    private const DECIMALS = 4;

    /** Telefono režimas be kadro: aukšta nuotrauka užpildo ekraną, kitos telpa visos. */
    public static function defaultPhoneMode(int $width, int $height): string
    {
        return $height > $width ? self::PHONE_FILL : self::PHONE_WHOLE;
    }

    /**
     * Laravel taisyklės neprivalomiems laukams „phone_photo“, „phone_frame“ ir „desktop_frame“; tuščia reikšmė – null.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $share = ['numeric', 'between:0,1'];
        $zoom = ['numeric', 'between:1,'.(float) config('ftdsk.cover.max_zoom')];
        // „Visa nuotrauka“ skaičių neturi: atsiųsti (ir tušti) neįrašomi; „fill“ jų reikalauja.
        $filled = ['exclude_if:phone_frame.mode,'.self::PHONE_WHOLE, 'required_if:phone_frame.mode,'.self::PHONE_FILL];

        return [
            'phone_photo' => ['nullable', 'string', 'ulid'],
            'desktop_frame' => ['nullable', 'array:x,y,zoom', 'required_array_keys:x,y,zoom'],
            'desktop_frame.x' => $share,
            'desktop_frame.y' => $share,
            'desktop_frame.zoom' => $zoom,
            'phone_frame' => ['nullable', 'array:mode,x,y,zoom', 'required_array_keys:mode'],
            'phone_frame.mode' => ['in:'.self::PHONE_WHOLE.','.self::PHONE_FILL],
            'phone_frame.x' => [...$filled, ...$share],
            'phone_frame.y' => [...$filled, ...$share],
            'phone_frame.zoom' => [...$filled, ...$zoom],
        ];
    }

    /**
     * Ką įrašyti į albumą: pasirinkta nuotrauka $photo ir tai, ką forma dar atsiuntė. Neatsiųstas kadras lieka,
     * kol jo vietoje (kompiuteryje ar telefone) rodoma ta pati nuotrauka.
     *
     * @param  array<string, mixed>  $input  patikrinta pagal rules()
     * @return array<string, mixed>
     */
    public static function columns(Album $album, ?string $photo, array $input): array
    {
        $phonePhoto = array_key_exists('phone_photo', $input) ? $input['phone_photo'] : $album->cover_phone_photo_id;
        // Ta pati nuotrauka telefonui kaip ir kompiuteriui – ne atskiras pasirinkimas.
        $phonePhoto = $phonePhoto === $photo ? null : $phonePhoto;
        $sameOnPhone = ($phonePhoto ?? $photo) === ($album->cover_phone_photo_id ?? $album->cover_photo_id);

        $desktop = match (true) {
            array_key_exists('desktop_frame', $input) => self::rounded($input['desktop_frame']),
            $photo !== $album->cover_photo_id => null,
            default => $album->cover_desktop_frame,
        };
        $phone = match (true) {
            array_key_exists('phone_frame', $input) => self::phone($input['phone_frame']),
            $sameOnPhone => $album->cover_phone_frame,
            default => null,
        };

        return [
            'cover_photo_id' => $photo,
            'cover_phone_photo_id' => $phonePhoto,
            // „Grąžinti pirmąją“ (null): kadras be nuotraukos niekam nepritaikomas.
            'cover_phone_frame' => $photo === null && $phonePhoto === null ? null : $phone,
            'cover_desktop_frame' => $photo === null ? null : $desktop,
        ];
    }

    /**
     * Ką rodyti svečiui. Kadras dedamas tik ant tos nuotraukos, kuriai darytas: pasirinktai dingus rodoma kita, be jo.
     *
     * @param  array<string, mixed>  $cover  rodomo viršelio plytelė
     * @param  Collection<int, covariant array<string, mixed>>  $tiles  visos svečiui matomos
     * @return array{phone: array<string, mixed>, phoneFrame: array<string, mixed>|null, desktopFrame: array<string, mixed>|null}
     */
    public static function shown(Album $album, array $cover, Collection $tiles): array
    {
        $separate = $tiles->firstWhere('id', $album->cover_phone_photo_id);
        $chosen = $cover['id'] === $album->cover_photo_id;

        return [
            'phone' => $separate ?? $cover,
            'phoneFrame' => $separate !== null || ($album->cover_phone_photo_id === null && $chosen) ? $album->cover_phone_frame : null,
            'desktopFrame' => $chosen ? $album->cover_desktop_frame : null,
        ];
    }

    /**
     * CSS kintamieji viršelio antraštei (ftdsk.css, „.cover__image“); be kadro – nieko.
     *
     * @param  array<string, mixed>|null  $frame
     * @param  string  $name  „cover“ arba „cover-phone“
     */
    public static function css(?array $frame, string $name): string
    {
        return isset($frame['x'], $frame['y'], $frame['zoom'])
            ? sprintf('; --%1$s-x: %2$s%%; --%1$s-y: %3$s%%; --%1$s-zoom: %4$s', $name, round($frame['x'] * 100, 2), round($frame['y'] * 100, 2), $frame['zoom'])
            : '';
    }

    /**
     * @param  array<string, mixed>|null  $frame
     * @return array<string, mixed>|null
     */
    private static function phone(?array $frame): ?array
    {
        return match ($frame['mode'] ?? null) {
            null => null,
            self::PHONE_WHOLE => ['mode' => self::PHONE_WHOLE],
            default => ['mode' => self::PHONE_FILL] + self::rounded($frame),
        };
    }

    /**
     * @param  array<string, mixed>|null  $frame
     * @return array{x: float, y: float, zoom: float}|null
     */
    private static function rounded(?array $frame): ?array
    {
        return $frame === null ? null : [
            'x' => round((float) $frame['x'], self::DECIMALS),
            'y' => round((float) $frame['y'], self::DECIMALS),
            'zoom' => round((float) $frame['zoom'], self::DECIMALS),
        ];
    }
}
