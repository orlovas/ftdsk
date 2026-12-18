<?php

namespace Tests\Feature\Lang;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\GalleryFixtures;
use Tests\Support\LithuanianLeftovers;
use Tests\TestCase;

/**
 * D-331 (LOC5): ką mato žmogus, kai forma neteisingai užpildyta. Klaidų žinutės anglų kalba: be neišverstų raktų
 * („validation.required“) ir be lietuviško teksto. Lietuviškų žinučių taip pat neturi likti be tekstų.
 */
class EnglishFormsTest extends TestCase
{
    use GalleryFixtures;
    use LithuanianLeftovers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
        $this->account->forceFill(['locale' => 'en'])->save();
        $this->album->forceFill(['title' => 'Wedding'])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function messages(): array
    {
        $errors = session('errors');
        $all = [];

        if ($errors instanceof \Illuminate\Support\ViewErrorBag) {
            foreach ($errors->getBags() as $bag) {
                $all = [...$all, ...$bag->all()];
            }
        }

        return $all;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertEnglishErrors(string $url, array $data, bool $asPhotographer): void
    {
        $this->flushSession();
        $browser = $asPhotographer ? $this->asDevice($this->ownerDevice) : $this->asNewBrowser()->withHeader('Accept-Language', 'en');
        $browser->post($url, $data);

        $messages = $this->messages();

        $this->assertNotSame([], $messages, 'No error message for '.$url);

        foreach ($messages as $message) {
            $this->assertDoesNotMatchRegularExpression('/^validation\.|\b(ftdsk|register|guests|lightroom|plan)\.[a-z_]+\.[a-z_.]+/', $message, $url.': raw key');
            $this->assertSame([], $this->lithuanianLeftovers($message), $url.': '.$message);
        }
    }

    public function test_photographer_forms_show_english_errors(): void
    {
        $album = ['album' => $this->album->id];

        $this->assertEnglishErrors(route('app.profile.update'), ['website' => 'not a link', 'instagram' => 'bad name!', 'booking' => 'x'], true);
        $this->assertEnglishErrors(route('app.account.email'), ['email' => 'not-an-email'], true);
        $this->assertEnglishErrors(route('app.slug.update'), ['slug' => 'A'], true);
        $this->assertEnglishErrors(route('app.albums.details.update', $album), ['title' => '   ', 'shot_on' => 'bad'], true);
        $this->assertEnglishErrors(route('app.albums.access.update', $album), ['mode' => 'nonsense'], true);
        $this->assertEnglishErrors(route('app.albums.photos.delete', $album), [], true);
        $this->assertEnglishErrors(route('app.albums.cover.update', $album), ['photo' => 'nonsense'], true);
        $this->assertEnglishErrors(route('app.albums.order.update', $album), ['mode' => 'nonsense'], true);
    }

    public function test_guest_facing_forms_show_english_errors(): void
    {
        $this->assertEnglishErrors(route('login.send'), ['email' => 'not-an-email'], false);
        $this->assertEnglishErrors(route('report.store'), [], false);
        $this->assertEnglishErrors(route('register.store'), ['email' => 'not-an-email', 'slug' => 'A'], false);
    }
}
