<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Models\Photo;
use App\Models\Preview;
use App\Models\ZipPart;
use App\Storage\PreviewStore;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * ZIP puslapio vaizdas (maketas 2026-12-22): kas jame rodoma. Teisės ir nukreipimai – ZipDownloadTest.
 */
class ZipPageTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_the_one_black_button_belongs_to_the_first_ready_part(): void
    {
        config(['ftdsk.zip.max_files' => 1]);
        $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        $this->uploaded('c.jpg');
        [$first, $second, $third] = $this->parts();

        $this->assertSame([], $this->blackButtons());

        app(ZipPartBuilder::class)->build($second);
        app(ZipPartBuilder::class)->build($third);
        $this->assertSame([$this->partUrl($second)], $this->blackButtons());

        app(ZipPartBuilder::class)->build($first);
        $this->assertSame([$this->partUrl($first)], $this->blackButtons());
        $this->page()
            ->assertSee('data-part="'.$first->id.'"', false)
            ->assertSee('data-part="'.$third->id.'"', false)
            ->assertSee('href="'.$this->partUrl($third).'"', false);
    }

    public function test_both_size_pages_show_the_count_and_the_total_weight_of_each_size(): void
    {
        // Megabaitai: archyvo antraštės suapvalinto skaičiaus nekeičia.
        $this->withWebSize($this->uploaded('a.jpg', 3 * 1024 * 1024), 512 * 1024);
        $this->withWebSize($this->uploaded('b.jpg', 3 * 512 * 1024), 1024 * 1024);
        $this->parts();

        foreach (['', '?size=web'] as $query) {
            $this->page($query)
                ->assertSeeText(trans_choice('ftdsk.gallery.count', 2, ['count' => '2']))
                ->assertSeeText('4,5 MB')
                ->assertSeeText('1,5 MB')
                ->assertSeeText(__('ftdsk.gallery.zip.note_original'))
                ->assertSeeText(__('ftdsk.gallery.zip.note_web', ['size' => config('ftdsk.processing.variants.web.size')]));
        }
    }

    public function test_a_round_weight_has_no_trailing_zero(): void
    {
        $this->uploaded('a.jpg', 2 * 1024 * 1024);
        $this->parts();

        foreach (['lt' => '2,0', 'en' => '2.0'] as $locale => $padded) {
            $this->withCookie(GuestLocale::cookieName(), $locale);
            $this->page()->assertSeeText('2 MB')->assertDontSeeText($padded);
        }
    }

    public function test_without_a_web_size_there_is_no_size_choice(): void
    {
        $this->uploaded('a.jpg');
        $this->parts();

        $this->page()
            ->assertDontSee('gallery__sizes', false)
            ->assertDontSeeText(__('ftdsk.gallery.zip.note_original'))
            ->assertSeeText(__('ftdsk.gallery.zip.phone_hint'))
            ->assertSeeText(__('ftdsk.gallery.zip.single'));
    }

    public function test_an_empty_gallery_shows_only_the_way_back_and_the_title(): void
    {
        $this->page()
            ->assertSeeInOrder([__('ftdsk.gallery.back'), 'Vestuvės', __('ftdsk.gallery.empty')])
            ->assertDontSeeText(trans_choice('ftdsk.gallery.count', 0, ['count' => '0']))
            ->assertDontSeeText(__('ftdsk.gallery.zip.phone_hint'))
            ->assertDontSee('gallery__sizes', false)
            ->assertDontSee('data-part', false)
            ->assertSee('name="locale"', false);
    }

    public function test_the_hooks_of_the_script_are_hidden_without_it(): void
    {
        $this->withWebSize($this->uploaded('a.jpg'), 1024);
        app(ZipPartBuilder::class)->build($this->parts()[0]);
        $plain = route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);

        // Kopijuojamas puslapis be ?size, net kai rodomas web dydis.
        $this->page('?size=web')
            ->assertSee('id="zip-copy" data-url="'.$plain.'"', false)
            ->assertSee('src="'.asset('js/zip.js').'"', false);
        foreach (['id="zip-parts" data-download="'.__('ftdsk.gallery.zip.download').'" data-again="'.__('ftdsk.gallery.zip.again').'"',
            'data-copied="'.__('ftdsk.gallery.zip.copied').'"', 'id="zip-copied" role="status"'] as $hook) {
            $this->page()->assertSee($hook, false);
        }
        $html = (string) $this->page()->getContent();
        $this->assertMatchesRegularExpression('/id="zip-copy"[^>]* hidden>/', $html);
        $this->assertMatchesRegularExpression('/<span[^>]* data-started hidden>/', $html);
    }

    public function test_the_web_address_without_the_web_size_links_the_original_parts(): void
    {
        $this->uploaded('a.jpg');
        [$part] = $this->parts();
        app(ZipPartBuilder::class)->build($part);

        $this->page('?size=web')->assertSee('href="'.$this->partUrl($part).'"', false);
    }

    private function page(string $query = ''): TestResponse
    {
        return $this->get(route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]).$query)->assertOk();
    }

    private function partUrl(ZipPart $part): string
    {
        return route('gallery.zip.download', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'part' => $part->id]);
    }

    /** @return list<string> juodų mygtukų adresai */
    private function blackButtons(): array
    {
        preg_match_all('/<a class="button[^"]*" href="([^"]+)"/', (string) $this->page()->getContent(), $found);

        return $found[1];
    }

    /** @return list<ZipPart> */
    private function parts(): array
    {
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();

        return array_values(app(ZipReconciler::class)->reconcile($this->album->refresh())->all());
    }

    private function withWebSize(Photo $photo, int $bytes): void
    {
        $contents = random_bytes($bytes);
        $key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(hash('sha256', $contents), 0, 16), 'jpg');
        app(PreviewStore::class)->put($key, $contents, 'image/jpeg');

        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = $key;
        $preview->bytes = $bytes;
        $preview->save();
    }
}
