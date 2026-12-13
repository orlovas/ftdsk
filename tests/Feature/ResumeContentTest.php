<?php

namespace Tests\Feature;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Album;
use App\Models\Photo;
use App\Models\RawFile;
use App\Services\AlbumCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * S1b: saugykla atsakė 412 (objektas jau yra). Failas laikomas įkeltu tik jei objekto turinys sutampa su tuo,
 * kurį naršyklė kėlė: kitoks to paties vardo ir dydžio failas negali būti parodytas kaip įkeltas.
 */
class ResumeContentTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST = 'pirmas failas';

    private const OTHER = 'antras failas';

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn(Plan::Plus);
        $this->album = app(AlbumCreator::class)->createDraft($this->accountOf($this->device), 'Vestuvės');
    }

    public function test_the_same_content_is_accepted(): void
    {
        $photo = $this->interrupted(self::FIRST);

        $this->confirm($photo, self::FIRST)->assertOk()->assertJsonPath('stored', true)->assertJsonMissingPath('different');

        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
    }

    public function test_another_content_is_not_counted_and_is_uploaded_under_a_new_key(): void
    {
        $this->assertSame(strlen(self::FIRST), strlen(self::OTHER));
        $photo = $this->interrupted(self::FIRST);

        $this->confirm($photo, self::OTHER)
            ->assertOk()
            ->assertJsonPath('stored', false)
            ->assertJsonPath('different', true)
            ->assertJsonPath('retry', true);

        $this->assertSame(PhotoStatus::Failed, $photo->refresh()->status);
        $this->assertNull($photo->deleted_at);
        $this->assertSame(self::FIRST, $this->originals->contents[$photo->original_key]);

        $next = $this->open(self::OTHER);
        $this->assertNotSame($photo->id, $next->id);
        $this->assertNotSame($photo->original_key, $next->original_key);

        $this->originals->putContents($next->original_key, self::OTHER);
        $this->confirm($next, null)->assertOk()->assertJsonPath('stored', true);

        // Kaip bet kuris to paties vardo pakeitimas: senoji eilutė pažymima, objektas lieka.
        $this->assertNotNull($photo->refresh()->deleted_at);
        $this->assertSame(self::FIRST, $this->originals->contents[$photo->original_key]);
    }

    public function test_an_already_accepted_photo_is_left_alone(): void
    {
        $photo = $this->interrupted(self::FIRST);
        $this->confirm($photo, null)->assertOk();

        $this->confirm($photo, self::OTHER)
            ->assertOk()
            ->assertJsonPath('stored', false)
            ->assertJsonPath('different', true)
            ->assertJsonPath('retry', false);

        $this->assertSame(PhotoStatus::Processing, $photo->refresh()->status);
        $this->assertNull($photo->deleted_at);
    }

    public function test_a_cut_off_read_changes_nothing(): void
    {
        $photo = $this->interrupted(self::FIRST);
        // Saugykla sako vieną dydį, o perskaitoma mažiau.
        $this->originals->objects[$photo->original_key] = strlen(self::FIRST) + 1;

        $this->confirm($photo, self::OTHER)->assertStatus(503);

        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);
    }

    public function test_a_malformed_checksum_is_refused(): void
    {
        $photo = $this->interrupted(self::FIRST);

        $this->asDevice($this->device)
            ->postJson(route('app.albums.photos.uploaded', ['album' => $this->album->id, 'photo' => $photo->id]), ['sha256' => 'abc'])
            ->assertUnprocessable();

        $this->assertSame(PhotoStatus::Uploading, $photo->refresh()->status);
    }

    public function test_a_raw_file_with_another_content_is_reported_and_the_first_one_is_kept(): void
    {
        $raw = $this->interruptedRaw(self::FIRST);

        $this->confirmRaw($raw, self::OTHER)->assertOk()->assertExactJson(['status' => 'different']);

        $this->assertNotNull($raw->refresh()->uploaded_at);
        $this->assertNull($raw->deleted_at);
        $this->assertSame(self::FIRST, $this->originals->contents[$raw->original_key]);
    }

    public function test_a_raw_file_with_the_same_content_is_ready(): void
    {
        $raw = $this->interruptedRaw(self::FIRST);

        $this->confirmRaw($raw, self::FIRST)->assertOk()->assertExactJson(['status' => 'ready']);
    }

    /** Failas nukeliavo į saugyklą, bet naršyklė to nepatvirtino. */
    private function interrupted(string $contents): Photo
    {
        $photo = $this->open($contents);
        $this->originals->putContents($photo->original_key, $contents);

        return $photo;
    }

    private function open(string $contents): Photo
    {
        $files = [['name' => 'IMG_1.jpg', 'size' => strlen($contents)]];
        $response = $this->asDevice($this->device)
            ->postJson(route('app.albums.uploads.open', ['album' => $this->album->id]), ['files' => $files])
            ->assertOk();

        return Photo::query()->findOrFail($response->json('files.0.photo'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function confirm(Photo $photo, ?string $local): TestResponse
    {
        return $this->asDevice($this->device)->postJson(
            route('app.albums.photos.uploaded', ['album' => $this->album->id, 'photo' => $photo->id]),
            $local === null ? [] : ['sha256' => hash('sha256', $local)],
        );
    }

    private function interruptedRaw(string $contents): RawFile
    {
        $response = $this->asDevice($this->device)
            ->postJson(route('app.albums.raw.open', $this->album), ['files' => [['name' => 'IMG_1.CR3', 'size' => strlen($contents)]]])
            ->assertOk();

        $raw = RawFile::query()->findOrFail($response->json('files.0.raw'));
        $this->originals->putContents($raw->original_key, $contents);

        return $raw;
    }

    /**
     * @return TestResponse<Response>
     */
    private function confirmRaw(RawFile $raw, string $local): TestResponse
    {
        return $this->asDevice($this->device)->postJson(
            route('app.albums.raw.uploaded', ['album' => $this->album->id, 'raw' => $raw->id]),
            ['sha256' => hash('sha256', $local)],
        );
    }
}
