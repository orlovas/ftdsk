<?php

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Raudona rizikos zona (D-332, D-368, Q-106) – ne daugiau kaip 21 failas (Q-134, D-487), kad Sergej tikrai juos skaitytų, ir visi egzistuoja.
 * Sąrašas – CLAUDE.md, skyrius „Raudona zona“; failas CLAUDE.md netikrinamas kitaip nei čia (15 taisyklė: šio testo nekeisk, kad praeitų).
 */
class RiskZonesTest extends TestCase
{
    private const MAX_RED_FILES = 21;

    private const MAX_CLAUDE_LINES = 150;

    public function test_the_red_zone_is_short_and_lists_only_existing_files(): void
    {
        $files = $this->redZoneFiles();

        $this->assertNotSame([], $files, 'CLAUDE.md skyriuje „Raudona zona“ nerasta nė vieno failo.');
        $this->assertSame($files, array_values(array_unique($files)), 'Raudonoje zonoje failas nurodytas du kartus.');
        $this->assertLessThanOrEqual(self::MAX_RED_FILES, count($files), 'Raudona zona išsipūtė: sutrumpink arba paklausk Sergej.');

        $missing = array_values(array_filter($files, fn (string $file) => ! is_file($this->repoPath($file))));
        $this->assertSame([], $missing, 'Raudonoje zonoje nurodyti failai neegzistuoja.');
    }

    public function test_claude_md_stays_short_enough_to_be_read(): void
    {
        $lines = count(file($this->repoPath('CLAUDE.md')));

        $this->assertLessThanOrEqual(self::MAX_CLAUDE_LINES, $lines, 'CLAUDE.md per ilgas.');
    }

    /**
     * @return list<string>
     */
    private function redZoneFiles(): array
    {
        $files = [];
        $inside = false;

        foreach (file($this->repoPath('CLAUDE.md'), FILE_IGNORE_NEW_LINES) as $line) {
            // Bet kuri antraštė baigia skyrių; „####“ viduje raudonos zonos nėra, kad sąrašas nenutruktų tyliai.
            if (str_starts_with($line, '#')) {
                $inside = str_starts_with($line, '### Raudona zona');

                continue;
            }

            // Eilutė „- `kelias` – kodėl“: skaitomas tik pirmas kelias, vėlesni paminėjimai paaiškinime – ne failai.
            if ($inside && preg_match('/^- `([^`]+)`/', $line, $found) === 1) {
                $files[] = $found[1];
            }
        }

        return $files;
    }

    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }
}
