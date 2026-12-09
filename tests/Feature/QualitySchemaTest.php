<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * D-325 (M0): kokybės plano laukai yra, nauji laukai leidžia null (arba turi numatytąją reikšmę), todėl esami duomenys nesikeičia.
 */
class QualitySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_new_columns_exist_and_are_optional(): void
    {
        $optional = [
            'accounts' => ['locale', 'plan_until', 'quota_bytes', 'max_file_bytes', 'max_devices', 'limits_note'],
            'invites' => ['plan_until'],
            'photos' => ['duration_ms'],
        ];

        foreach ($optional as $table => $names) {
            $columns = collect(Schema::getColumns($table))->keyBy('name');

            foreach ($names as $name) {
                $this->assertTrue($columns->has($name), "$table.$name is missing");
                $this->assertTrue($columns[$name]['nullable'], "$table.$name must allow null");
            }
        }
    }

    public function test_the_media_kind_defaults_to_image(): void
    {
        $kind = collect(Schema::getColumns('photos'))->firstWhere('name', 'kind');

        $this->assertIsArray($kind);
        $this->assertFalse($kind['nullable']);
        $this->assertStringContainsString('image', (string) $kind['default']);
    }
}
