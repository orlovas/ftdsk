<?php

namespace Tests\Feature;

use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Viršelio kadras svečio puslapyje (etapas 6.2).
 */
class GalleryCoverFrameTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const PHONE = 'screen and (max-width: 743.98px) and (orientation: portrait)';

    private Photo $wide;

    private Photo $tall;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->wide = $this->ready('a.jpg', 6000, 4000);
        $this->tall = $this->ready('b.jpg', 4000, 6000);
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function cover(array $columns = []): string
    {
        $this->album->forceFill($columns)->save();
        $page = (string) $this->get($this->urlOf($this->album))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<header class="cover.*?</header>#s', $page, $found));

        return $found[0];
    }

    private function source(Photo $photo): string
    {
        return '<source media="'.self::PHONE.'" srcset="'.url('_previews/'.$this->keyOf($photo, 'view')).'" width="'.$photo->width.'" height="'.$photo->height.'">';
    }

    public function test_the_phone_photo_and_the_phone_styles_start_at_the_same_screen(): void
    {
        $this->assertStringContainsString('@media '.self::PHONE.' {', (string) file_get_contents(public_path('css/ftdsk.css')));
    }

    public function test_the_frame_does_not_change_the_link_preview_picture(): void
    {
        $this->cover(['cover_photo_id' => $this->wide->id]);
        $before = $this->previewTags();

        $this->cover(['cover_photo_id' => $this->wide->id, 'cover_phone_photo_id' => $this->tall->id,
            'cover_phone_frame' => ['mode' => 'fill', 'x' => 0.2, 'y' => 0.25, 'zoom' => 1.5],
            'cover_desktop_frame' => ['x' => 0.2, 'y' => 0.25, 'zoom' => 2]]);

        $this->assertSame($before, $this->previewTags());
    }

    /**
     * @return list<string>
     */
    private function previewTags(): array
    {
        preg_match_all('#<meta property="og:[^>]*>#', (string) $this->get($this->urlOf($this->album))->getContent(), $tags);
        $this->assertNotEmpty($tags[0]);

        return $tags[0];
    }

    public function test_without_a_choice_the_markup_is_as_before(): void
    {
        $cover = $this->cover();

        $this->assertMatchesRegularExpression('#^<header class="cover cover--whole" data-cover-id="'.$this->wide->id.'"\s+style="background-color: \#807a4e"\s*>#', $cover);
        $this->assertStringNotContainsString('<picture>', $cover);
        $this->assertStringContainsString('cover__down', $cover);
    }

    public function test_the_frames_become_css_variables_for_each_screen(): void
    {
        $cover = $this->cover([
            'cover_photo_id' => $this->wide->id,
            'cover_desktop_frame' => ['x' => 0.25, 'y' => 0.1235, 'zoom' => 1.5],
            'cover_phone_frame' => ['mode' => 'fill', 'x' => 1, 'y' => 0, 'zoom' => 2],
        ]);

        $this->assertStringContainsString('style="background-color: #807a4e; --cover-x: 25%; --cover-y: 12.35%; --cover-zoom: 1.5; --cover-phone-x: 100%; --cover-phone-y: 0%; --cover-phone-zoom: 2"', $cover);
        // Plati nuotrauka per visą telefono ekraną: nuorodos žemyn, kaip aukštos, nėra.
        $this->assertStringStartsWith('<header class="cover cover--fill"', $cover);
        $this->assertStringNotContainsString('cover__down', $cover);
    }

    public function test_the_whole_photo_mode_shows_a_tall_photo_whole_with_the_link(): void
    {
        $cover = $this->cover(['cover_photo_id' => $this->tall->id, 'cover_phone_frame' => ['mode' => 'whole']]);

        $this->assertStringStartsWith('<header class="cover cover--whole"', $cover);
        $this->assertStringContainsString('cover__down', $cover);
        $this->assertStringNotContainsString('--cover-phone', $cover);
    }

    public function test_a_separate_phone_photo_is_loaded_only_by_the_phone_and_decides_the_phone_view(): void
    {
        $cover = $this->cover(['cover_photo_id' => $this->wide->id, 'cover_phone_photo_id' => $this->tall->id]);

        $this->assertStringStartsWith('<header class="cover cover--fill" data-cover-id="'.$this->wide->id.'"', $cover);
        $this->assertStringContainsString($this->source($this->tall), $cover);
        $this->assertStringContainsString('<img class="cover__image" src="'.url('_previews/'.$this->keyOf($this->wide, 'view')).'"', $cover);
        $this->assertStringNotContainsString('cover__down', $cover);
    }

    public function test_a_frame_is_not_put_on_a_photo_it_was_not_made_for(): void
    {
        $frame = ['x' => 0.1, 'y' => 0.2, 'zoom' => 1.2];
        $hidden = $this->ready('c.jpg');
        $columns = ['cover_photo_id' => $hidden->id, 'cover_desktop_frame' => $frame, 'cover_phone_frame' => ['mode' => 'fill'] + $frame];
        $this->transitions->delete($this->album, [$hidden->id]);

        // Pasirinktoji dingo – rodoma pirmoji, be jos kadrų.
        $cover = $this->cover($columns);
        $this->assertStringNotContainsString('--cover', $cover);
        $this->assertStringStartsWith('<header class="cover cover--whole"', $cover);

        // Dingo telefono nuotrauka: telefonas rodo viršelį, jos kadro nededa, o kompiuterio lieka.
        $cover = $this->cover(['cover_photo_id' => $this->wide->id, 'cover_phone_photo_id' => $hidden->id]);
        $this->assertStringNotContainsString('<picture>', $cover);
        $this->assertStringNotContainsString('--cover-phone', $cover);
        $this->assertStringContainsString('--cover-x: 10%', $cover);
        $this->assertStringNotContainsString($hidden->id, $cover);
    }

    public function test_the_phone_frame_of_a_separate_photo_stays_when_the_desktop_cover_is_gone(): void
    {
        $hidden = $this->ready('c.jpg');
        $this->transitions->delete($this->album, [$hidden->id]);

        $cover = $this->cover(['cover_photo_id' => $hidden->id, 'cover_phone_photo_id' => $this->tall->id, 'cover_phone_frame' => ['mode' => 'fill', 'x' => 0.5, 'y' => 0.3, 'zoom' => 1]]);

        $this->assertStringContainsString('--cover-phone-y: 30%', $cover);
        $this->assertStringContainsString($this->source($this->tall), $cover);
    }

    public function test_a_password_page_shows_none_of_it(): void
    {
        $this->album->forceFill(['access_mode' => 'password', 'password_hash' => bcrypt('slaptas'), 'cover_phone_photo_id' => $this->tall->id])->save();

        $this->get($this->urlOf($this->album))->assertOk()->assertDontSee($this->keyOf($this->tall, 'view'), false)->assertDontSee('<header class="cover', false);
    }
}
