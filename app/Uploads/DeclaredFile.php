<?php

namespace App\Uploads;

use Illuminate\Validation\ValidationException;

/**
 * Failas, kurį naršyklė ketina įkelti: vardas (kelias nutemptame aplanke) ir dydis baitais.
 */
final class DeclaredFile
{
    private const NAME_LENGTH = 512;

    public function __construct(
        public readonly string $name,
        public readonly int $size,
    ) {}

    /**
     * Tikrinama ranka, o ne validatoriaus taisyklėmis: sąraše būna tūkstančiai eilučių,
     * o taisyklės „files.*“ tokiam kiekiui per lėtos.
     *
     * @return list<self>
     *
     * @throws ValidationException
     */
    public static function listFrom(mixed $input, int $max): array
    {
        if (! is_array($input) || $input === [] || count($input) > $max) {
            throw ValidationException::withMessages(['files' => __('ftdsk.upload.error')]);
        }

        $files = [];

        foreach ($input as $row) {
            $name = is_array($row) ? ($row['name'] ?? null) : null;
            $size = is_array($row) ? ($row['size'] ?? null) : null;

            if (
                ! is_string($name) || $name === '' || mb_strlen($name) > self::NAME_LENGTH
                || preg_match('/[\x00-\x1F\x7F]/', $name) === 1
                || ! is_int($size) || $size < 0
                || isset($files[$name])
            ) {
                throw ValidationException::withMessages(['files' => __('ftdsk.upload.error')]);
            }

            $files[$name] = new self($name, $size);
        }

        return array_values($files);
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->name, PATHINFO_EXTENSION));
    }
}
