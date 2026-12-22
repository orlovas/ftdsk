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
        ?string $appEnv,
        ?string $mailRequireTls,
        bool $expected,
    ): void {
        $config = $this->loadMailConfig($appEnv, $mailRequireTls);

        $this->assertSame($expected, $config['mailers']['smtp']['require_tls']);
    }

    /**
     * @return array<string, array{?string, ?string, bool}>
     */
    public static function requireTlsCases(): array
    {
        return [
            'app env unset' => [null, null, true],
            'production unset' => ['production', null, true],
            'production empty' => ['production', '', true],
            'production whitespace' => ['production', '   ', true],
            'production invalid nope' => ['production', 'nope', true],
            'production invalid tru' => ['production', 'tru', true],
            'production literal null' => ['production', 'null', true],
            'production false' => ['production', 'false', false],
            'production paren false' => ['production', '(false)', false],
            'production zero' => ['production', '0', false],
            'testing unset' => ['testing', null, false],
            'staging unset' => ['staging', null, false],
            'local unset' => ['local', null, false],
            'local true' => ['local', 'true', true],
            'local one' => ['local', '1', true],
            'local yes' => ['local', 'yes', true],
        ];
    }

    #[DataProvider('transportCases')]
    public function test_smtp_transport_applies_require_tls_setting(string $appEnv, ?string $mailRequireTls, bool $expected): void
    {
        $config = $this->loadMailConfig($appEnv, $mailRequireTls);
        $transport = app(MailManager::class)->createSymfonyTransport($config['mailers']['smtp']);

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame($expected, $transport->isTlsRequired());
    }

    /**
     * @return array<string, array{string, ?string, bool}>
     */
    public static function transportCases(): array
    {
        return [
            'production default required' => ['production', null, true],
            'production explicit false' => ['production', 'false', false],
            'local default optional' => ['local', null, false],
            'local explicit true' => ['local', 'true', true],
        ];
    }

    public function test_production_env_example_keeps_port_587_and_enables_mail_require_tls(): void
    {
        $contents = (string) file_get_contents(base_path('.env.production.example'));

        $this->assertMatchesRegularExpression('/^MAIL_PORT=587$/m', $contents);
        $this->assertMatchesRegularExpression('/^MAIL_REQUIRE_TLS=true$/m', $contents);
    }

    /**
     * @return array{mailers: array{smtp: array<string, mixed>}}
     */
    private function loadMailConfig(?string $appEnv, ?string $mailRequireTls): array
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

            /** @var array{mailers: array{smtp: array<string, mixed>}} $config */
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
