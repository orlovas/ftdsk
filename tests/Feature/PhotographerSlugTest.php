<?php

namespace Tests\Feature;

use App\Rules\PhotographerSlug;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T3: PhotographerSlug ribos, formatas, tipai ir visi rezervuoti žodžiai.
 */
class PhotographerSlugTest extends TestCase
{
    #[DataProvider('validSlugs')]
    public function test_valid_slugs_pass(string $slug): void
    {
        $validator = Validator::make(['slug' => $slug], ['slug' => [new PhotographerSlug]]);

        $this->assertFalse($validator->fails(), (string) json_encode($validator->errors()->all()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validSlugs(): array
    {
        return [
            'min length 3' => ['jon'],
            'with hyphen and digits' => ['jonas-foto-2026'],
            'max length 63' => [str_repeat('a', 63)],
        ];
    }

    public function test_empty_and_non_string_values_fail(): void
    {
        foreach ([null, 123, ['jonas']] as $value) {
            $validator = Validator::make(['slug' => $value], ['slug' => [new PhotographerSlug]]);
            $this->assertTrue($validator->fails());
            $this->assertSame([__('ftdsk.slug.format')], $validator->errors()->get('slug'));
        }

        $min = (int) config('ftdsk.account.slug_min_length');
        $max = (int) config('ftdsk.account.slug_max_length');
        $empty = Validator::make(['slug' => ''], ['slug' => [new PhotographerSlug]]);
        $this->assertTrue($empty->fails());
        $this->assertSame([__('ftdsk.slug.length', ['min' => $min, 'max' => $max])], $empty->errors()->get('slug'));
    }

    public function test_length_boundaries_fail_with_length_message(): void
    {
        $min = (int) config('ftdsk.account.slug_min_length');
        $max = (int) config('ftdsk.account.slug_max_length');

        foreach ([str_repeat('a', $min - 1), str_repeat('a', $max + 1)] as $slug) {
            $validator = Validator::make(['slug' => $slug], ['slug' => [new PhotographerSlug]]);
            $this->assertTrue($validator->fails());
            $this->assertSame([__('ftdsk.slug.length', ['min' => $min, 'max' => $max])], $validator->errors()->get('slug'));
        }
    }

    #[DataProvider('badFormatSlugs')]
    public function test_bad_format_slugs_fail_with_format_message(string $slug): void
    {
        $validator = Validator::make(['slug' => $slug], ['slug' => [new PhotographerSlug]]);

        $this->assertTrue($validator->fails());
        $this->assertSame([__('ftdsk.slug.format')], $validator->errors()->get('slug'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badFormatSlugs(): array
    {
        return [
            'uppercase' => ['Jonas'],
            'leading hyphen' => ['-jonas'],
            'trailing hyphen' => ['jonas-'],
            'double hyphen' => ['jonas--foto'],
            'underscore' => ['jonas_foto'],
            'lithuanian diacritic' => ['ėjas'],
            'trailing newline' => ["jonas\n"],
        ];
    }

    public function test_every_reserved_slug_fails_with_reserved_message(): void
    {
        $min = (int) config('ftdsk.account.slug_min_length');
        $max = (int) config('ftdsk.account.slug_max_length');

        $reservedSlugs = (array) config('ftdsk.names.reserved');
        $this->assertNotEmpty($reservedSlugs);

        foreach ($reservedSlugs as $reserved) {
            $validator = Validator::make(['slug' => $reserved], ['slug' => [new PhotographerSlug]]);
            $this->assertTrue($validator->fails(), "Reserved slug '{$reserved}' passed.");

            $expected = mb_strlen((string) $reserved) < $min
                ? __('ftdsk.slug.length', ['min' => $min, 'max' => $max])
                : __('ftdsk.slug.reserved');

            $this->assertSame([$expected], $validator->errors()->get('slug'));
        }
    }
}
