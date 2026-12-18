<?php

namespace Tests\Feature\Lang;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ViewErrorBag;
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

        if ($errors instanceof ViewErrorBag) {
            foreach ($errors->getBags() as $bag) {
                $all = [...$all, ...$bag->all()];
            }
        }

        return $all;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string> kas negerai (tuščias – viskas gerai)
     */
    private function problemsOf(string $url, array $data, bool $asPhotographer): array
    {
        $this->flushSession();
        $browser = $asPhotographer ? $this->asDevice($this->ownerDevice) : $this->asNewBrowser()->withHeader('Accept-Language', 'en');
        $response = $browser->post($url, $data);

        $messages = $this->messages();

        if ($messages === []) {
            return [$url.': no error message (status '.$response->getStatusCode().', session keys: '.implode(',', array_keys(session()->all())).', errors: '.json_encode(session('errors')).')'];
        }

        $problems = [];
        foreach ($messages as $message) {
            if (preg_match('/^validation\.|\b(ftdsk|register|guests|lightroom|plan)\.[a-z_]+\.[a-z_.]+/', $message) === 1) {
                $problems[] = $url.': raw key: '.$message;
            }
            foreach ($this->lithuanianLeftovers($message) as $found) {
                $problems[] = $url.': '.$found.' in: '.$message;
            }
        }

        return $problems;
    }

    public function test_photographer_forms_show_english_errors(): void
    {
        $album = ['album' => $this->album->id];

        $problems = [
            ...$this->problemsOf(route('app.profile.update'), ['website_url' => 'not a link', 'instagram' => 'bad name!', 'booking_url' => 'not a link'], true),
            ...$this->problemsOf(route('app.account.email'), ['email' => 'not-an-email'], true),
            ...$this->problemsOf(route('app.slug.update'), ['slug' => 'A'], true),
            ...$this->problemsOf(route('app.albums.details.update', $album), ['title' => '   ', 'shot_on' => 'bad'], true),
            ...$this->problemsOf(route('app.albums.access.update', $album), ['mode' => 'nonsense'], true),
            ...$this->problemsOf(route('app.albums.photos.delete', $album), [], true),
            ...$this->problemsOf(route('app.albums.cover.update', $album), ['photo' => 'nonsense'], true),
            ...$this->problemsOf(route('app.albums.order.update', $album), ['mode' => 'nonsense'], true),
        ];

        $this->assertSame([], $problems);
    }

    public function test_guest_facing_forms_show_english_errors(): void
    {
        $problems = [
            ...$this->problemsOf(route('report.store'), [], false),
            ...$this->problemsOf(route('register.store'), ['email' => 'not-an-email', 'slug' => 'A'], false),
        ];

        $this->assertSame([], $problems);
    }
}
