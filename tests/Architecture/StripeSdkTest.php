<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Stripe SDK (D-482) pasiekiamas tik per vieną adapterį už PaymentGateway: kitur kode, maršrutuose ir šablonuose jo klasių
 * nėra, todėl testuose tinklas niekada neatidaromas. Stripe raktas skaitomas tik ten, kur jungiamas adapteris.
 */
class StripeSdkTest extends TestCase
{
    private const string ADAPTER = 'app/Services/StripePaymentGateway.php';

    private const string SECRET_READER = 'app/Providers/AppServiceProvider.php';

    public function test_the_sdk_is_used_only_by_the_gateway_adapter(): void
    {
        $violations = [];

        foreach ($this->files(['app', 'routes', 'resources/views']) as $file) {
            if ($file !== self::ADAPTER && preg_match('/\\\\?Stripe\\\\(?!Signature\b)/', $this->read($file)) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'Stripe SDK – tik '.self::ADAPTER.'.');
    }

    public function test_the_secret_key_is_read_only_where_the_adapter_is_wired(): void
    {
        $violations = [];

        foreach ($this->files(['app', 'routes', 'resources/views']) as $file) {
            if ($file !== self::SECRET_READER && str_contains($this->read($file), 'billing.stripe_secret')) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'Stripe raktas – tik '.self::SECRET_READER.'.');
    }

    public function test_the_adapter_never_writes_the_key_or_a_response_body_to_a_log_or_a_message(): void
    {
        $code = $this->read(self::ADAPTER);

        $this->assertSame(0, preg_match('/Log::|logger\(|getHttpBody|getJsonBody|\.\s*\$this->secret|\$this->secret\s*\./', $code));
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function files(array $directories): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];

        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if (in_array($file->getExtension(), ['php'], true)) {
                    $files[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        sort($files);

        return $files;
    }

    private function read(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$file);
    }
}
