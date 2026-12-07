<?php

namespace Tests\Feature\Admin;

use App\Admin\SecretMask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * C4: paslapčių kaukė klaidos eilutėje. Kiekvienas atvejis atskirai; paprasta klaida nekeičiama.
 * Žetonai ir parašai čia išgalvoti (08 taisyklė 29).
 */
class SecretMaskTest extends TestCase
{
    public function test_a_telegram_bot_token_in_the_url_is_hidden(): void
    {
        $masked = SecretMask::apply('Client error: `POST https://api.telegram.org/bot123456:AAH-fake_Token9/sendMessage` resulted in a `404`');

        $this->assertStringNotContainsString('123456', $masked);
        $this->assertStringNotContainsString('AAH-fake_Token9', $masked);
        $this->assertSame('Client error: `POST https://api.telegram.org/bot***/sendMessage` resulted in a `404`', $masked);
    }

    public function test_the_whole_query_string_of_a_signed_url_is_hidden(): void
    {
        $masked = SecretMask::apply('cURL error 28: Operation timed out for https://bucket.s3.example.com/o/abc?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAFAKE%2F20261207&X-Amz-Signature=deadbeef01 after 30 s');

        $this->assertStringNotContainsString('X-Amz', $masked);
        $this->assertStringNotContainsString('AKIAFAKE', $masked);
        $this->assertStringNotContainsString('deadbeef01', $masked);
        // Kelias lieka, kaukė baigiasi ties tarpu.
        $this->assertSame('cURL error 28: Operation timed out for https://bucket.s3.example.com/o/abc?*** after 30 s', $masked);
    }

    public function test_user_and_password_in_the_url_are_hidden(): void
    {
        $masked = SecretMask::apply('Connection refused for https://backup:fake-pass@box.example.com:23/path');

        $this->assertStringNotContainsString('backup', $masked);
        $this->assertStringNotContainsString('fake-pass', $masked);
        $this->assertSame('Connection refused for https://***@box.example.com:23/path', $masked);
    }

    public function test_all_three_secrets_in_one_line_are_hidden(): void
    {
        $masked = SecretMask::apply('https://u:p@api.telegram.org/bot42:Tok_en-1/getMe?a=1&b=2');

        $this->assertSame('https://***@api.telegram.org/bot***/getMe?***', $masked);
    }

    /** @return array<string, array{string}> */
    public static function plainErrors(): array
    {
        return [
            'class and message' => ['RuntimeException: nepavyko sudėti dalį'],
            'url without secrets' => ['Client error: `GET https://example.com/api/photos` resulted in a `500`'],
            'email in the path is not a login' => ['Nepavyko: https://example.com/u/vardas@example.com'],
            'bot word without a token' => ['Robot 12 sustojo: bot offline'],
            'sql error' => ['SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint "photos_pkey"'],
            'empty' => [''],
        ];
    }

    #[DataProvider('plainErrors')]
    public function test_an_ordinary_error_is_not_changed(string $line): void
    {
        $this->assertSame($line, SecretMask::apply($line));
    }
}
