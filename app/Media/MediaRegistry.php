<?php

namespace App\Media;

use InvalidArgumentException;

/**
 * Kokius medijos tipus priimame (MED1): viskas, kas priklauso nuo failo tipo, ateina iš čia, o tipai aprašomi
 * config ftdsk.media.types. Naujas tipas – įrašas ten ir klasė, įgyvendinanti MediaHandler; įkėlimo, ZIP ir saugyklos
 * kodas nekeičiamas. Nuotraukos tipas saugomas photos.kind.
 */
final class MediaRegistry
{
    /** @var array<string, MediaType> */
    private array $types = [];

    /**
     * @param  array<string, array{extensions: array<string, string>, handler: string, max_bytes?: int|null}>  $config
     */
    public function __construct(array $config)
    {
        $seen = [];

        foreach ($config as $kind => $type) {
            if ($type['extensions'] === [] || ! is_a($type['handler'], MediaHandler::class, true)) {
                throw new InvalidArgumentException("Media type \"$kind\" needs extensions and a MediaHandler class.");
            }

            foreach (array_keys($type['extensions']) as $extension) {
                // Plėtinys – vienam tipui ir mažosiomis: paieška eina per strtolower, o Content-Type atiduodamas pagal plėtinį.
                if ((string) $extension !== strtolower((string) $extension) || isset($seen[$extension])) {
                    throw new InvalidArgumentException("Extension \"$extension\" of media type \"$kind\" is not lowercase or is already taken.");
                }

                $seen[$extension] = true;
            }

            $this->types[$kind] = new MediaType($kind, $type['extensions'], $type['handler'], $type['max_bytes'] ?? null);
        }
    }

    public static function current(): self
    {
        return app(self::class);
    }

    public function get(string $kind): MediaType
    {
        return $this->types[$kind] ?? throw new InvalidArgumentException("Unknown media type: $kind");
    }

    public function forExtension(string $extension): ?MediaType
    {
        foreach ($this->types as $type) {
            if (isset($type->extensions[strtolower($extension)])) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Visi priimami plėtiniai (naršyklės failų parinkiklis).
     *
     * @return list<string>
     */
    public function extensions(): array
    {
        return array_merge(...array_map(fn (MediaType $type) => array_keys($type->extensions), array_values($this->types)));
    }

    public function contentType(string $extension): ?string
    {
        return $this->forExtension($extension)?->extensions[strtolower($extension)] ?? null;
    }

    public function handlerFor(string $kind): MediaHandler
    {
        $handler = app($this->get($kind)->handler);

        return $handler instanceof MediaHandler ? $handler : throw new InvalidArgumentException("Media type \"$kind\" has no MediaHandler.");
    }
}
