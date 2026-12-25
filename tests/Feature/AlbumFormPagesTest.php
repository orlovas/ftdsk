<?php

namespace Tests\Feature;

use App\Enums\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    /** Puslapiai, kurie jau perkelti į bendrą išdėstymą. */
    private const array PAGES = ['access', 'guests', 'cover', 'details', 'delete'];

    private const array ALL = ['access', 'guests', 'cover', 'order', 'details', 'raw', 'trash', 'delete'];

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
                ->assertSeeInOrder(array_map(fn (string $other) => 'class="album__section" href="'.$this->address($other).'"', self::ALL), false);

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
