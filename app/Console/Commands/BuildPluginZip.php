<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * Lightroom įskiepio ZIP į public/ (D-501, L11): `make plugin-zip`, rezultatas įtraukiamas į git. Tie patys šaltiniai duoda tą patį
 * failą: tvarka, laikas ir teisės pastovūs, o failai nesuglaudinti, nes suglaudinti baitai priklausytų nuo zlib versijos.
 */
class BuildPluginZip extends Command
{
    public const string SOURCE = 'integrations/lightroom/ftdsk.lrplugin';

    protected $signature = 'ftdsk:plugin-zip {--to= : kitas failas nei public/ (testams)}';

    protected $description = 'Supakuoja Lightroom įskiepį į public/';

    public function handle(): int
    {
        $version = $this->sourceVersion();
        $expected = (string) config('ftdsk.plugin.latest_version');

        if ($version !== $expected) {
            $this->error('Info.lua says '.$version.', ftdsk.plugin.latest_version says '.$expected.'. Change both first.');

            return self::FAILURE;
        }

        // Vieta – iš nuorodos, kurią gauna fotografas ir įskiepis: kitaip failas ir nuoroda galėtų išsiskirti.
        $target = (string) ($this->option('to') ?? public_path((string) parse_url((string) config('ftdsk.plugin.download_url'), PHP_URL_PATH)));
        File::ensureDirectoryExists(dirname($target));
        $this->build($target);
        $this->line($target);

        return self::SUCCESS;
    }

    private function sourceVersion(): string
    {
        $info = File::get(base_path(self::SOURCE.'/Info.lua'));

        if (preg_match('/VERSION\s*=\s*\{\s*major\s*=\s*(\d+),\s*minor\s*=\s*(\d+),\s*revision\s*=\s*(\d+)/', $info, $match) !== 1) {
            throw new RuntimeException('No VERSION in Info.lua.');
        }

        return $match[1].'.'.$match[2].'.'.$match[3];
    }

    private function build(string $target): void
    {
        // ZIP laikas rašomas sistemos juostoje: be šito dviejuose kompiuteriuose failas skirtųsi.
        putenv('TZ=UTC');
        $zip = new ZipArchive;

        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write '.$target);
        }

        // Be paslėptų (.DS_Store); allFiles() rikiuoja pagal vardą.
        foreach (File::allFiles(base_path(self::SOURCE)) as $file) {
            $name = basename(self::SOURCE).'/'.str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());

            $ok = $zip->addFromString($name, $file->getContents())
                && $zip->setCompressionName($name, ZipArchive::CM_STORE)
                && $zip->setMtimeName($name, (int) gmmktime(0, 0, 0, 1, 1, 2026))
                && $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);

            if (! $ok) {
                throw new RuntimeException('Cannot add '.$name);
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('Cannot write '.$target);
        }
    }
}
