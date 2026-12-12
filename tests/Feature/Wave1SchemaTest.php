<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Galerijos pagrindas (D-360): nauji stulpeliai pradžioje tušti, albumo tvarka – pagal laiką, o migraciją galima atšaukti.
 */
class Wave1SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_albums_are_ordered_by_time_and_the_new_columns_are_optional(): void
    {
        $albums = collect(Schema::getColumns('albums'))->keyBy('name');
        $photos = collect(Schema::getColumns('photos'))->keyBy('name');

        $this->assertStringContainsString('time', (string) $albums['sort_mode']['default']);
        $this->assertFalse($albums['sort_mode']['nullable']);

        foreach ([$albums['section_order'], $albums['purged_at'], $photos['taken_at'], $photos['purged_at'], $photos['position']] as $column) {
            $this->assertTrue($column['nullable'], $column['name']);
        }
    }

    public function test_the_migration_can_be_rolled_back_and_applied_again(): void
    {
        $migration = require database_path('migrations/2026_12_11_000000_add_wave1_columns.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('photos', 'taken_at'));
        $this->assertFalse(Schema::hasColumn('albums', 'sort_mode'));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('photos', ['taken_at', 'purged_at']));
        $this->assertTrue(Schema::hasColumns('albums', ['sort_mode', 'section_order', 'purged_at']));
    }
}
