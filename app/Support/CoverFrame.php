<?php

namespace App\Support;

use App\Models\Album;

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

    /**
     * Laravel taisyklės neprivalomiems laukams „phone_photo“, „phone_frame“ ir „desktop_frame“; tuščia reikšmė – null.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $share = ['numeric', 'between:0,1'];
        $zoom = ['numeric', 'between:1,'.(float) config('ftdsk.cover.max_zoom')];
        $filled = 'required_if:phone_frame.mode,'.self::PHONE_FILL;

        return [
            'phone_photo' => ['nullable', 'string', 'ulid'],
            'desktop_frame' => ['nullable', 'array:x,y,zoom'],
            'desktop_frame.x' => ['required_with:desktop_frame', ...$share],
            'desktop_frame.y' => ['required_with:desktop_frame', ...$share],
            'desktop_frame.zoom' => ['required_with:desktop_frame', ...$zoom],
            'phone_frame' => ['nullable', 'array:mode,x,y,zoom'],
            'phone_frame.mode' => ['required_with:phone_frame', 'in:'.self::PHONE_WHOLE.','.self::PHONE_FILL],
            'phone_frame.x' => [$filled, ...$share],
            'phone_frame.y' => [$filled, ...$share],
            'phone_frame.zoom' => [$filled, ...$zoom],
        ];
    }

    /**
     * Ką įrašyti į albumą: pasirinkta nuotrauka $photo ir tai, ką forma dar atsiuntė. Neatsiųstas laukas lieka,
     * nebent jo nuotrauka pasikeitė.
     *
     * @param  array<string, mixed>  $input  patikrinta pagal rules()
     * @return array<string, mixed>
     */
    public static function columns(Album $album, ?string $photo, array $input): array
    {
        $phonePhoto = array_key_exists('phone_photo', $input) ? $input['phone_photo'] : $album->cover_phone_photo_id;
        // Ta pati nuotrauka telefonui kaip ir kompiuteriui – ne atskiras pasirinkimas.
        $phonePhoto = $phonePhoto === $photo ? null : $phonePhoto;
        $changed = $photo !== $album->cover_photo_id;

        $desktop = match (true) {
            array_key_exists('desktop_frame', $input) => self::rounded($input['desktop_frame']),
            $changed => null,
            default => $album->cover_desktop_frame,
        };
        $phone = match (true) {
            array_key_exists('phone_frame', $input) => self::phone($input['phone_frame']),
            $phonePhoto !== $album->cover_phone_photo_id, $changed && $phonePhoto === null => null,
            default => $album->cover_phone_frame,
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
