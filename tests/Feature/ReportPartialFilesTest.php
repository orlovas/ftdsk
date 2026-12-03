<?php

namespace Tests\Feature;

use App\Storage\ArchiveStore;
use Tests\Support\FakeArchiveStore;
use Tests\TestCase;

/**
 * B-02, PR 6d: ataskaita apie nebaigtus *.part failus antroje saugykloje (Q-077: tik sąrašas).
 */
class ReportPartialFilesTest extends TestCase
{
    private FakeArchiveStore $archive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->archive = new FakeArchiveStore;
        $this->app->instance(ArchiveStore::class, $this->archive);
    }

    public function test_it_lists_each_partial_file_and_the_totals(): void
    {
        $this->archive->partials = [
            ['path' => 'o/a/b/c.01.part', 'bytes' => 100, 'modified' => 0],
            ['path' => 'o/a/b/d.02.part', 'bytes' => null, 'modified' => null],
        ];

        $this->artisan('ftdsk:report-partial-files')
            ->expectsOutput('o/a/b/c.01.part  100 bytes  1970-01-01 00:00:00')
            ->expectsOutput('o/a/b/d.02.part  ? bytes  ?')
            ->expectsOutput('partial files: 2')
            ->expectsOutput('total bytes: 100')
            ->expectsOutput('nothing was deleted')
            ->assertSuccessful();
    }

    public function test_a_storage_that_does_not_answer_is_not_reported_as_empty(): void
    {
        $this->archive->down = true;

        $this->artisan('ftdsk:report-partial-files')
            ->expectsOutput('storage did not answer, nothing listed')
            ->assertFailed();
    }
}
