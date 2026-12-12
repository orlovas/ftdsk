<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Album;
use App\Models\RawFile;
use App\Services\RawTransitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RAW sąrašas fotografui (D-352): kas įkelta, kas atmesta, trynimas į šiukšlinę ir atkūrimas.
 */
class RawScreenTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Album $album;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn(Plan::Plus);
        $this->album = $this->createAlbum($this->device);
    }

    public function test_the_list_shows_every_file_with_its_size_and_state(): void
    {
        $this->ready('100CANON/IMG_1.CR3');
        $this->started('100CANON/IMG_2.CR3');

        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))
            ->assertOk()
            ->assertSee('100CANON/IMG_1.CR3')->assertSee(__('ftdsk.status.ready'))
            ->assertSee('100CANON/IMG_2.CR3')->assertSee(__('ftdsk.status.uploading'));
    }

    public function test_a_refused_file_is_named_so_that_the_photographer_knows(): void
    {
        $raw = $this->ready('IMG_JPEG.CR3');
        $this->app->make(RawTransitions::class)->reject($raw, str_repeat('0', 64));

        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))
            ->assertOk()->assertSee(__('ftdsk.raw.refused'))->assertSee('IMG_JPEG.CR3');
    }

    public function test_deleting_needs_a_confirmation_and_can_be_undone(): void
    {
        $raw = $this->ready('IMG_1.CR3');
        $post = fn (array $data) => $this->asDevice($this->device)->post(route('app.albums.raw.delete', $this->album), $data);

        $post(['raw' => [$raw->id]])->assertSessionHasErrors('confirm');
        $this->assertNull($raw->refresh()->deleted_at);

        $post(['raw' => [$raw->id], 'confirm' => '1'])->assertRedirect(route('app.albums.raw', $this->album))->assertSessionHas('raw_deleted', 1);
        $this->assertNotNull($raw->refresh()->deleted_at);
        $this->asDevice($this->device)->get(route('app.trash'))->assertSee(route('app.albums.raw', $this->album));

        $this->asDevice($this->device)->post(route('app.albums.raw.restore', $this->album), ['raw' => [$raw->id]])
            ->assertSessionHas('raw_restored', 1);
        $this->assertNull($raw->refresh()->deleted_at);
    }

    public function test_restoring_over_the_quota_says_so(): void
    {
        $raw = $this->ready('IMG_1.CR3');
        $this->app->make(RawTransitions::class)->delete($this->album, [$raw->id]);
        $this->accountOf($this->device)->forceFill(['raw_quota_bytes' => 1])->save();

        $this->asDevice($this->device)->post(route('app.albums.raw.restore', $this->album), ['raw' => [$raw->id]])
            ->assertSessionHasErrors('raw');
        $this->assertNotNull($raw->refresh()->deleted_at);
    }

    public function test_free_sees_the_page_only_while_it_still_holds_raw_files(): void
    {
        $free = $this->signIn(Plan::Free);
        $empty = $this->createAlbum($free);
        $this->asDevice($free)->get(route('app.albums.raw', $empty))->assertNotFound();
        $this->asDevice($free)->get(route('app.albums.show', $empty))->assertDontSee(route('app.albums.raw', $empty));

        $raw = $this->ready('IMG_1.CR3');
        $this->accountOf($this->device)->forceFill(['plan' => Plan::Free])->save();

        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))->assertOk()->assertSee($raw->original_name);
        $this->asDevice($this->device)->get(route('app.albums.show', $this->album))->assertSee(route('app.albums.raw', $this->album));
    }

    public function test_the_upload_screen_of_a_plus_album_links_to_it(): void
    {
        $this->asDevice($this->device)->get(route('app.albums.show', $this->album))->assertSee(route('app.albums.raw', $this->album));
    }

    public function test_nobody_else_sees_or_touches_the_files(): void
    {
        $raw = $this->ready('IMG_1.CR3');
        $other = $this->signIn(Plan::Plus);

        $this->asDevice($other)->get(route('app.albums.raw', $this->album))->assertNotFound();
        $this->asDevice($other)->post(route('app.albums.raw.delete', $this->album), ['raw' => [$raw->id], 'confirm' => '1'])->assertNotFound();

        $mine = $this->createAlbum($other);
        $this->asDevice($other)->post(route('app.albums.raw.delete', $mine), ['raw' => [$raw->id], 'confirm' => '1']);
        $this->assertNull($raw->refresh()->deleted_at);
    }

    private function createAlbum(string $device): Album
    {
        $id = $this->asDevice($device)->postJson(route('app.albums.store'), ['title' => 'RAW'])->assertCreated()->json('id');

        return Album::query()->findOrFail($id);
    }

    private function started(string $name): RawFile
    {
        return $this->app->make(RawTransitions::class)->startUpload($this->album, $name, 500, now()->addHour());
    }

    private function ready(string $name): RawFile
    {
        $raw = $this->started($name);
        $this->originals->put($raw->original_key, 500);

        return $this->app->make(RawTransitions::class)->confirmUpload($raw);
    }
}
