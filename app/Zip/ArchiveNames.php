<?php

namespace App\Zip;

use App\Media\MediaRegistry;
use Normalizer;

/**
 * Vardai archyvo viduje. original_name – kelias nutemptame aplanke („Ceremonija/IMG_1.jpg“), aplankai išsaugomi.
 * Vardai unikalūs visame albume, ne tik dalyje: svečias visas dalis išskleidžia į vieną aplanką. Windows ir macOS
 * didžiųjų raidžių neskiria, todėl „IMG.jpg“ ir „img.jpg“ irgi susiduria.
 */
final class ArchiveNames
{
    /** Vienos kelio dalies riba baitais: failų sistemos leidžia 255, dar turi tilpti priesaga „ (2)“. */
    private const SEGMENT_BYTES = 200;

    /** @var array<string, string> failas (original_name) ir jo kelias => duotas vardas */
    private array $assigned = [];

    /** @var array<string, true> užimti failų keliai mažosiomis raidėmis */
    private array $files = [];

    /** @var array<string, true> užimti aplankų keliai mažosiomis raidėmis */
    private array $folders = [];

    /**
     * Kviesti albumo tvarka: priesagą „ (2)“ gauna vėlesnis. Tas pats original_name gauna tą patį vardą:
     * taip pakeistas failas (D-128) lieka tuo pačiu vardu, o ne „IMG (2).jpg“.
     *
     * @param  string|null  $extension  web dydžio archyvui (WS2): failo plėtinys, kai originalo tipas kitas (HEIC → jpg)
     * @param  string|null  $file  original_name, kai kelias kitas: perkėlus į skyrių du skirtingi failai gali turėti tą patį kelią
     */
    public function nameFor(string $originalName, ?string $extension = null, ?string $file = null): string
    {
        return $this->assigned[($file ?? $originalName)."\0".$originalName] ??= $this->reserve($originalName, $extension);
    }

    private function reserve(string $originalName, ?string $target): string
    {
        $segments = $this->segments($originalName);
        $leaf = (string) array_pop($segments);
        $path = '';

        // Aplankas negali vadintis kaip jau esantis failas: tokio archyvo neišskleistų.
        foreach ($segments as $segment) {
            $folder = $this->free($path.$segment, '', forFile: false);
            $this->folders[mb_strtolower($folder)] = true;
            $path = $folder.'/';
        }

        [$stem, $extension] = self::split($leaf);

        if ($target !== null) {
            $extension = $this->converted($extension, $target);
        }

        $name = $this->free($path.$stem, $extension, forFile: true);
        $this->files[mb_strtolower($name)] = true;

        return $name;
    }

    /**
     * Kelias su priesaga: „A/IMG.jpg“, 2 → „A/IMG (2).jpg“. Taip vardą gauna ir „palikti abi“ (D-357),
     * todėl galerijoje ir archyve jis toks pat.
     */
    public static function numbered(string $name, int $number): string
    {
        $slash = strrpos($name, '/');
        $folder = $slash === false ? '' : substr($name, 0, $slash + 1);
        [$stem, $extension] = self::split(substr($name, strlen($folder)));

        return $folder.$stem.' ('.$number.')'.$extension;
    }

    /**
     * @return non-empty-list<string> kelio dalys, kurias galima sukurti diske
     */
    private function segments(string $originalName): array
    {
        $segments = [];

        foreach (preg_split('#[/\\\\]#', Normalizer::normalize($originalName) ?: $originalName) ?: [] as $segment) {
            // Ženklai, kurių Windows vardas negali turėti (dalį jų keistų ir pats ZipStream), ir valdymo ženklai.
            $segment = (string) preg_replace('/[:*?"<>|\x00-\x1F\x7F]/', '_', $segment);
            // Windows taškų ir tarpų gale nepriima; taip dingsta ir „.“ bei „..“ (kelias neišeina iš aplanko).
            [$stem, $extension] = self::split(rtrim($segment, '. '));
            $segment = rtrim(mb_strcut($stem, 0, self::SEGMENT_BYTES - strlen($extension), 'UTF-8').$extension, '. ');

            if ($segment !== '') {
                // CON, NUL, COM1 …: tokio failo Windows nesukurtų.
                $reserved = preg_match('/^(con|prn|aux|nul|conin\$|conout\$|(com|lpt)[\d¹²³]) *(\.|$)/iu', $segment) === 1;
                $segments[] = $reserved ? '_'.$segment : $segment;
            }
        }

        return $segments === [] ? ['photo'] : $segments;
    }

    /** Jau to paties tipo plėtinys lieka, koks buvo („IMG.JPG“, „IMG.jpeg“), kitas pakeičiamas. */
    private function converted(string $extension, string $target): string
    {
        $media = MediaRegistry::current();

        return $media->contentType(ltrim($extension, '.')) === $media->contentType($target) ? $extension : '.'.$target;
    }

    /**
     * @return array{string, string} vardas ir plėtinys su tašku; ilga „uodega“ po taško plėtiniu nelaikoma
     */
    private static function split(string $segment): array
    {
        $dot = strrpos($segment, '.');

        return $dot === false || strlen($segment) - $dot > 16
            ? [$segment, '']
            : [substr($segment, 0, $dot), substr($segment, $dot)];
    }

    private function free(string $stem, string $extension, bool $forFile): string
    {
        $candidate = $stem.$extension;

        for ($number = 2; $this->isTaken(mb_strtolower($candidate), $forFile); $number++) {
            $candidate = $stem.' ('.$number.')'.$extension;
        }

        return $candidate;
    }

    /** Failui kliūva ir failas, ir aplankas; aplankui – tik failas (tame pačiame aplanke gyvena daug failų). */
    private function isTaken(string $key, bool $forFile): bool
    {
        return isset($this->files[$key]) || ($forFile && isset($this->folders[$key]));
    }
}
