<?php

namespace App\Support;

use RuntimeException;

/** Vienas pagalbos straipsnis, perskaitytas iš failo. Failo sandara – resources/help/README.md. */
final readonly class HelpArticle
{
    private const REQUIRED = ['key', 'title', 'lead', 'order'];

    public function __construct(
        public string $key,
        public string $slug,
        public string $title,
        public string $lead,
        public int $order,
        public string $body,
    ) {}

    public static function fromFile(string $path): self
    {
        $source = str_replace("\r\n", "\n", (string) file_get_contents($path));

        if (preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $source, $parts) !== 1) {
            throw new RuntimeException('Straipsnyje nėra antraštės tarp „---“: '.$path);
        }

        $meta = [];

        foreach (explode("\n", $parts[1]) as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $meta[trim($name)] = trim($value);
        }

        foreach (self::REQUIRED as $name) {
            if (($meta[$name] ?? '') === '') {
                throw new RuntimeException('Straipsnio antraštėje nėra „'.$name.'“: '.$path);
            }
        }

        return new self($meta['key'], basename($path, '.md'), $meta['title'], $meta['lead'], (int) $meta['order'], trim($parts[2]));
    }
}
