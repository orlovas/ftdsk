<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\RawFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * RAW schema (D-352…D-355, Q-101): atskira lentelė raw_files, todėl nuotraukų užklausos RAW failų nemato.
 */
class RawSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_table_and_the_new_columns_are_as_approved(): void
    {
        $columns = collect(Schema::getColumns('raw_files'))->keyBy('name');

        $this->assertEqualsCanonicalizing(
            ['id', 'album_id', 'original_key', 'original_name', 'bytes_declared', 'bytes', 'sha256', 'upload_expires_at', 'uploaded_at', 'deleted_at', 'purged_at', 'created_at', 'updated_at'],
            $columns->keys()->all(),
        );

        foreach (['bytes', 'sha256', 'uploaded_at', 'deleted_at', 'purged_at'] as $name) {
            $this->assertTrue($columns[$name]['nullable'], $name);
        }

        $accounts = collect(Schema::getColumns('accounts'))->keyBy('name');
        $this->assertTrue($accounts['raw_quota_bytes']['nullable']);
        $this->assertTrue($accounts['raw_erase_after']['nullable']);
        $this->assertFalse(collect(Schema::getColumns('albums'))->keyBy('name')['raw_for_guests']['nullable']);
    }

    public function test_the_keys_indexes_and_the_guest_default_are_in_the_database(): void
    {
        $indexes = collect(Schema::getIndexes('raw_files'));
        $this->assertTrue($indexes->contains(fn (array $index) => $index['columns'] === ['original_key'] && $index['unique']));
        $this->assertTrue($indexes->contains(fn (array $index) => $index['columns'] === ['album_id', 'deleted_at']));

        $foreign = collect(Schema::getForeignKeys('raw_files'))->sole();
        $this->assertSame(['album_id'], $foreign['columns']);
        $this->assertSame('albums', $foreign['foreign_table']);

        $default = collect(Schema::getColumns('albums'))->keyBy('name')['raw_for_guests']['default'];
        $this->assertContains(trim((string) $default, "'"), ['0', 'false']);
    }

    public function test_guests_get_no_raw_until_the_photographer_switches_it_on(): void
    {
        $this->assertFalse((new Album)->raw_for_guests);
    }

    public function test_the_key_is_built_from_ids_only(): void
    {
        $album = new Album;
        $album->forceFill(['id' => '01aaaaaaaaaaaaaaaaaaaaaaaa', 'account_id' => '01bbbbbbbbbbbbbbbbbbbbbbbb']);

        $this->assertSame(
            'r/01bbbbbbbbbbbbbbbbbbbbbbbb/01aaaaaaaaaaaaaaaaaaaaaaaa/01cccccccccccccccccccccccc',
            RawFile::originalKey($album, '01cccccccccccccccccccccccc'),
        );
    }

    public function test_the_migration_can_be_rolled_back_and_applied_again(): void
    {
        $migration = require database_path('migrations/2026_12_12_000000_create_raw_files.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('raw_files'));
        $this->assertFalse(Schema::hasColumn('accounts', 'raw_quota_bytes'));
        $this->assertFalse(Schema::hasColumn('albums', 'raw_for_guests'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('raw_files'));
        $this->assertTrue(Schema::hasColumns('accounts', ['raw_quota_bytes', 'raw_erase_after']));
        $this->assertTrue(Schema::hasColumn('albums', 'raw_for_guests'));
    }
}
