<?php

namespace Tests\Feature;

use App\Enums\AccessMode;
use App\Enums\GuestEmailAsk;
use App\Models\Guest;
use App\Models\Photo;
use App\Models\Preview;
use App\Services\PhotoTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Atrinktų nuotraukų sąrašas naršyklės atsisiuntimui (GET {g}/selection, D-442, D-361, D-446, D-447):
 * tik JSON, be failų nuorodų; patikros kaip zip(), tik single: false.
 */
class GallerySelectionTest extends TestCase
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

    public function test_only_json_requests_are_accepted(): void
    {
        $this->ready('Ceremonija/IMG_1.jpg');

        $response = $this->get($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']));

        $response->assertStatus(406);
        $this->assertPrivateNoindex($response);
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
    }

    public function test_section_folder_name_ending_with_a_space_is_found(): void
    {
        $photo = $this->ready('Ceremonija /a.jpg');

        $this->assertSame([$photo->id], array_column($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija ']))->assertOk()->json('files'), 'id'));
    }

    public function test_section_returns_files_in_gallery_order_without_urls_and_with_headers(): void
    {
        $this->album->forceFill(['sort_mode' => 'name'])->save();
        $second = $this->ready('Ceremonija/IMG_10.jpg');
        $first = $this->ready('Ceremonija/IMG_2.jpg');
        $this->ready('Portretai/IMG_1.jpg');
        $this->ready('root.jpg');

        $response = $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']));

        $response->assertOk()->assertExactJson([
            'files' => [
                ['id' => $first->id, 'name' => 'Ceremonija_IMG_2.jpg', 'bytes' => 1000],
                ['id' => $second->id, 'name' => 'Ceremonija_IMG_10.jpg', 'bytes' => 1000],
            ],
        ]);
        $this->assertPrivateNoindex($response);
        $this->assertStringContainsString('Accept', (string) $response->headers->get('Vary'));
        $this->assertDatabaseCount('guest_downloads', 0);
        $this->assertSame(0, $this->originals->downloadUrlsIssued);
    }

    public function test_subdomain_route_serves_the_same_manifest(): void
    {
        $photo = $this->ready('Ceremonija/IMG_1.jpg');

        $url = route('gallery.sub.selection', [
            'photographer' => 'jonas',
            'gallery' => $this->album->slug,
            'scope' => 'section',
            'section' => 'Ceremonija',
        ]);

        $response = $this->getJson($url);

        $response->assertOk()->assertExactJson([
            'files' => [
                ['id' => $photo->id, 'name' => 'Ceremonija_IMG_1.jpg', 'bytes' => 1000],
            ],
        ]);
        $this->assertPrivateNoindex($response);
    }

    public function test_web_size_returns_jpg_name_and_web_bytes_or_404_when_any_selected_photo_lacks_web(): void
    {
        $heic = $this->ready('Ceremonija/IMG_1.heic');
        $jpg = $this->ready('Ceremonija/IMG_1.JPG');
        $otherSection = $this->ready('Portretai/IMG_3.jpg');
        $this->withWebSize($heic, 345);
        $this->withWebSize($jpg, 234);

        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']))
            ->assertOk()
            ->assertExactJson([
                'files' => [
                    ['id' => $heic->id, 'name' => 'Ceremonija_IMG_1.jpg', 'bytes' => 345],
                    ['id' => $jpg->id, 'name' => 'Ceremonija_IMG_1.jpg', 'bytes' => 234],
                ],
            ]);

        $missing = $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Portretai', 'size' => 'web']));
        $missing->assertNotFound()->assertJsonMissingPath('error');
        $this->assertPrivateNoindex($missing);

        $this->identify('ona@example.test');
        $this->mark($heic);
        $this->getJson($this->selectionUrl(['scope' => 'favorites', 'size' => 'web']))
            ->assertOk()
            ->assertExactJson([
                'files' => [
                    ['id' => $heic->id, 'name' => 'Ceremonija_IMG_1.jpg', 'bytes' => 345],
                ],
            ]);

        $this->mark($otherSection);
        $favMissing = $this->getJson($this->selectionUrl(['scope' => 'favorites', 'size' => 'web']));
        $favMissing->assertNotFound()->assertJsonMissingPath('error');
        $this->assertPrivateNoindex($favMissing);

        $this->ready('Ceremonija/IMG_4.png');
        $secMissing = $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']));
        $secMissing->assertNotFound()->assertJsonMissingPath('error');
        $this->assertPrivateNoindex($secMissing);
    }

    public function test_favorites_returns_only_current_guest_visible_marks_and_ignores_browser_ids(): void
    {
        $this->album->forceFill(['section_order' => ['Ceremonija', 'Portretai']])->save();
        $inPortraits = $this->ready('Portretai/a.jpg');
        $inCeremony = $this->ready('Ceremonija/b.jpg');
        $foreign = $this->ready('Ceremonija/c.jpg');

        $unnamed = $this->getJson($this->selectionUrl(['scope' => 'favorites']));
        $unnamed->assertForbidden()->assertJsonPath('error', 'email_required');
        $this->assertPrivateNoindex($unnamed);

        $this->identify('petras@example.test');
        $this->mark($foreign);
        $petras = Guest::query()->where('email', 'petras@example.test')->sole();

        $this->flushSession();
        $this->identify('ona@example.test');
        $this->mark($inPortraits);
        $this->mark($inCeremony);

        $this->getJson($this->selectionUrl([
            'scope' => 'favorites',
            'guest' => $petras->id,
            'guest_id' => $petras->id,
            'ids' => [$foreign->id],
            'photos' => [$foreign->id],
        ]))->assertOk()->assertExactJson([
            'files' => [
                ['id' => $inCeremony->id, 'name' => 'Ceremonija_b.jpg', 'bytes' => 1000],
                ['id' => $inPortraits->id, 'name' => 'Portretai_a.jpg', 'bytes' => 1000],
            ],
        ]);

        Guest::query()->where('email', 'ona@example.test')->delete();
        $this->getJson($this->selectionUrl(['scope' => 'favorites']))
            ->assertForbidden()
            ->assertJsonPath('error', 'email_required');
    }

    public function test_deleted_and_unprocessed_photos_are_excluded(): void
    {
        $visible = $this->ready('Ceremonija/visible.jpg');
        $deleted = $this->ready('Ceremonija/deleted.jpg');
        $this->accepted('Ceremonija/processing.jpg');
        $this->withPreviews($this->accepted('Ceremonija/no_thumb.jpg'))->previews()->where('variant', 'thumb')->delete();
        $rejected = $this->accepted('Ceremonija/rejected.jpg');
        app(PhotoTransitions::class)->reject($rejected, 'bad');

        $this->identify('ona@example.test');
        $this->mark($visible);
        $this->mark($deleted);
        app(PhotoTransitions::class)->delete($this->album, [$deleted->id]);

        $expected = ['files' => [['id' => $visible->id, 'name' => 'Ceremonija_visible.jpg', 'bytes' => 1000]]];
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertOk()->assertExactJson($expected);
        $this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertOk()->assertExactJson($expected);
    }

    public function test_every_access_mode_is_enforced(): void
    {
        $photo = $this->ready('Ceremonija/a.jpg');
        $this->withWebSize($photo, 200);

        $this->album->forceFill(['access_mode' => AccessMode::Open])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertOk();

        $this->album->forceFill(['access_mode' => AccessMode::Password, 'password_hash' => Hash::make('slaptas'), 'pin_web_free' => true])->save();
        $this->flushSession();
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertForbidden());
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']))->assertForbidden());
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertForbidden());

        $this->post($this->urlOf($this->album), ['password' => 'slaptas']);
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertOk();
        $this->identify('ona@example.test');
        $this->mark($photo);
        $this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertOk();

        $this->album->forceFill([
            'access_mode' => AccessMode::Temporary,
            'temp_password_hash' => Hash::make('laikinas'),
            'temp_password_expires_at' => now()->addDay(),
        ])->save();
        $this->flushSession();
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertForbidden());

        $this->post($this->urlOf($this->album), ['password' => 'laikinas']);
        $this->identify('ona@example.test');
        $this->mark($photo);
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertForbidden());
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']))->assertForbidden());
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertForbidden());

        $this->album->forceFill(['temp_password_expires_at' => now()->subMinute()])->save();
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertForbidden());

        $this->album->forceFill(['access_mode' => AccessMode::Closed])->save();
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertForbidden());
        $this->assertPrivateNoindex($this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertForbidden());
    }

    public function test_pin_is_required_and_respects_both_toggles_and_precedes_email(): void
    {
        $photo = $this->ready('Ceremonija/a.jpg');
        $this->withWebSize($photo, 200);
        $this->album->forceFill([
            'download_pin_encrypted' => '1234',
            'pin_singles_free' => false,
            'pin_web_free' => false,
            'guest_email_ask' => GuestEmailAsk::Download,
        ])->save();

        foreach (['section', 'favorites'] as $scope) {
            foreach (['original', 'web'] as $size) {
                $response = $this->getJson($this->selectionUrl(['scope' => $scope, 'section' => 'Ceremonija', 'size' => $size]));
                $response->assertForbidden()->assertJsonPath('error', 'download_pin_required');
                $this->assertPrivateNoindex($response);
            }
        }

        $this->album->forceFill(['pin_singles_free' => true, 'pin_web_free' => false])->save();
        foreach (['section', 'favorites'] as $scope) {
            foreach (['original', 'web'] as $size) {
                $this->getJson($this->selectionUrl(['scope' => $scope, 'section' => 'Ceremonija', 'size' => $size]))
                    ->assertForbidden()
                    ->assertJsonPath('error', 'download_pin_required');
            }
        }

        $this->album->forceFill(['pin_singles_free' => false, 'pin_web_free' => true])->save();
        foreach (['section', 'favorites'] as $scope) {
            $this->getJson($this->selectionUrl(['scope' => $scope, 'section' => 'Ceremonija', 'size' => 'original']))
                ->assertForbidden()
                ->assertJsonPath('error', 'download_pin_required');
            $this->getJson($this->selectionUrl(['scope' => $scope, 'section' => 'Ceremonija', 'size' => 'web']))
                ->assertForbidden()
                ->assertJsonPath('error', 'download_email_required');
        }

        $this->identify('ona@example.test');
        $this->mark($photo);
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']))->assertOk();
        $this->getJson($this->selectionUrl(['scope' => 'favorites', 'size' => 'web']))->assertOk();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'original']))
            ->assertForbidden()
            ->assertJsonPath('error', 'download_pin_required');

        $this->postJson(route('gallery.pin.check', $this->address()), ['pin' => '1234'])->assertNoContent();
        $this->album->forceFill(['pin_web_free' => false])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'original']))->assertOk();
        $this->getJson($this->selectionUrl(['scope' => 'favorites', 'size' => 'original']))->assertOk();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'web']))->assertOk();
    }

    public function test_email_before_download_mode_is_enforced_for_section_and_favorites(): void
    {
        $photo = $this->ready('Ceremonija/a.jpg');
        $this->withWebSize($photo, 200);
        $this->album->forceFill(['guest_email_ask' => GuestEmailAsk::Download])->save();

        foreach (['section', 'favorites'] as $scope) {
            foreach (['original', 'web'] as $size) {
                $response = $this->getJson($this->selectionUrl(['scope' => $scope, 'section' => 'Ceremonija', 'size' => $size]));
                $response->assertForbidden()->assertJsonPath('error', 'download_email_required');
                $this->assertPrivateNoindex($response);
            }
        }

        $this->identify('ona@example.test');
        $this->mark($photo);
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertOk();
        $this->getJson($this->selectionUrl(['scope' => 'favorites']))->assertOk();
        $this->assertDatabaseCount('guest_downloads', 0);

        Guest::query()->delete();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))
            ->assertForbidden()
            ->assertJsonPath('error', 'download_email_required');
    }

    public function test_blocked_unpublished_trashed_and_missing_galleries_are_refused(): void
    {
        $this->album->forceFill(['blocked_at' => now()])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertStatus(451);

        $this->album->forceFill(['blocked_at' => null, 'published_at' => null])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertNotFound();

        $this->album->forceFill(['published_at' => now(), 'trashed_at' => now()])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertNotFound();

        $this->album->forceFill(['trashed_at' => null, 'access_mode' => null])->save();
        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']))->assertNotFound();

        $this->getJson(route('gallery.selection', ['photographer' => 'jonas', 'gallery' => 'nera', 'scope' => 'section', 'section' => 'Ceremonija']))
            ->assertNotFound();
    }

    public function test_invalid_scope_or_missing_section_returns_422(): void
    {
        foreach ([
            [],
            ['scope' => 'all'],
            ['scope' => 'section'],
            ['scope' => 'section', 'section' => ''],
            ['scope' => 'section', 'section' => ['a']],
            ['scope' => 'section', 'section' => 'Ceremonija', 'size' => 'webp'],
            ['scope' => 'section', 'section' => 'Ceremonija', 'size' => ['web']],
        ] as $query) {
            $response = $this->getJson($this->selectionUrl($query));
            $response->assertStatus(422)->assertJsonPath('error', 'invalid_request');
            $this->assertPrivateNoindex($response);
        }

        $this->getJson($this->selectionUrl(['scope' => 'section', 'section' => 'Neegzistuoja']))
            ->assertOk()
            ->assertExactJson(['files' => []]);
    }

    public function test_signed_links_rate_limit_applies(): void
    {
        config(['ftdsk.rate_limits.signed_links_per_minute' => 2]);
        $this->ready('Ceremonija/a.jpg');

        $url = $this->selectionUrl(['scope' => 'section', 'section' => 'Ceremonija']);
        $this->getJson($url)->assertOk();
        $this->getJson($url)->assertOk();
        $this->getJson($url)->assertTooManyRequests();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function selectionUrl(array $query): string
    {
        return route('gallery.selection', $this->address() + $query);
    }

    /**
     * @param  array<string, string>  $more
     * @return array<string, string>
     */
    private function address(array $more = []): array
    {
        return ['photographer' => 'jonas', 'gallery' => $this->album->slug] + $more;
    }

    private function identify(string $email): void
    {
        $this->postJson(route('gallery.favorites.guest', $this->address()), ['email' => $email])->assertOk();
    }

    private function mark(Photo $photo): void
    {
        $this->putJson(route('gallery.favorites.mark', $this->address(['photo' => $photo->id])))->assertOk();
    }

    private function withWebSize(Photo $photo, int $bytes): void
    {
        $preview = new Preview;
        $preview->photo_id = $photo->id;
        $preview->variant = 'web';
        $preview->key = Photo::previewKey($this->album->id, $photo->id, 'web', substr(md5($photo->id.'web'), 0, 16), 'jpg');
        $preview->bytes = $bytes;
        $preview->save();
    }

    private function assertPrivateNoindex(TestResponse $response): void
    {
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }
}
