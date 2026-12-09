<?php

namespace Tests\Feature\Support;

use App\Support\PublicLink;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T3: PublicLink elgsena su galimais, klaidingais ir apgaulingais adresais bei Instagram vardais.
 */
class PublicLinkTest extends TestCase
{
    #[DataProvider('validAddresses')]
    public function test_valid_addresses_are_accepted(string $url): void
    {
        $this->assertSame($url, PublicLink::address($url));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validAddresses(): array
    {
        return [
            'simple https' => ['https://jonas.lt'],
            'http with subdomain and path' => ['http://foto.jonas.lt/galerija?a=1#top'],
            'european diacritics in host' => ['https://žėrutė.lt/apie'],
            'punycode tld' => ['https://example.xn--p1ai/'],
            'exact max length 255' => ['https://jonas.lt/'.str_repeat('a', 255 - strlen('https://jonas.lt/'))],
        ];
    }

    #[DataProvider('invalidAddresses')]
    public function test_invalid_or_unsafe_addresses_return_null(mixed $url): void
    {
        $this->assertNull(PublicLink::address($url));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidAddresses(): array
    {
        return [
            'empty string' => [''],
            'integer' => [123],
            'array' => [['https://jonas.lt']],
            'missing scheme' => ['jonas.lt'],
            'javascript scheme' => ['javascript:alert(1)'],
            'data scheme' => ['data:text/html,<h1>x</h1>'],
            'mailto scheme' => ['mailto:jonas@jonas.lt'],
            'tel scheme' => ['tel:+37060000000'],
            'ip address' => ['http://127.0.0.1/'],
            'port number' => ['https://jonas.lt:8080/'],
            'userinfo in url' => ['https://user@jonas.lt/'],
            'cyrillic homoglyph in host' => ["https://j\u{043E}nas.lt"],
            'single-char tld' => ['https://jonas.a'],
            'whitespace in path' => ['https://jonas.lt/a b'],
            'backslash in path' => ['https://jonas.lt/a\\b'],
            'angle brackets in path' => ['https://jonas.lt/<script>'],
            'double quote in path' => ['https://jonas.lt/"a"'],
            'control char in path' => ["https://jonas.lt/a\nb"],
            'over max length 256' => ['https://jonas.lt/'.str_repeat('a', 256 - strlen('https://jonas.lt/'))],
        ];
    }

    public function test_instagram_name_validation_and_formatting(): void
    {
        $this->assertSame('jonas.foto_1', PublicLink::instagramName('jonas.foto_1'));
        $this->assertSame(str_repeat('a', 30), PublicLink::instagramName(str_repeat('a', 30)));
        $this->assertSame('https://www.instagram.com/jonas.foto_1/', PublicLink::instagramAddress('jonas.foto_1'));

        foreach (['', null, 123, '@jonas', '.jonas', 'jonas.', 'jonas foto', 'jonas/1', str_repeat('a', 31)] as $bad) {
            $this->assertNull(PublicLink::instagramName($bad));
        }
    }

    public function test_host_strips_scheme_www_and_path(): void
    {
        $this->assertSame('jonas.lt', PublicLink::host('https://www.jonas.lt/apie?x=1#y'));
        $this->assertSame('foto.jonas.lt', PublicLink::host('http://foto.jonas.lt/darbai'));
        $this->assertSame('jonas.lt', PublicLink::host('https://jonas.lt'));
    }

    public function test_with_scheme_prepends_https_only_when_no_scheme_is_present(): void
    {
        $this->assertSame('https://jonas.lt', PublicLink::withScheme('jonas.lt'));
        $this->assertSame('http://jonas.lt', PublicLink::withScheme('http://jonas.lt'));
        $this->assertSame('javascript:alert(1)', PublicLink::withScheme('javascript:alert(1)'));
        $this->assertSame('', PublicLink::withScheme(''));
        $this->assertSame(['a'], PublicLink::withScheme(['a']));
    }

    public function test_without_at_removes_single_leading_at_and_turns_lone_at_into_null(): void
    {
        $this->assertSame('jonas', PublicLink::withoutAt('@jonas'));
        $this->assertSame('jonas', PublicLink::withoutAt('jonas'));
        $this->assertNull(PublicLink::withoutAt('@'));
        $this->assertSame(123, PublicLink::withoutAt(123));
    }
}
