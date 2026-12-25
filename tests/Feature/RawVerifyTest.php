<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Jobs\VerifyRawFile;
use App\Models\Account;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\RawTransitions;
use App\Storage\OriginalStore;
use App\Uploads\RawSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * RAW tikrinimas fone (D-352): serveris objektą perskaito vieną kartą – formato antraštė ir SHA-256, ir sutvarko
 * nutrūkusius įkėlimus.
 */
class RawVerifyTest extends TestCase
{
    use RefreshDatabase;

    private const CR3 = "\0\0\0\x18ftypcrx \0\0\0\x01";

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $account = new Account(['plan' => Plan::Plus]);
        $account->forceFill(['slug' => 'raw-'.Str::lower(Str::random(8)), 'bytes_originals' => 0])->save();
        $this->album = Album::query()->create(['account_id' => $account->id, 'slug' => 'a-'.Str::lower(Str::random(8)), 'title' => 'RAW']);
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function heads(): array
    {
        return [
            'cr2' => ['cr2', "II*\0\x10\0\0\0CR\x02\0", true],
            'cr3' => ['cr3', self::CR3, true],
            'nef' => ['nef', "MM\0*\0\0\0\x08", true],
            'nrw' => ['nrw', "II*\0\x08\0\0\0", true],
            'arw' => ['arw', "II*\0\x08\0\0\0", true],
            'dng' => ['dng', "MM\0+\0\x08\0\0", true],
            'pef' => ['pef', "MM\0*\0\0\0\x08", true],
            'raf' => ['raf', 'FUJIFILMCCD-RAW 0201', true],
            'rw2' => ['rw2', "IIU\0\x18\0\0\0", true],
            'orf' => ['orf', "IIRO\x08\0\0\0", true],
            'orf big-endian' => ['orf', "MMOR\0\0\0\x08", true],
            'xmp packet' => ['xmp', "\xEF\xBB\xBF<?xpacket begin", true],
            'xmp meta' => ['xmp', "  \n<x:xmpmeta xmlns:x", true],
            'xmp xml' => ['xmp', '<?xml version="1.0"?>', true],
            'jpeg as cr3' => ['cr3', "\xFF\xD8\xFF\xE1\0\0Exif\0\0", false],
            'png as nef' => ['nef', "\x89PNG\r\n\x1a\n", false],
            'mp4 as cr3' => ['cr3', "\0\0\0\x18ftypisom\0\0\0\x01", false],
            'zip as arw' => ['arw', "PK\x03\x04\x14\0", false],
            'raw as xmp' => ['xmp', "II*\0\x08\0\0\0", false],
            'xmp with a comment first' => ['xmp', "<!-- exported -->\n<x:xmpmeta", true],
            'xmp utf-16' => ['xmp', "\xFF\xFE<\0?\0x\0", true],
            'xmp after long blank' => ['xmp', str_repeat(' ', 200).'<x:xmpmeta', true],
            'empty' => ['dng', '', false],
        ];
    }

    #[DataProvider('heads')]
    public function test_the_header_tells_a_raw_file_from_another(string $extension, string $head, bool $expected): void
    {
        $this->assertSame($expected, RawSignature::matches($extension, $head));
    }

    public function test_a_confirmed_upload_is_queued_for_verification_behind_everything_else(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3.str_repeat('x', 100));

