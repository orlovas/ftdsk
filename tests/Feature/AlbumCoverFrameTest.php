<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\Photo;
use App\Services\ExportManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viršelio kadras (etapas 6.1): atskira nuotrauka telefonui ir kadrai. Kadras priklauso konkrečiai nuotraukai, todėl
 * pakeitus nuotrauką nunyksta, o įkėlus to paties vardo failą lieka.
 */
class AlbumCoverFrameTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const FRAME = ['x' => 0.25, 'y' => 0.5, 'zoom' => 1.5];

    private Photo $first;

    private Photo $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->first = $this->ready('a.jpg');
        $this->second = $this->ready('b.jpg');
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function choose(array $fields): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->post(route('app.albums.cover', ['album' => $this->album->id]), $fields);
    }

    /**
     * @return array{string|null, string|null, array<string, mixed>|null, array<string, mixed>|null}
     */
    private function saved(): array
    {
        $album = Album::query()->findOrFail($this->album->id);

        return [$album->cover_photo_id, $album->cover_phone_photo_id, $album->cover_phone_frame, $album->cover_desktop_frame];
    }

    private function everything(): void
    {
        $this->choose([
            'photo' => $this->first->id,
            'phone_photo' => $this->second->id,
            'phone_frame' => ['mode' => 'fill'] + self::FRAME,
            'desktop_frame' => self::FRAME,
        ])->assertSessionHasNoErrors();
    }

    public function test_the_phone_photo_and_both_frames_are_saved_rounded(): void
    {
        $this->choose([
            'photo' => $this->first->id,
            'phone_photo' => $this->second->id,
            'phone_frame' => ['mode' => 'fill', 'x' => '0.123456', 'y' => '1', 'zoom' => '2'],
            'desktop_frame' => ['x' => '0', 'y' => '0.99999', 'zoom' => '1'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals(
            [$this->first->id, $this->second->id, ['mode' => 'fill', 'x' => 0.1235, 'y' => 1, 'zoom' => 2], ['x' => 0, 'y' => 1, 'zoom' => 1]],
            $this->saved(),
        );
    }

    public function test_the_whole_photo_mode_keeps_no_numbers_and_the_same_phone_photo_is_no_choice(): void
    {
        // Forma be JS siunčia ir tuščius skaičių laukus.
        $this->choose(['photo' => $this->first->id, 'phone_photo' => $this->first->id, 'phone_frame' => ['mode' => 'whole', 'x' => '', 'y' => '', 'zoom' => '']])
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->first->id, null, ['mode' => 'whole'], null], $this->saved());
    }

    public function test_values_outside_the_limits_are_refused(): void
    {
        foreach ([
            ['desktop_frame' => ['x' => 1.01, 'y' => 0, 'zoom' => 1]],
            ['desktop_frame' => ['x' => 0, 'y' => -0.1, 'zoom' => 1]],
            ['desktop_frame' => ['x' => 0, 'y' => 0, 'zoom' => 2.01]],
            ['desktop_frame' => ['x' => 0, 'y' => 0]],
            ['desktop_frame' => 'center'],
            ['desktop_frame' => []],
            ['phone_frame' => []],
            ['phone_frame' => ['mode' => 'fill']],
            ['phone_frame' => ['mode' => 'stretch']],
            ['phone_frame' => ['x' => 0, 'y' => 0, 'zoom' => 1]],
            ['phone_photo' => $this->album->id],
        ] as $fields) {
            $this->choose(['photo' => $this->first->id] + $fields)->assertSessionHasErrors();
        }

        $this->assertSame([null, null, null, null], $this->saved());
    }

    public function test_a_new_cover_drops_the_frames_of_the_old_one_but_not_of_a_separate_phone_photo(): void
    {
        $this->everything();
        $third = $this->ready('c.jpg');

        // Albumo ekranas siunčia tik „photo“.
        $this->choose(['photo' => $third->id]);

        $this->assertEquals([$third->id, $this->second->id, ['mode' => 'fill'] + self::FRAME, null], $this->saved());
    }

    public function test_without_a_phone_photo_a_new_cover_drops_both_frames_and_the_same_one_keeps_them(): void
    {
        $this->choose(['photo' => $this->first->id, 'phone_frame' => ['mode' => 'whole'], 'desktop_frame' => self::FRAME]);

        $this->choose(['photo' => $this->first->id]);
        $this->assertEquals([$this->first->id, null, ['mode' => 'whole'], self::FRAME], $this->saved());

        $this->choose(['photo' => '']);
        $this->assertSame([null, null, null, null], $this->saved());
    }

    public function test_choosing_the_phone_photo_as_the_cover_keeps_what_the_phone_shows(): void
    {
        $this->everything();

        $this->choose(['photo' => $this->second->id]);

        $this->assertEquals([$this->second->id, null, ['mode' => 'fill'] + self::FRAME, null], $this->saved());
    }

    public function test_returning_to_the_first_photo_keeps_a_separate_phone_choice(): void
    {
        $this->everything();

        $this->choose(['photo' => '']);

        $this->assertEquals([null, $this->second->id, ['mode' => 'fill'] + self::FRAME, null], $this->saved());
    }

    public function test_empty_fields_reset_the_phone_photo_and_the_frames_and_keep_the_cover(): void
    {
        $this->everything();

        $this->choose(['photo' => $this->first->id, 'phone_photo' => '', 'phone_frame' => '', 'desktop_frame' => '']);

        $this->assertSame([$this->first->id, null, null, null], $this->saved());
    }

    public function test_another_phone_photo_does_not_inherit_the_frame(): void
    {
        $this->everything();
        $third = $this->ready('c.jpg');

        $this->choose(['photo' => $this->first->id, 'phone_photo' => $third->id]);

        $this->assertEquals([$this->first->id, $third->id, null, self::FRAME], $this->saved());
    }

    public function test_a_new_file_with_the_same_name_takes_over_the_phone_choice_and_keeps_the_frames(): void
    {
        $this->everything();

        $newer = $this->processed($this->accepted('b.jpg'));

        $this->assertEquals([$this->first->id, $newer->id, ['mode' => 'fill'] + self::FRAME, self::FRAME], $this->saved());
    }

    public function test_the_export_lists_the_phone_choice_and_the_frames_next_to_the_cover(): void
    {
        $this->everything();
        $path = tempnam(sys_get_temp_dir(), 'ftdsk-export-');
        $file = fopen($path, 'w+');
        app(ExportManifest::class)->write($this->account->fresh(), $file);
        fclose($file);
        $album = json_decode((string) file_get_contents($path), true)['albums'][0];
        unlink($path);

        $this->assertSame($this->first->id, $album['cover']);
        $this->assertSame($this->second->id, $album['cover_phone']);
        $this->assertEquals(['mode' => 'fill'] + self::FRAME, $album['cover_phone_frame']);
        $this->assertEquals(self::FRAME, $album['cover_desktop_frame']);
    }
}
