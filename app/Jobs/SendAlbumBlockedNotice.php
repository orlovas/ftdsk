<?php

namespace App\Jobs;

use App\Mail\AlbumBlocked;
use App\Models\Album;
use App\Support\GalleryLinks;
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

        if ($album === null || $album->blocked_at === null || $album->account->email === null) {
            return;
        }

        // Adresas – iš APP_URL (kaip LoginLinkIssuer), ne iš užklausos; subdomenas, kai jos įjungtos (D-318).
        $url = GalleryLinks::shared((string) $album->account->slug, $album->slug);

        // Mail::to($account): laiškas eina paskyros kalba (Account::preferredLocale).
        Mail::to($album->account)->send(new AlbumBlocked($album->title, $url, $album->blocked_at, (string) $album->blocked_reason));
    }
}
