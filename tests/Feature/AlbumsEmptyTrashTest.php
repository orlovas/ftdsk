<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlbumsEmptyTrashTest extends TestCase
{
    use RefreshDatabase;

    private function album(string $token, ?string $slug, int $daysInTrash = 0): void
    {
        $this->accountOf($token)->albums()->create(['title' => 'Vestuvės', 'slug' => $slug])
            ->forceFill(['trashed_at' => now()->subDays($daysInTrash)])->save();
    }

    public function test_an_account_with_every_album_in_the_trash_is_sent_there(): void
    {
        $token = $this->signIn();
        $this->album($token, 'vestuves');

        $this->asDevice($token)->get(route('app.albums'))
            ->assertOk()
            ->assertSee(__('ftdsk.albums.none'))
            ->assertSee(__('ftdsk.albums.none_lead'))
            ->assertSee('href="'.route('app.trash').'">'.__('ftdsk.albums.none_trash').'</a>', false)
            ->assertDontSee(__('ftdsk.albums.empty'));
    }

    /** Kas pasibaigė šiukšlinėje, to atkurti nebegalima – siųsti ten nėra ko. */
    public function test_an_album_past_the_trash_term_does_not_count(): void
    {
        $token = $this->signIn();
        $this->album($token, 'sena', (int) config('ftdsk.trash.days') + 1);

        $this->asDevice($token)->get(route('app.albums'))
            ->assertSee(__('ftdsk.albums.empty'))
            ->assertDontSee(__('ftdsk.albums.none_lead'));
    }

    public function test_another_accounts_trash_does_not_count(): void
    {
        $this->album($this->signIn(), 'svetimas');
        $token = $this->signIn();

        $this->asDevice($token)->get(route('app.albums'))->assertSee(__('ftdsk.albums.empty'));
    }
}
