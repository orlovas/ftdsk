<?php

namespace Tests\Feature;

use App\Enums\GuestEmailAsk;
use App\Models\Guest;
use App\Models\GuestDownload;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

/**
 * Svečių lentelės (docs/favorites.md): vienas sąrašas adresui galerijoje, viskas dingsta kartu su svečiu.
 */
class GuestSchemaTest extends TestCase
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

    public function test_a_new_album_asks_for_the_email_at_the_first_action(): void
    {
        $this->assertSame(GuestEmailAsk::Action, $this->album->refresh()->guest_email_ask);
    }

    public function test_an_address_has_one_list_in_a_gallery(): void
    {
        Guest::query()->create(['album_id' => $this->album->id, 'email' => 'a@example.test']);

        $this->expectException(UniqueConstraintViolationException::class);
        Guest::query()->create(['album_id' => $this->album->id, 'email' => 'a@example.test']);
    }

    public function test_deleting_a_guest_removes_the_marks_and_the_download_log(): void
    {
        $photo = $this->ready('IMG_1.jpg');
        $guest = Guest::query()->create(['album_id' => $this->album->id, 'email' => 'a@example.test']);
        $guest->marked()->attach($photo->id, ['created_at' => now()]);
        GuestDownload::query()->create(['guest_id' => $guest->id, 'kind' => 'photo', 'photo_id' => $photo->id]);

        $guest->delete();

        $this->assertSame(0, DB::table('guest_marks')->count());
        $this->assertSame(0, DB::table('guest_downloads')->count());
        $this->assertNotNull($photo->fresh());
    }
}
