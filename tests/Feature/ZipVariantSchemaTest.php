<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * WS2 (D-307): ZIP dalies rūšis. Esamos eilutės lieka originalais, unikalumas skiria originalą nuo web dydžio.
 */
class ZipVariantSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_variant_defaults_to_original(): void
    {
        $variant = collect(Schema::getColumns('zip_parts'))->firstWhere('name', 'variant');

        $this->assertIsArray($variant);
        $this->assertFalse($variant['nullable']);
        $this->assertStringContainsString('original', (string) $variant['default']);
    }

    public function test_the_part_identity_is_unique_per_variant_and_not_without_it(): void
    {
        $uniques = collect(Schema::getIndexes('zip_parts'))
            ->filter(fn (array $index): bool => $index['unique'] && ! $index['primary'])
            ->map(fn (array $index): array => $index['columns'])
            ->values()
            ->all();

        $this->assertContains(['album_id', 'variant', 'number', 'manifest_hash', 'epoch'], $uniques);
        $this->assertNotContains(['album_id', 'number', 'manifest_hash', 'epoch'], $uniques);
    }
}
