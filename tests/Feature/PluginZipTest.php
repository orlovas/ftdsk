<?php

namespace Tests\Feature;

use App\Console\Commands\BuildPluginZip;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

/**
 * Lightroom įskiepio ZIP, įtrauktas į git (D-501, L11). Pakeitus įskiepį ir nepaleidus `make plugin-zip`, testas krenta.
 */
class PluginZipTest extends TestCase
{
    public function test_the_committed_zip_holds_exactly_the_plugin_sources(): void
    {
        $sources = [];
        foreach (File::allFiles(base_path(BuildPluginZip::SOURCE), true) as $file) {
            $sources['ftdsk.lrplugin/'.$file->getRelativePathname()] = $file->getContents();
        }

        $this->assertNotSame([], $sources);
        $this->assertSame($sources, $this->contents($this->committed()), 'Paleisk: make plugin-zip');
    }

    public function test_one_version_everywhere(): void
    {
        $version = (string) config('ftdsk.plugin.latest_version');
        $zipped = $this->contents($this->committed());

        [$major, $minor, $revision] = explode('.', $version);
        $this->assertStringContainsString("VERSION = { major = $major, minor = $minor, revision = $revision,", $zipped['ftdsk.lrplugin/Info.lua']);
        $this->assertStringContainsString("PLUGIN_VERSION = '$version'", $zipped['ftdsk.lrplugin/FtdskTransport.lua']);
        $this->assertTrue(version_compare((string) config('ftdsk.plugin.minimum_version'), $version, '<='));
    }

    public function test_the_download_link_leads_to_the_only_committed_file(): void
    {
        $url = (string) config('ftdsk.plugin.download_url');

        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/downloads/', $url);
        $this->assertSame([$this->committed()], glob(public_path('downloads/*')), 'Senos versijos ZIP ištrink.');
    }

    public function test_the_same_sources_give_the_same_file_and_plain_permissions(): void
    {
        $first = $this->build('first');
        $this->travel(3)->days();
        $second = $this->build('second');

        $this->assertSame(hash_file('sha256', $first), hash_file('sha256', $second));

        $zip = new ZipArchive;
        $zip->open($first);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $zip->getExternalAttributesIndex($i, $system, $attributes);
            $this->assertSame([ZipArchive::OPSYS_UNIX, 0100644], [$system, $attributes >> 16]);
        }
        $zip->close();
    }

    public function test_a_version_that_differs_from_the_config_is_refused(): void
    {
        config(['ftdsk.plugin.latest_version' => '9.9.9']);
        $target = storage_path('framework/testing/refused.zip');

        $this->artisan('ftdsk:plugin-zip', ['--to' => $target])->assertFailed();

        $this->assertFileDoesNotExist($target);
    }

    private function committed(): string
    {
        return public_path(ltrim((string) parse_url((string) config('ftdsk.plugin.download_url'), PHP_URL_PATH), '/'));
    }

    private function build(string $name): string
    {
        $target = storage_path('framework/testing/plugin-'.$name.'.zip');
        $this->artisan('ftdsk:plugin-zip', ['--to' => $target])->assertSuccessful();

        return $target;
    }

    /**
     * @return array<string, string>
     */
    private function contents(string $path): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::RDONLY));
        $contents = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $contents[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }

        $zip->close();

        return $contents;
    }
}
