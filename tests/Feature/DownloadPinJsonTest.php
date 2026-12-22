<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * PIN patikra langui (docs/favorites.md): JSON atsakymai tuo pačiu adresu, kuriuo siunčia ir PIN puslapis. Puslapis be JavaScript –
 * DownloadPinTest.
 */
class DownloadPinJsonTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    private Photo $photo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpGallery();
        $this->photo = $this->uploaded('IMG_1.jpg');
        $this->album->forceFill(['download_pin_encrypted' => '0427'])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();

        parent::tearDown();
    }

    public function test_the_right_pin_answers_204_and_opens_the_download_in_the_same_session(): void
    {
        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden();

        $response = $this->enter('0427')->assertNoContent();
        $this->assertPrivate($response);

        $this->getJson($this->downloadUrlOf($this->photo))->assertOk()->assertJsonPath('name', 'IMG_1.jpg');
        // Jau įvestas – atsakymas tas pats, kad ir kas parašyta.
        $this->enter('9999')->assertNoContent();
    }

    #[DataProvider('wrongPins')]
    public function test_every_wrong_value_gets_the_same_answer_without_a_hint(mixed $pin): void
    {
        $response = $this->enter($pin)->assertUnprocessable()
            ->assertExactJson(['error' => 'pin_wrong', 'message' => __('ftdsk.gallery.pin.wrong')]);
        $this->assertPrivate($response);

        $this->getJson($this->downloadUrlOf($this->photo))->assertForbidden();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function wrongPins(): array
    {
        return ['wrong' => ['0428'], 'empty' => [''], 'missing' => [null], 'letters' => ['abcd'], 'short' => ['042'], 'array' => [['0427']]];
    }

    public function test_the_dialog_and_the_page_share_the_attempts(): void
    {
        $this->freezeTime();
        $max = (int) config('ftdsk.download_pin.max_attempts');
        for ($i = 0; $i < $max; $i++) {
            $i % 2 === 0 ? $this->enter('0000')->assertUnprocessable() : $this->post($this->pinUrl(), ['pin' => '0000'])->assertRedirect($this->pinUrl());
        }

        $response = $this->enter('0427')->assertTooManyRequests()
            ->assertJsonPath('error', 'pin_too_many')
            ->assertJsonPath('message', __('ftdsk.gallery.pin.too_many', ['minutes' => 15]));
        $this->assertSame((string) config('ftdsk.download_pin.decay_seconds'), $response->headers->get('Retry-After'));
        $this->assertPrivate($response);
        $this->post($this->pinUrl(), ['pin' => '0427'])->assertSessionHasErrors('pin');
    }

    public function test_a_guest_who_may_not_download_gets_403(): void
    {
        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->enter('0427')->assertForbidden();

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slapta')])->save();
        $this->enter('0427')->assertForbidden();
    }

    public function test_the_page_without_javascript_still_answers_with_redirects(): void
    {
        $this->get($this->downloadUrlOf($this->photo))->assertRedirect($this->pinUrl());
        $this->post($this->pinUrl(), ['pin' => '0000'])->assertRedirect($this->pinUrl())->assertSessionHasErrors('pin');
        $this->post($this->pinUrl(), ['pin' => '0427'])->assertRedirect($this->photoUrlOf($this->photo));
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertPrivate(TestResponse $response): void
    {
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }

    /**
     * @return TestResponse<Response>
     */
    private function enter(mixed $pin): TestResponse
    {
        return $this->postJson($this->pinUrl(), $pin === null ? [] : ['pin' => $pin]);
    }

    private function pinUrl(): string
    {
        return $this->urlOf($this->album).'/pin';
    }
}
