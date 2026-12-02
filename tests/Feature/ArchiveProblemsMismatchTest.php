<?php

namespace Tests\Feature;

use App\Services\ArchiveProblems;
use App\Storage\ArchiveMismatch;
use App\Storage\OriginalMismatch;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\TestCase;

/**
 * B-02, PR 6c: neatitikimų sąrašas (D-172, D-190). Talpykla nemoka išvardyti raktų, todėl perspėjimas, kuriam
 * nuotraukoms nepavyko sutikrinti sumos, remiasi šiuo sąrašu.
 */
class ArchiveProblemsMismatchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_both_kinds_of_mismatch_are_listed_but_other_errors_are_not(): void
    {
        $problems = new ArchiveProblems;

        $problems->record('one', OriginalMismatch::class, 'x');
        $problems->record('two', ArchiveMismatch::class, 'y');
        $problems->record('three', RuntimeException::class, 'z');

        $this->assertSame(['one', 'two'], array_keys($problems->mismatches()));
        $this->assertSame(OriginalMismatch::class, $problems->mismatches()['one']['reason']);
        $this->assertTrue($problems->paused('three'));
    }

    public function test_the_list_survives_the_pause_after_an_error(): void
    {
        $problems = new ArchiveProblems;
        $problems->record('one', ArchiveMismatch::class, 'x');

        $this->travel(7)->hours();

        $this->assertFalse($problems->paused('one'));
        $this->assertSame(['one'], array_keys($problems->mismatches()));
    }

    public function test_a_repeated_mismatch_updates_the_entry_instead_of_adding_one(): void
    {
        $problems = new ArchiveProblems;
        $problems->record('one', ArchiveMismatch::class, 'x');
        $this->travel(7)->hours();
        $problems->record('one', OriginalMismatch::class, 'y');

        $this->assertSame(['one'], array_keys($problems->mismatches()));
        $this->assertSame(OriginalMismatch::class, $problems->mismatches()['one']['reason']);
    }

    public function test_forgetting_removes_only_the_named_photos(): void
    {
        $problems = new ArchiveProblems;
        $problems->record('one', ArchiveMismatch::class, 'x');
        $problems->record('two', ArchiveMismatch::class, 'y');
        $problems->record('three', ArchiveMismatch::class, 'z');

        $problems->forgetMismatches(['one', 'three', 'unknown']);
        $problems->forgetMismatches([]);

        $this->assertSame(['two'], array_keys($problems->mismatches()));
    }

    public function test_a_busy_lock_does_not_throw_from_the_failed_handler(): void
    {
        config(['ftdsk.alerts.second_copy.mismatch_lock_wait_seconds' => 0]);
        $lock = Cache::lock('archive-copy-mismatches-lock', 10);
        $this->assertTrue($lock->get());

        (new ArchiveProblems)->record('one', ArchiveMismatch::class, 'x');

        // Pati problema užrašyta (nuotrauka sustabdyta), tik sąrašas neatnaujintas.
        $this->assertTrue((new ArchiveProblems)->paused('one'));
        $this->assertSame([], (new ArchiveProblems)->mismatches());

        $lock->release();
    }
}
