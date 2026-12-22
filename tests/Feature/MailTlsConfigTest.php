<?php

namespace Tests\Feature;

use Illuminate\Mail\MailManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

class MailTlsConfigTest extends TestCase
{
    #[DataProvider('requireTlsCases')]
    public function test_mail_config_sets_require_tls_from_env_and_defaults_on_in_production(
        string $appEnv,
        ?string $mailRequireTls,
        bool $expected,
    ): void {
        $config = $this->loadMailConfig($appEnv, $mailRequireTls);

        $this->assertSame($expected, $config['mailers']['smtp']['require_tls']);
    }

    /**
     * @return array<string, array{string, ?string, bool}>
     */
    public static function requireTlsCases(): array
    {
        return [
            'production unset' => ['production', null, true],
            'production empty' => ['production', '', true],
            'production false' => ['production', 'false', false],
            'local unset' => ['local', null, false],
            'local true' => ['local', 'true', true],
        ];
    }

    #[DataProvider('transportCases')]
    public function test_smtp_transport_applies_require_tls_setting(bool $requireTls): void
    {
        $transport = app(MailManager::class)->createSymfonyTransport([
            'transport' => 'smtp',
            'host' => '127.0.0.1',
            'port' => 587,
            'require_tls' => $requireTls,
        ]);

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame($requireTls, $transport->isTlsRequired());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function transportCases(): array
    {
        return [
            'required' => [true],
            'optional' => [false],
        ];
    }

    public function test_production_env_example_keeps_port_587_and_enables_mail_require_tls(): void
    {
        $contents = (string) file_get_contents(base_path('.env.production.example'));

        $this->assertMatchesRegularExpression('/^MAIL_PORT=587$/m', $contents);
        $this->assertMatchesRegularExpression('/^MAIL_REQUIRE_TLS=true$/m', $contents);
    }

    /**
     * @return array{mailers: array{smtp: array{require_tls: bool}}}
     */
    private function loadMailConfig(string $appEnv, ?string $mailRequireTls): array
    {
        $keys = ['APP_ENV', 'MAIL_REQUIRE_TLS'];
        $previous = [];

        foreach ($keys as $key) {
            $previous[$key] = [
                'getenv' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
        }

        try {
            $this->setEnvValue('APP_ENV', $appEnv);
            $this->setEnvValue('MAIL_REQUIRE_TLS', $mailRequireTls);

            /** @var array{mailers: array{smtp: array{require_tls: bool}}} $config */
            $config = require config_path('mail.php');

            return $config;
        } finally {
            foreach ($previous as $key => $state) {
                if ($state['getenv'] === false) {
                    putenv($key);
                } else {
                    putenv($key.'='.$state['getenv']);
                }

                if ($state['env_exists']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['server_exists']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }

    private function setEnvValue(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }

        putenv($key.'='.$value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}
