<?php

namespace Tests\Feature;

use App\Storage\OriginalStoreUnavailable;
use App\Storage\S3OriginalStore;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Saugykla, kuri priima ryšį, bet neatsako: užklausa turi baigtis klaida, o ne laikyti eilę ar tvarkaraštį be galo.
 */
class S3TimeoutTest extends TestCase
{
    /**
     * @param  Closure(S3OriginalStore): mixed  $call
     */
    #[DataProvider('calls')]
    public function test_a_silent_store_becomes_an_error(Closure $call): void
    {
        // Ryšį priima pati operacinė sistema (backlog), o atsakymo niekas nerašo.
        $silent = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($silent);

        $store = new S3OriginalStore([
            'endpoint' => 'http://'.stream_socket_get_name($silent, false), 'public_endpoint' => null, 'region' => 'waw', 'bucket' => 'b',
            'key' => 'k', 'secret' => 's', 'path_style' => true, 'request_timeout' => 1,
        ]);
        $started = microtime(true);

        try {
            $call($store);
            $this->fail('Turėjo būti klaida.');
        } catch (OriginalStoreUnavailable) {
            $this->assertLessThan(30, microtime(true) - $started);
        } finally {
            fclose($silent);
        }
    }

    /**
     * @return array<string, array{Closure(S3OriginalStore): mixed}>
     */
    public static function calls(): array
    {
        return [
            'size' => [fn (S3OriginalStore $store): ?int => $store->size('o/a/b/c')],
            'erase' => [fn (S3OriginalStore $store) => $store->erase('o/a/b/c')],
        ];
    }
}
