<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\RawTransitions;
use App\Storage\OriginalStoreUnavailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * RAW būsenos (Q-106): „Paruošta“ tik tada, kai saugykloje yra lygiai deklaruoto dydžio objektas.
 */
class RawTransitionsTest extends TestCase
{
    use RefreshDatabase;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $account = new Account(['plan' => Plan::Plus]);
        $account->forceFill(['slug' => 'raw-'.Str::lower(Str::random(8)), 'bytes_originals' => 0])->save();
        $this->album = Album::query()->create(['account_id' => $account->id, 'slug' => 'a-'.Str::lower(Str::random(8)), 'title' => 'RAW']);
    }

    public function test_a_started_upload_has_its_final_key(): void
    {
        $raw = $this->started(500);

        $this->assertSame('r/'.$this->album->account_id.'/'.$this->album->id.'/'.$raw->id, $raw->original_key);
        $this->assertSame(500, $raw->refresh()->bytes_declared);
        $this->assertNull($raw->uploaded_at);
        $this->assertNull($raw->deleted_at);
    }

    public function test_extending_moves_only_the_expiry(): void
    {
        $raw = $this->started(500);
        $key = $raw->original_key;

        $this->transitions()->extendUpload($raw, now()->addHours(2));

        $this->assertSame($key, $raw->refresh()->original_key);
        $this->assertTrue($raw->upload_expires_at->greaterThan(now()->addHour()));
    }

    public function test_nothing_changes_while_the_object_is_missing(): void
    {
        $raw = $this->transitions()->confirmUpload($this->started(500));

        $this->assertNull($raw->uploaded_at);
        $this->assertNull($raw->deleted_at);
    }

    public function test_an_object_of_the_declared_size_is_ready_and_stays_so(): void
    {
        $raw = $this->started(500);
        $this->originals->put($raw->original_key, 500);

        $first = $this->transitions()->confirmUpload($raw)->uploaded_at;
        $this->travel(1)->minutes();
        $again = $this->transitions()->confirmUpload($raw->refresh());

        $this->assertSame(500, $again->bytes);
        $this->assertEquals($first?->timestamp, $again->uploaded_at?->timestamp);
    }

    public function test_another_size_is_refused_for_good(): void
    {
        $raw = $this->started(500);
        $this->originals->put($raw->original_key, 499);
        $this->transitions()->confirmUpload($raw);

        $this->originals->put($raw->original_key, 500);
        $raw = $this->transitions()->confirmUpload($raw->refresh());

        $this->assertNotNull($raw->deleted_at);
        $this->assertNull($raw->uploaded_at);
        $this->assertNull($raw->bytes);
    }

    public function test_only_a_started_upload_can_be_extended(): void
    {
        // Paruošto failo nuoroda leistų originalą perrašyti (1 invariantas), atmesto – įkelti į niekur.
        $ready = $this->started(500);
        $this->originals->put($ready->original_key, 500);
        $this->transitions()->confirmUpload($ready->fresh() ?? $ready);
        $refused = $this->started(500);
        $this->originals->put($refused->original_key, 499);
        $this->transitions()->confirmUpload($refused);

        foreach ([$ready->fresh(), $refused->fresh()] as $raw) {
            $expires = $raw?->upload_expires_at->timestamp;

            try {
                $this->transitions()->extendUpload($raw ?? $ready, now()->addHours(5));
                $this->fail('Turėjo atsisakyti.');
            } catch (LogicException) {
                $this->assertSame($expires, $raw?->refresh()->upload_expires_at->timestamp);
            }
        }
    }

    public function test_a_stale_copy_does_not_decide_again(): void
    {
        $raw = $this->started(500);
        $stale = RawFile::query()->findOrFail($raw->id);
        $this->originals->put($raw->original_key, 500);
        $ready = $this->transitions()->confirmUpload($raw);
        $this->originals->put($raw->original_key, 499);

        $again = $this->transitions()->confirmUpload($stale);

        $this->assertNull($again->deleted_at);
        $this->assertEquals($ready->uploaded_at?->timestamp, $again->uploaded_at?->timestamp);
    }

    public function test_an_unavailable_store_changes_nothing(): void
    {
        $raw = $this->started(500);
        $this->originals->down = true;

        try {
            $this->transitions()->confirmUpload($raw);
            $this->fail('Turėjo mesti OriginalStoreUnavailable.');
        } catch (OriginalStoreUnavailable) {
            $this->assertNull($raw->refresh()->uploaded_at);
            $this->assertNull($raw->deleted_at);
        }
    }

    private function started(int $bytes): RawFile
    {
        return $this->transitions()->startUpload($this->album, 'IMG_1.CR3', $bytes, now()->addHour());
    }

    private function transitions(): RawTransitions
    {
        return $this->app->make(RawTransitions::class);
    }
}
