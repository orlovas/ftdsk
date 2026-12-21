<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Stripe SDK (D-482) pasiekiamas tik per vieną adapterį už PaymentGateway: kitur kode, maršrutuose, konfigūracijoje,
 * migracijose ir šablonuose jo klasių nėra, todėl testuose tinklas niekada neatidaromas. Stripe raktai ir vebhuko paslaptis
 * skaitomi tik tam skirtose vietose.
 */
class StripeSdkTest extends TestCase
{
    private const string ADAPTER = 'app/Services/StripePaymentGateway.php';

    private const string SECRET_READER = 'app/Providers/AppServiceProvider.php';

    private const string WEBHOOK_SECRET_READER = 'app/Http/Controllers/StripeWebhookController.php';

    private const string ENV_READER = 'config/ftdsk.php';

    /** @var list<string> */
    private const array DIRECTORIES = ['app', 'routes', 'resources/views', 'config', 'database', 'bootstrap'];

    public function test_the_sdk_is_used_only_by_the_gateway_adapter(): void
    {
        $violations = [];

        foreach ($this->files(self::DIRECTORIES) as $file) {
            if ($file !== self::ADAPTER && preg_match('/\\\\?Stripe\\\\/i', $this->codeWithoutComments($file)) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'Stripe SDK – tik '.self::ADAPTER.'.');
    }

    public function test_the_secret_key_and_webhook_secret_are_read_only_in_allowed_places(): void
    {
        $violations = [];

        foreach ($this->files(self::DIRECTORIES) as $file) {
            $code = $this->codeWithoutComments($file);

            if ($file !== self::SECRET_READER && str_contains($code, 'billing.stripe_secret')) {
                $violations[] = $file.' (billing.stripe_secret)';
            }

            if ($file !== self::WEBHOOK_SECRET_READER && str_contains($code, 'billing.stripe_webhook_secret')) {
                $violations[] = $file.' (billing.stripe_webhook_secret)';
            }

            if ($file !== self::ENV_READER && preg_match('/\b(?:env|getenv)\(\s*[\'"]STRIPE_|\bEnv::get\(\s*[\'"]STRIPE_|\$_(?:ENV|SERVER)\[\s*[\'"]STRIPE_/i', $code) === 1) {
                $violations[] = $file.' (env STRIPE_*)';
            }
        }

        $this->assertSame([], $violations, 'Stripe paslaptys skaitomos tik tam skirtose vietose.');
    }

    public function test_the_adapter_never_writes_the_key_or_a_response_body_to_a_log_or_a_message(): void
    {
        $code = $this->codeWithoutComments(self::ADAPTER);

        $this->assertSame(
            0,
            preg_match('/\bLog::|\buse\s+Illuminate\\\\Support\\\\Facades\\\\(?:\{[^}]*\bLog\b[^}]*\}|Log\s+as\b)|\bapp\(\s*[\'"]log[\'"]|\bLoggerInterface\b|\blogger\(|\breport\(|\berror_log\(|\bvar_export\(|\bvar_dump\(|\bprint_r\(|\bdd\(|\bdump\(|->getMessage\(|getHttpBody|getJsonBody|\.\s*\$this->secret|\$this->secret\s*\./i', $code),
        );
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
            $path = $root.'/'.$directory;

            if (! is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && in_array($file->getExtension(), ['php'], true)) {
                    $files[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }

        sort($files);

        return $files;
    }

    private function codeWithoutComments(string $file): string
    {
        $code = '';

        foreach (token_get_all((string) file_get_contents(dirname(__DIR__, 2).'/'.$file)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }

                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }
}
