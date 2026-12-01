<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\ZipPartState;
use App\Models\ZipPart;
use App\Zip\ZipPartBuilder;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * B-02, PR 5 (5e): svečio ZIP puslapis ir dalių atsisiuntimas.
 */
class ZipDownloadTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        config(['ftdsk.zip.max_files' => 1]);
        $this->uploaded('a.jpg');
        $this->uploaded('b.jpg');
        $this->travel((int) config('ftdsk.publication.quiet_minutes'))->minutes();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_the_page_waits_and_refreshes_until_every_part_is_built(): void
    {
        $this->get($this->urlOf($this->album))->assertSee('href="'.$this->zipUrl().'"', false);

        // Eilučių dar nėra: dalių skaičius vis tiek žinomas.
        $this->get($this->zipUrl())->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertSee('http-equiv="refresh" content="30"', false)
            ->assertSeeInOrder(['1 dalis iš 2', 'Ruošiama', '2 dalis iš 2', 'Ruošiama'])
            ->assertDontSee($this->zipUrl().'/', false);

        [$first, $second] = $this->parts();
        app(ZipPartBuilder::class)->build($first);

        $this->get($this->zipUrl())
            ->assertSee('href="'.$this->partUrl($first).'"', false)
            ->assertDontSee($this->partUrl($second), false)
            ->assertSee('http-equiv="refresh"', false);

        app(ZipPartBuilder::class)->build($second);

        $this->get($this->zipUrl())
            ->assertSee('href="'.$this->partUrl($second).'"', false)
            ->assertDontSee('http-equiv="refresh"', false)
            ->assertDontSee('Ruošiama');
    }

    public function test_a_part_redirects_to_a_storage_link_valid_for_six_hours(): void
    {
        $this->freezeTime();
        [, $second] = $this->built();

        $response = $this->get($this->partUrl($second))->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://originals.test/'.$second->key.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame([
            'name' => $this->album->slug.'-2.zip',
            'type' => 'application/zip',
            'expires' => (string) now()->addHours(6)->getTimestamp(),
        ], $query);
        $response->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_single_part_has_no_number_in_its_name(): void
    {
        config(['ftdsk.zip.max_files' => 100]);
        [$only] = $this->built();

        $this->get($this->zipUrl())->assertSee('ZIP archyvas')->assertDontSee('dalis iš');
        $location = (string) $this->get($this->partUrl($only))->headers->get('Location');
        $this->assertStringContainsString('name='.$this->album->slug.'.zip', $location);
    }

    public function test_only_a_ready_part_of_the_current_epoch_and_content_is_given(): void
    {
        [$first, $second] = $this->built();
        $this->originals->downloadUrlsIssued = 0;

        // Sudėtis pasikeitė, o sulyginimas dar nepaleistas: eilutė su tuo pačiu numeriu tebėra „ready“.
        config(['ftdsk.zip.max_files' => 100]);
        $this->assertSentToTheList($this->get($this->partUrl($first)));
        config(['ftdsk.zip.max_files' => 1]);

        app(ZipPartTransitions::class)->markStale($first);
        $this->assertSentToTheList($this->get($this->partUrl($first)));

        // Kito albumo eilutė su ta pačia tapatybe šio albumo adresu neduodama.
        $foreign = $first->replicate();
        $foreign->album_id = $this->publishedAlbum('Krikštynos')->id;
        $foreign->state = ZipPartState::Ready;
        $foreign->save();
        $this->assertSentToTheList($this->get($this->partUrl($foreign)));

        $this->album->increment('epoch');
        $this->assertSame(ZipPartState::Ready, $second->refresh()->state);
        $this->assertSentToTheList($this->get($this->partUrl($second)));

        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_a_view_only_guest_gets_neither_the_link_nor_the_parts(): void
    {
        [$first] = $this->built();
        $this->originals->downloadUrlsIssued = 0;
        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('parodymui'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        // Slaptažodžio dar neįvedęs atėjo į ZIP adresą: po laikino slaptažodžio atsiduria galerijoje, ne ties 403.
        $this->get($this->zipUrl())->assertRedirect($this->urlOf($this->album));
        $this->post($this->urlOf($this->album), ['password' => 'parodymui'])->assertRedirect($this->urlOf($this->album));

        $this->get($this->urlOf($this->album))->assertOk()->assertDontSee($this->zipUrl(), false);
        $this->get($this->zipUrl())->assertForbidden();
        $this->get($this->partUrl($first))->assertForbidden();
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_without_the_password_there_is_no_part_and_after_it_the_guest_returns_to_the_list(): void
    {
        [$first] = $this->built();
        $this->originals->downloadUrlsIssued = 0;
        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas')])->save();

        $this->get($this->partUrl($first))->assertRedirect($this->urlOf($this->album));
        $this->get($this->zipUrl())->assertRedirect($this->urlOf($this->album));
        $this->assertSame(0, $this->originals->downloadUrlsIssued);

        $this->post($this->urlOf($this->album), ['password' => 'slaptas'])->assertRedirect($this->zipUrl());
        $this->get($this->partUrl($first))->assertRedirectContains('https://originals.test/');
    }

    public function test_a_closed_trashed_or_unpublished_gallery_gives_nothing(): void
    {
        [$first] = $this->built();
        $this->originals->downloadUrlsIssued = 0;

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->get($this->zipUrl())->assertForbidden();
        $this->get($this->partUrl($first))->assertForbidden();

        $this->album->forceFill(['access_mode' => AccessMode::Open, 'trashed_at' => now()])->save();
        $this->get($this->zipUrl())->assertNotFound();
        $this->get($this->partUrl($first))->assertNotFound();

        $this->album->forceFill(['trashed_at' => null, 'published_at' => null])->save();
        $this->get($this->zipUrl())->assertNotFound();
        $this->get($this->partUrl($first))->assertNotFound();

        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    private function assertSentToTheList(TestResponse $response): void
    {
        $response->assertRedirect($this->zipUrl());
    }

    /**
     * @return list<ZipPart>
     */
    private function parts(): array
    {
        return array_values(app(ZipReconciler::class)->reconcile($this->album)->all());
    }

    /**
     * @return list<ZipPart>
     */
    private function built(): array
    {
        $parts = $this->parts();

        foreach ($parts as $part) {
            app(ZipPartBuilder::class)->build($part);
        }

        return array_map(fn (ZipPart $part) => $part->refresh(), $parts);
    }

    private function zipUrl(): string
    {
        return route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
    }

    private function partUrl(ZipPart $part): string
    {
        return route('gallery.zip.download', ['photographer' => 'jonas', 'gallery' => $this->album->slug, 'part' => $part->id]);
    }
}
