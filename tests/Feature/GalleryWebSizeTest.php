<?php

namespace Tests\Feature;

use App\Jobs\BackfillPreview;
use App\Models\Photo;
use App\Models\Preview;
use App\Storage\PreviewStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSeeInOrder(['id="photo-save"', 'Originalas', 'href="'.$webUrl.'"', 'Web size'], false);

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

        $this->asNewBrowser()->get($this->photoUrlOf($photo))->assertOk()->assertSee('id="photo-save"', false)->assertDontSee('Web size');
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
        $this->get($this->photoUrlOf($photo))->assertOk()->assertDontSee('Web size');
        $this->get(route('gallery.photo.web', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'photo' => $photo->id]))->assertForbidden();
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

    private function withWeb(Photo $photo): Photo
    {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5($photo->id.'web'), 0, 16), 'jpg');
        $preview->bytes = 12;
        $preview->save();

        return $photo->load('previews');
    }
}
