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

    public function test_an_unfinished_upload_cannot_be_deleted_into_nowhere(): void
    {
        $uploading = $this->app->make(RawTransitions::class)->startUpload($this->album, 'HALF.CR3', 1000, now()->addHour());

        $page = route('app.albums.raw', $this->album);
        $this->asDevice($this->device)->get($page)->assertSee('HALF.CR3')->assertDontSee('value="'.$uploading->id.'"', false);
        $this->asDevice($this->device)->post(route('app.albums.raw.delete', $this->album), ['raw' => [$uploading->id], 'confirm' => '1'])
            ->assertSessionHasErrors('raw');

        $this->assertNull($uploading->refresh()->deleted_at);
    }

    public function test_every_file_that_did_not_arrive_is_listed_once(): void
    {
        $transitions = $this->app->make(RawTransitions::class);
        $abandoned = $transitions->startUpload($this->album, 'LOST.CR3', 1000, now()->subHour());
        $transitions->abandon($abandoned, now());

        foreach ([1, 2] as $attempt) {
            $transitions->reject($this->ready('FAKE.CR3'), str_repeat('0', 64));
        }

        // Kitą kartą įkeltas sėkmingai: apie ankstesnį nepavykimą nebesakoma.
        $transitions->reject($this->ready('LATER.CR3'), str_repeat('0', 64));
        $this->ready('LATER.CR3');

        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))->assertViewHas(
            'refused', fn ($names) => $names->all() === ['FAKE.CR3', 'LOST.CR3'],
        );
    }

    public function test_a_forgotten_confirmation_keeps_the_choice(): void
    {
        $raw = $this->ready('IMG_1.CR3');
        $page = route('app.albums.raw', $this->album);

        $this->asDevice($this->device)->get($page)->assertSee('name="confirm" value="1" required', false);
        $this->asDevice($this->device)->from($page)->followingRedirects()
            ->post(route('app.albums.raw.delete', $this->album), ['raw' => [$raw->id]])
            ->assertSee('value="'.$raw->id.'" checked', false);
    }

    public function test_after_plus_ends_files_can_still_be_deleted_and_restored(): void
    {
        $raw = $this->ready('IMG_1.CR3');
        $this->accountOf($this->device)->forceFill(['plan' => Plan::Free])->save();

        $this->asDevice($this->device)->post(route('app.albums.raw.delete', $this->album), ['raw' => [$raw->id], 'confirm' => '1']);
        $this->assertNotNull($raw->refresh()->deleted_at);
        $this->asDevice($this->device)->post(route('app.albums.raw.restore', $this->album), ['raw' => [$raw->id]]);

        $this->assertNull($raw->refresh()->deleted_at);
    }

    public function test_only_plus_gets_the_uploader(): void
    {
        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))
            ->assertSee('id="raw-config"', false)->assertSee('js/raw.js', false);

        $this->ready('IMG_1.CR3');
        $this->accountOf($this->device)->forceFill(['plan' => Plan::Free])->save();

        $this->asDevice($this->device)->get(route('app.albums.raw', $this->album))
            ->assertOk()->assertDontSee('id="raw-config"', false)->assertDontSee('js/raw.js', false);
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
