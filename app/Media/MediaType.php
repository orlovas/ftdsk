<?php

namespace App\Media;

/**
 * Vienas config ftdsk.media.types įrašas.
 */
final readonly class MediaType
{
    /**
     * @param  array<string, string>  $extensions  plėtinys (mažosiomis) → Content-Type atiduodant originalą
     * @param  class-string<MediaHandler>  $handler
     * @param  int|null  $maxBytes  šio tipo vieno failo riba; null – paskyros riba (App\Support\Limits)
     */
    public function __construct(
        public string $kind,
        public array $extensions,
        public string $handler,
        public ?int $maxBytes,
    ) {}
}
