<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Tekstas iš dompdf PDF: suglaudinti srautai išskleidžiami, o eilutės juose – UTF-16BE. Tik testams ir tik šiam generatoriui.
 */
final class PdfText
{
    public static function of(string $pdf): string
    {
        $lines = [];
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);

        foreach ($streams[1] as $stream) {
            $content = str_starts_with($stream, "\x78") ? gzuncompress($stream) : $stream;

            if ($content === false) {
                throw new RuntimeException('A PDF stream could not be read.');
            }

            preg_match_all('/\[\(((?:[^\\\\()]|\\\\.)*)\)\] TJ/s', $content, $strings);

            foreach ($strings[1] as $string) {
                $bytes = preg_replace_callback('/\\\\(.)/s', fn (array $escaped): string => ['r' => "\r", 'n' => "\n"][$escaped[1]] ?? $escaped[1], $string);
                $lines[] = mb_convert_encoding((string) $bytes, 'UTF-8', 'UTF-16BE');
            }
        }

        return implode("\n", $lines);
    }
}
