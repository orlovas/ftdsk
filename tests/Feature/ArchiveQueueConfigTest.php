<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ComposeFiles;
use Tests\TestCase;

/**
 * B-02, PR 6b: kopijavimo eilė „archive“. Jos pavadinimai ir skaičiai gyvena trijose vietose (config/ftdsk.php,
 * config/queue.php, compose.yaml); jei jie išsiskiria, užduotys lieka be darbuotojo arba vyksta per daug ryšių (D-153).
 */
class ArchiveQueueConfigTest extends TestCase
{
    use ComposeFiles;

    public function test_the_connection_is_its_own_database_queue_that_waits_longer_than_a_copy_may_run(): void
    {
        $name = (string) config('ftdsk.archive.copy.connection');
        $connection = config('queue.connections.'.$name);

        $this->assertIsArray($connection);
        $this->assertSame('database', $connection['driver']);
        // Savas eilės pavadinimas: nuotraukų, laiškų ir ZIP darbuotojai šių užduočių nepaima.
        $this->assertSame($name, $connection['queue']);
        $this->assertNotContains($name, [config('ftdsk.processing.queue'), config('ftdsk.login.mail_queue'), config('queue.connections.zip.queue')]);
        // Skaičius paimamas iš config/ftdsk.php, kuris turi būti įkeltas anksčiau už config/queue.php: tuščias rezultatas čia reikštų tvarkos pasikeitimą.
        $this->assertSame((int) config('ftdsk.archive.copy.queue_retry_after_seconds'), $connection['retry_after']);
        $this->assertGreaterThan((int) config('ftdsk.archive.copy.timeout_seconds'), $connection['retry_after']);
        // Ta pati lentelė kaip kitų jungčių.
        $this->assertSame(config('queue.connections.zip.table'), $connection['table']);
    }

    public function test_the_zip_connection_is_left_as_it_was(): void
    {
        $this->assertSame('zip', config('queue.connections.zip.queue'));
        $this->assertSame(2 * 60 * 60 + 15 * 60, config('queue.connections.zip.retry_after'));
    }

    #[DataProvider('composeFiles')]
    public function test_exactly_one_compose_service_works_the_archive_queue_and_no_other_service_takes_it(string $file): void
    {
        $compose = (string) file_get_contents(base_path($file));
        $name = (string) config('ftdsk.archive.copy.connection');

        $this->assertSame(1, preg_match_all('/^\s+command:.*\'queue:work\', \''.preg_quote($name, '/').'\'/m', $compose));
        // Fotografijų darbuotojas klauso tik laiškų ir apdorojimo eilių.
        $this->assertDoesNotMatchRegularExpression('/--queue=[^\']*'.preg_quote($name, '/').'/', $compose);
    }

    #[DataProvider('composeFiles')]
    public function test_the_number_of_copy_workers_fits_the_storage_box_connection_limit(string $file): void
    {
        $compose = (string) file_get_contents(base_path($file));

        $this->assertSame(1, preg_match('/^    archive-worker:\n(?:        .*\n|\n)*?        deploy:\n            replicas: (\d+)\n/m', $compose, $found));

        $workers = (int) $found[1];
        $limits = config('ftdsk.archive.connections');

        $this->assertGreaterThanOrEqual(1, $workers);
        // Kiekvienas darbuotojas laiko vieną ryšį vienu metu (queue:work vykdo po vieną užduotį).
        $this->assertLessThanOrEqual($limits['copy_workers_max'], $workers);
        // Kopijavimas kartu su kitu darbu lieka žemiau dėžės ribos (D-153).
        $this->assertLessThan($limits['limit'], $limits['copy_workers_max'] + $limits['reserved_for_other']);
        $this->assertSame(10, $limits['limit']);
        $this->assertLessThanOrEqual(4, $limits['copy_workers_max']);
    }
}
