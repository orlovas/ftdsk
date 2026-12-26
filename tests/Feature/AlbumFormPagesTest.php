<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Services\RawTransitions;
use App\Support\DisplayTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Albumo nustatymų puslapiai (layouts/album-form): bendra antraštė ir visi nustatymai šone.
 */
class AlbumFormPagesTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private const array PAGES = ['access', 'guests', 'cover', 'order', 'details', 'raw', 'trash', 'delete'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->account->forceFill(['plan' => Plan::Plus])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_every_page_links_to_all_the_others_and_marks_itself(): void
    {
        $this->ready('a.jpg');

        foreach (self::PAGES as $page) {
            $response = $this->screen($page)->assertOk()
                ->assertSee('<h1 class="album__title display-font">'.$this->album->title.'</h1>', false)
                ->assertSeeInOrder(array_map(fn (string $other) => 'class="album__section" href="'.$this->address($other).'"', self::PAGES), false);

            preg_match_all('/href="([^"]+)"\s+aria-current="page"/', $this->nav((string) $response->getContent()), $current);
            $this->assertSame([$this->address($page)], $current[1]);
        }
    }

    public function test_the_header_says_the_same_as_the_album_screen(): void
    {
        $this->ready('a.jpg');
        $this->album->forceFill(['shot_on' => '2026-09-12'])->save();
        $line = '2026-09-12 · '.__('ftdsk.share.state.published');

        foreach (self::PAGES as $page) {
            $this->screen($page)->assertSeeText($line);
        }

        $this->screen('photos')->assertSeeText(__('ftdsk.share.state.published'));

        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->screen('details')->assertSeeText('2026-09-12 · '.__('ftdsk.blocked.label').'.')->assertDontSeeText($line);
    }

    /** Kitaip atmetus slaptažodį atrodytų, kad galerija jau uždaryta. */
    public function test_after_a_refused_access_mode_the_saved_one_is_visible(): void
    {
        $saved = __('ftdsk.access.current', ['mode' => $this->album->refresh()->access_mode?->label()]);
        $this->screen('access')->assertSee('<p class="visually-hidden">'.$saved, false);

        $this->asDevice($this->ownerDevice)->from($this->address('access'))->followingRedirects()
            ->post(route('app.albums.access.update', ['album' => $this->album->id]), ['mode' => 'password', 'password' => ''])
            ->assertSee(__('ftdsk.access.password'))->assertSee('<p class="">'.$saved, false);
    }

    public function test_deleted_photos_keep_their_shape_and_are_named(): void
    {
        $photo = $this->ready('Ceremonija/IMG_7.jpg', 4000, 6000);
        $this->transitions->delete($this->album, [$photo->id]);

        // Be proporcijos .grid__item susispaustų iki juostelės.
        $this->screen('trash')->assertOk()
            ->assertSeeInOrder(['style="--ratio: 0.6667', 'grid__ratio', 'value="'.$photo->id.'"', '>IMG_7.jpg</span>'], false);
    }

    public function test_deleted_photos_with_the_same_file_name_differ_and_show_the_whole_term(): void
    {
        $photos = [$this->ready('Ceremonija/IMG_7.jpg'), $this->ready('Vakaras/IMG_7.jpg')];
        $this->transitions->delete($this->album, array_column($photos, 'id'));
        // Ištrinta dar apdorojama: matmenų nėra.
        $photos[0]->refresh()->forceFill(['height' => null, 'width' => null])->save();
        $until = __('ftdsk.albums.trash.until_short', ['date' => DisplayTime::trashUntil($photos[1]->refresh()->deleted_at)]);

        $this->screen('trash')->assertOk()
            ->assertSee('>Ceremonija</span>', false)->assertSee('>Vakaras</span>', false)
            ->assertSee('>'.$until.'</span>', false)
            ->assertSee('style="--ratio: 1"', false);
    }

    public function test_the_order_page_marks_the_mode_and_opens_the_photos_only_when_they_are_needed(): void
    {
        $this->ready('a.jpg');
        $page = fn (): string => (string) preg_replace('/\s+/', ' ', (string) $this->screen('order')->assertOk()->getContent());

        $this->album->forceFill(['sort_mode' => 'name'])->save();
        $this->assertStringContainsString('value="name" checked', $page());
        $this->assertStringNotContainsString('<details open>', $page());

        $this->asDevice($this->ownerDevice)->from($this->address('order'))->followingRedirects()
            ->post(route('app.albums.order.photos', ['album' => $this->album->id]), ['to' => 'start'])
            ->assertSee('<details open>', false);

        $this->album->forceFill(['sort_mode' => 'manual'])->save();
        $this->assertStringContainsString('value="manual" checked', $page());
        $this->assertStringContainsString('<details open>', $page());
    }

    public function test_no_page_has_two_black_buttons(): void
    {
        $this->ready('a.jpg');
        $black = fn (string $page): int => (int) preg_match_all('/class="button(?! button--)[ "]/', (string) $this->screen($page)->assertOk()->getContent());

        foreach (self::PAGES as $page) {
            $this->assertLessThanOrEqual(1, $black($page), $page);
        }
    }

    #[TestWith([0, 0])]
    #[TestWith([1, 1])]
    #[TestWith([50_000, 50])]
    #[TestWith([150_000, 100])]
    public function test_the_raw_meter_shows_how_full_it_is(int $used, int $percent): void
    {
        config(['ftdsk.raw.quota_bytes' => 100_000]);
        if ($used > 0) {
            $this->app->make(RawTransitions::class)->startUpload($this->album, 'a.cr3', $used, now()->addHour());
        }

        $this->screen('raw')->assertOk()->assertSee('style="width: '.$percent.'%"', false);
    }

    public function test_raw_is_offered_only_to_those_who_can_open_it(): void
    {
        $this->account->forceFill(['plan' => Plan::Free])->save();

        $this->screen('details')->assertOk()->assertDontSee($this->address('raw'), false);
    }

    /** @return TestResponse<Response> */
    private function screen(string $page): TestResponse
    {
        return $this->asDevice($this->ownerDevice)->get($this->address($page));
    }

    private function address(string $page): string
    {
        return route('app.albums.'.$page, ['album' => $this->album->id]);
    }

    private function nav(string $html): string
    {
        $from = (int) strpos($html, '<nav class="album__sections"');

        return substr($html, $from, (int) strpos($html, '</nav>', $from) - $from);
    }
}
