<?php

namespace Tests\Feature;

use App\Jobs\SendAlbumBlockedNotice;
use App\Mail\AlbumBlocked;
use App\Reports\ReportTarget;
use App\Services\GalleryShare;
use App\Support\GalleryLinks;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * G4b (D-318): „pasidalinti“ nuoroda, laiškas apie blokavimą ir pranešimų forma su subdomenais. Nuorodos į subdomenus
 * įjungiamos FTDSK_SUBDOMAIN_LINKS (po G5); išjungus viskas lieka kaip buvo.
 */
class SubdomainLinksTest extends TestCase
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

    private function pathUrl(string $photographer = 'jonas'): string
    {
        return route('gallery.show', ['photographer' => $photographer, 'gallery' => $this->album->slug]);
    }

    public function test_links_stay_on_the_old_path_until_the_switch_is_on(): void
    {
        $this->assertFalse(Subdomains::linksEnabled());
        $this->assertSame($this->pathUrl(), GalleryLinks::shared('jonas', $this->album->slug));
        $this->assertSame($this->pathUrl(), app(GalleryShare::class)->of($this->album)['url']);
    }

    public function test_with_the_switch_on_the_share_address_is_the_subdomain(): void
    {
        config(['ftdsk.subdomains.links' => true]);
        $expected = Subdomains::url('jonas', $this->album->slug);

        $this->assertStringStartsWith('http://jonas.localhost', $expected);
        $this->assertStringEndsWith('/'.$this->album->slug, $expected);
        $this->assertSame($expected, GalleryLinks::shared('jonas', $this->album->slug));
        $this->assertSame($expected, app(GalleryShare::class)->of($this->album)['url']);
    }

    public function test_an_address_the_slug_policy_refuses_keeps_the_path_even_with_the_switch_on(): void
    {
        config(['ftdsk.subdomains.links' => true]);

        // Senas adresas, kuris pagal naują sąrašą rezervuotas (D-316…D-319, sprendimas 5): jo galerijos lieka kelyje.
        $this->assertSame($this->pathUrl('seb'), GalleryLinks::shared('seb', $this->album->slug));
    }

    public function test_the_blocked_letter_carries_the_address_the_switch_chooses(): void
    {
        Mail::fake();
        $this->album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'Priežastis.'])->save();

        (new SendAlbumBlockedNotice($this->album->id))->handle();
        Mail::assertSent(AlbumBlocked::class, fn (AlbumBlocked $mail): bool => str_contains($mail->render(), '('.$this->pathUrl().')'));

        config(['ftdsk.subdomains.links' => true]);
        (new SendAlbumBlockedNotice($this->album->id))->handle();
        Mail::assertSent(AlbumBlocked::class, fn (AlbumBlocked $mail): bool => str_contains($mail->render(), '('.Subdomains::url('jonas', $this->album->slug).')'));
    }

    public function test_the_report_link_on_a_subdomain_page_names_the_subdomain_address(): void
    {
        $slug = $this->album->slug;

        $form = rtrim((string) config('app.url'), '/').route('report', ['url' => Subdomains::url('jonas', $slug)], false);

        $this->get('http://jonas.localhost/'.$slug)
            ->assertOk()
            ->assertSee('href="'.e($form).'"', false);

        // Forma subdomene neegzistuoja (tik galerija), todėl nuoroda eina į pagrindinį adresą ir ten atsidaro.
        $this->get('http://jonas.localhost/pranesti')->assertNotFound();
        $this->get($form)->assertOk();
    }

    public function test_the_report_form_links_a_subdomain_address_to_the_album_and_the_photo(): void
    {
        $photo = $this->ready('a.jpg');
        $slug = $this->album->slug;

        $album = ReportTarget::resolve(ReportTarget::normalize('https://jonas.localhost/'.$slug));
        $this->assertSame([$this->album->id, null], [$album['album_id'], $album['photo_id']]);

        $withPhoto = ReportTarget::resolve(ReportTarget::normalize('https://JONAS.localhost/'.$slug.'/'.$photo->id.'/'));
        $this->assertSame([$this->album->id, $photo->id], [$withPhoto['album_id'], $withPhoto['photo_id']]);

        // Senas kelias su www ir subdomenas, kurio vardo SlugPolicy nepriima (admin, per trumpas), kelio dalių nekeičia.
        $old = ReportTarget::resolve(ReportTarget::normalize('https://www.localhost/jonas/'.$slug));
        $this->assertSame($this->album->id, $old['album_id']);
        $this->assertNull(ReportTarget::resolve(ReportTarget::normalize('https://admin.localhost/'.$slug))['album_id']);
        $this->assertNull(ReportTarget::resolve(ReportTarget::normalize('https://ab.localhost/'.$slug))['album_id']);
    }

    public function test_a_subdomain_address_is_ours_and_a_foreign_one_is_not(): void
    {
        $this->assertTrue(ReportTarget::pointsHere(ReportTarget::normalize('https://jonas.localhost/x')));
        $this->assertFalse(ReportTarget::pointsHere(ReportTarget::normalize('https://jonas.localhost.evil.example/x')));
        $this->assertFalse(ReportTarget::pointsHere(ReportTarget::normalize('https://evil.example/jonas/x')));
    }
}