        Queue::assertPushedOn('backfill', VerifyRawFile::class, fn (VerifyRawFile $job) => $job->rawId === $raw->id);
    }

    public function test_the_whole_object_is_hashed(): void
    {
        $contents = self::CR3.random_bytes(3 * 1024 * 1024);
        $raw = $this->uploaded('a.cr3', $contents);

        $this->verify($raw);

        $this->assertSame(hash('sha256', $contents), $raw->refresh()->sha256);
        $this->assertNotNull($raw->uploaded_at);
        $this->assertNull($raw->deleted_at);
    }

    public function test_a_file_that_is_not_raw_is_refused_and_keeps_its_hash(): void
    {
        $contents = "\xFF\xD8\xFF\xE1".str_repeat('j', 200);
        $raw = $this->uploaded('a.cr3', $contents);

        $this->verify($raw);

        $raw->refresh();
        $this->assertNotNull($raw->deleted_at);
        $this->assertNull($raw->uploaded_at);
        $this->assertSame(hash('sha256', $contents), $raw->sha256);
    }

    public function test_a_short_read_is_tried_again_and_changes_nothing(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3.str_repeat('x', 100));
        $this->originals->contents[$raw->original_key] = self::CR3;

        $this->verify($raw)->assertReleased();

        $this->assertNull($raw->refresh()->sha256);
        $this->assertNull($raw->deleted_at);
    }

    public function test_an_unavailable_store_is_tried_again(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3);
        $this->originals->down = true;

        $this->verify($raw)->assertReleased();

        $this->assertNull($raw->refresh()->sha256);
    }

    public function test_a_refusal_by_the_store_is_reported_and_not_retried_at_once(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3);
        $this->mock(OriginalStore::class)->shouldReceive('read')->once()->andThrow(new RuntimeException('403'));
        Log::spy();

        $this->verify($raw)->assertNotReleased()->assertNotFailed();

        Log::shouldHaveReceived('error')->once();
        $this->assertNull($raw->refresh()->sha256);
        $this->assertNull($raw->deleted_at);
    }

    public function test_a_file_deleted_meanwhile_is_not_touched(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3);
        $raw->forceFill(['deleted_at' => now()->startOfSecond()])->save();
        $deletedAt = $raw->refresh()->deleted_at;

        $this->app->make(RawTransitions::class)->reject($raw, str_repeat('0', 64));

        $this->assertNull($raw->refresh()->sha256);
        $this->assertNotNull($raw->uploaded_at);
        $this->assertEquals($deletedAt, $raw->deleted_at);
    }

    public function test_the_sweeper_confirms_what_the_browser_did_not(): void
    {
        $raw = $this->started('a.cr3', 500);
        $this->originals->put($raw->original_key, 500);
        $this->travel(2)->hours();

        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertNotNull($raw->refresh()->uploaded_at);
    }

    public function test_a_silent_store_does_not_hold_the_sweeper_past_its_time(): void
    {
        $this->started('a.cr3', 500);
        $this->started('b.cr3', 500);
        $this->originals->down = true;
        $this->travel(2)->hours();
        Exceptions::fake();

        $this->artisan('ftdsk:sweep-uploads')->assertFailed();
        Exceptions::assertReportedCount(2);

        config(['ftdsk.upload.sweep_gives_up_minutes' => -1]);
        $this->artisan('ftdsk:sweep-uploads')->assertFailed();
        Exceptions::assertReportedCount(3);
    }

    public function test_an_upload_is_given_up_only_after_the_grace_period(): void
    {
        $raw = $this->started('a.cr3', 500);
        $this->travel(2)->hours();

        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();
        $this->assertNull($raw->refresh()->deleted_at);

        $this->travel((int) config('ftdsk.raw.abandon_after_hours'))->hours();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        $this->assertNotNull($raw->refresh()->deleted_at);
        $this->assertNull($raw->uploaded_at);
    }

    public function test_the_sweeper_queues_a_lost_verification_again(): void
    {
        $raw = $this->uploaded('a.cr3', self::CR3);
        Queue::fake();

        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travel(2)->hours();
        $this->artisan('ftdsk:sweep-uploads')->assertSuccessful();

        Queue::assertPushed(VerifyRawFile::class, fn (VerifyRawFile $job) => $job->rawId === $raw->id);
    }

    private function started(string $name, int $bytes): RawFile
    {
        return $this->app->make(RawTransitions::class)->startUpload($this->album, $name, $bytes, now()->addHour());
    }

    private function uploaded(string $name, string $contents): RawFile
    {
        $raw = $this->started($name, strlen($contents));
        $this->originals->putContents($raw->original_key, $contents);

        return $this->app->make(RawTransitions::class)->confirmUpload($raw);
    }

    private function verify(RawFile $raw): VerifyRawFile
    {
        $job = (new VerifyRawFile($raw->id))->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        return $job;
    }
}
