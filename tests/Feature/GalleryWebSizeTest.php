<?php

namespace Tests\Feature;

use App\Http\GuestLocale;
use App\Jobs\BackfillPreview;
use App\Models\Photo;
use App\Models\Preview;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * D-283, D-133: svečias nuotraukos puslapyje renkasi originalą arba web size. Teisė ta pati kaip originalui; nuotraukai
 * be „web“ (apdorotai prieš D-283) nuorodos nėra, o ftdsk:backfill-previews stato jos papildymą į atskirą eilę.
 */
class GalleryWebSizeTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->album->forceFill(['access_mode' => 'open'])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_guest_chooses_the_original_or_the_web_size(): void
    {
        $photo = $this->withWeb($this->ready('a.jpg'));
        $webUrl = route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]);

        $this->asNewBrowser()->get($this->photoUrlOf($photo))
            ->assertOk()
            ->assertSeeInOrder(['id="photo-save"', 'Spausdinimui', 'href="'.$webUrl.'"', 'Telefonui ir socialiniams tinklams'], false);

        $this->asNewBrowser()->get($webUrl)
            ->assertRedirect(app(PreviewStore::class)->url($photo->variantKey('web')))
            ->assertHeader('X-Robots-Tag', 'noindex');

        // Nematoma nuotrauka (pažymėta deleted_at) – 404, nors „web“ eilutė yra.
        $photo->forceFill(['deleted_at' => now()])->save();
        $this->asNewBrowser()->get($webUrl)->assertNotFound();
    }

    public function test_a_photo_without_the_web_size_has_no_link_and_the_address_answers_not_found(): void
    {
        $photo = $this->ready('a.jpg');

        $this->asNewBrowser()->get($this->photoUrlOf($photo))->assertOk()->assertSee('id="photo-save"', false)->assertDontSee('Telefonui ir socialiniams tinklams');
        $this->asNewBrowser()->get(route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]))
            ->assertNotFound();
    }

    public function test_a_view_only_guest_gets_neither_download(): void
    {
        $photo = $this->withWeb($this->ready('a.jpg'));
        $this->album->forceFill([
            'access_mode' => 'temporary',
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();

        $this->post($this->urlOf($this->album), ['password' => 'laikinas'])->assertRedirect($this->urlOf($this->album));
        $this->get($this->photoUrlOf($photo))->assertOk()->assertDontSee('Telefonui ir socialiniams tinklams')
            ->assertDontSee('Spausdinimui')->assertDontSee('Atsisiųsti:')->assertDontSee('originalas')->assertDontSee('2048 px')->assertDontSee('viewer__note', false);
        $this->get(route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]))->assertForbidden();
    }

    public function test_each_size_shows_its_weight_in_the_language_of_the_guest(): void
    {
        config(['ftdsk.processing.variants.web.size' => 1920]);
        $photo = $this->withWeb($this->ready('a.jpg'), 943_718);
        $photo->forceFill(['bytes' => 13_002_342])->save();

        foreach ([
            'lt' => ['Atsisiųsti:', 'Spausdinimui', 'originalas · 12,4 MB', 'Telefonui ir socialiniams tinklams', '1920 px · 921,6 KB'],
            'en' => ['Download:', 'For printing', 'original · 12.4 MB', 'For phone and social media', '1920 px · 921.6 KB'],
        ] as $locale => $texts) {
            $this->withCookie(GuestLocale::cookieName(), $locale)->get($this->photoUrlOf($photo))->assertOk()->assertSeeInOrder($texts);
        }
    }

    public function test_without_a_known_weight_the_note_has_neither_the_weight_nor_the_separator(): void
    {
        $photo = $this->ready('a.jpg');
        $photo->forceFill(['bytes' => null])->save();

        $this->asNewBrowser()->get($this->photoUrlOf($photo))->assertOk()
            ->assertSee('<span class="viewer__note">originalas</span>', false);
    }

    public function test_the_weights_cost_no_extra_queries(): void
    {
        $photo = $this->withWeb($this->ready('a.jpg'));
        $this->withWeb($this->ready('b.jpg'));

        DB::enableQueryLog();
        $this->get($this->photoUrlOf($photo))->assertOk();

        // Paskyra, albumas, nuotraukos, peržiūros: svoriai imami iš to, kas jau užkrauta.
        $this->assertCount(4, DB::getQueryLog());
    }

    public function test_the_backfill_queues_only_ready_photos_without_the_variant(): void
    {
        Queue::fake();
        $without = $this->ready('a.jpg');
        $this->withWeb($this->ready('b.jpg'));

        $this->artisan('ftdsk:backfill-previews')->expectsOutput('queued: 1')->assertSuccessful();
        $this->artisan('ftdsk:backfill-previews nera')->assertFailed();

        Queue::assertPushedOn('backfill', BackfillPreview::class, fn (BackfillPreview $job): bool => $job->photoId === $without->id && $job->variant === 'web');
        Queue::assertPushed(BackfillPreview::class, 1);
    }

    private function withWeb(Photo $photo, int $bytes = 12): Photo
    {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5($photo->id.'web'), 0, 16), 'jpg');
        $preview->bytes = $bytes;
        $preview->save();

        return $photo->load('previews');
    }
}
