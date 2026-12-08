<?php

namespace App\Jobs;

use App\Mail\AlbumBlocked;
use App\Models\Album;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Motyvai fotografui, kad galerija užblokuota (DSA 17 str., 10-LEGAL-PACKAGE 6.5, šablonas C). Eilėje – tik albumo id.
 * Jei blokavimas jau nuimtas arba paskyra be el. pašto – nieko nesiunčiama.
 */
final class SendAlbumBlockedNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly string $albumId)
    {
        $this->onQueue((string) config('ftdsk.login.mail_queue'));
    }

    public function handle(): void
    {
        $album = Album::query()->with('account')->find($this->albumId);
        $email = $album?->account->email;

        if ($album === null || $album->blocked_at === null || $email === null) {
            return;
        }

        // Adresas – iš APP_URL (kaip LoginLinkIssuer), ne iš užklausos.
        $url = rtrim((string) config('app.url'), '/').route('gallery.show', ['photographer' => $album->account->slug, 'gallery' => $album->slug], false);

        Mail::to($email)->send(new AlbumBlocked($album->title, $url, $album->blocked_at, (string) $album->blocked_reason));
    }
}
