<?php

namespace App\Jobs;

use App\Mail\GuestListSubmitted;
use App\Models\Guest;
use App\Services\GuestMarks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Laiškas fotografui, kai svečias paspaudė „Pateikti“ (F3). Eilėje – tik svečio id. Jei sąrašas jau vėl atvertas, svečias
 * ištrintas, galerija šiukšlinėje ar paskyra be el. pašto – nieko nesiunčiama.
 */
final class SendGuestListSubmitted implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $guestId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(GuestMarks $marks): void
    {
        $guest = Guest::query()->with('album.account')->find($this->guestId);

        if ($guest === null || $guest->submitted_at === null || $guest->pick_limit === null
            || $guest->album->trashed_at !== null || $guest->album->account->email === null) {
            return;
        }

        // Mail::to($account): laiškas eina paskyros kalba (Account::preferredLocale).
        Mail::to($guest->album->account)->send(new GuestListSubmitted(
            $guest->album->title,
            $guest->email,
            $marks->count($guest),
            $guest->pick_limit,
            route('app.albums.guests', ['album' => $guest->album_id]),
        ));
    }
}
