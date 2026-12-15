<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * /salygos: serverio žurnalai su IP adresais saugomi 30 dienų (Q-130). „docker logs“ laiko ribos neturi, todėl tai,
 * kur IP patenka, turi arba būti rašoma į kasnakt keičiamą failą, arba nebūti rašoma visai.
 */
class ServerLogRetentionTest extends TestCase
{
    public function test_every_caddy_log_goes_to_a_file_that_is_rotated_nightly_and_kept_28_days(): void
    {
        $caddyfile = $this->read('docker/prod/Caddyfile');

        // Numatytasis žurnalas (klaidos) – ne į stderr.
        $this->assertMatchesRegularExpression('/^\tlog default \{\n\t\toutput file \/var\/log\/caddy\/error\.log \{/m', $caddyfile);

        preg_match_all('/output (\S+)/', $caddyfile, $outputs);
        $this->assertSame(['file', 'file'], $outputs[1]);
        $this->assertSame(2, substr_count($caddyfile, 'roll_at 00:00'));
        $this->assertSame(2, substr_count($caddyfile, 'roll_keep_for 28d'));
    }

    public function test_no_tls_variant_adds_a_log_of_its_own(): void
    {
        foreach (glob(base_path('docker/prod/tls/*.caddy')) ?: [] as $path) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(log|output)\b/m', (string) file_get_contents($path), basename($path));
        }
    }

    public function test_php_fpm_writes_no_access_log(): void
    {
        $this->assertMatchesRegularExpression('/^access\.log = \/dev\/null$/m', $this->read('docker/prod/fpm-pool.conf'));
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }
}
