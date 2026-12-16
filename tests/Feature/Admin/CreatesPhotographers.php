<?php

namespace Tests\Feature\Admin;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Account;
use App\Models\Album;
use App\Models\DeviceSession;
use App\Models\Invite;
use App\Models\Photo;
use Illuminate\Support\Str;

/**
 * Bendros C1 ekranų testų fikstūros: paskyra, albumas, nuotrauka, kvietimas, įrenginys.
 * AdminAlbumsTest laiko savo kopijas – esamų testų keisti negalima (brifo 2 skyrius).
 * Nuotrauka – be PhotoTransitions: ekranui reikia tik būsenų ir archived_at, ne tikros eigos su saugykla.
 * Kvietimas galioja iki pastovios datos (ji rodoma ekrane), todėl testas, kuriam jis turi būti aktyvus, sustabdo laiką
 * freezeBeforeInviteExpiry(): kitaip jis nustotų veikti, kai ateis tikroji data.
 */
trait CreatesPhotographers
{
    private function freezeBeforeInviteExpiry(): void
    {
        $this->travelTo('2026-12-02 12:00:00 UTC');
    }

    private function account(string $slug): Account
    {
        $account = new Account;
        $account->slug = $slug;
        $account->email = $slug.'@example.lt';
        $account->plan = Plan::Free;
        $account->save();

        return $account;
    }

    private function album(Account $account, string $title): Album
    {
        $album = new Album;
        $album->account_id = $account->id;
        $album->slug = 'albumas-'.strtolower(Str::random(6));
        $album->title = $title;
        $album->save();

        return $album;
    }

    private function photo(Album $album, PhotoStatus $status, bool $archived = false): Photo
    {
        $photo = new Photo;
        $photo->album_id = $album->id;
        $photo->status = $status;
        $photo->original_key = 'o/'.$album->account_id.'/'.$album->id.'/'.strtolower((string) Str::ulid());
        $photo->original_name = 'nuotrauka.jpg';
        $photo->bytes_declared = 1000;
        $photo->upload_expires_at = now()->addHour();
        if ($archived) {
            $photo->archived_at = now();
        }
        $photo->save();

        return $photo;
    }

    private function invite(Account $account, int $maxDevices = 5): Invite
    {
        $invite = new Invite;
        $invite->token_hash = hash('sha256', 'test-'.Str::random(16));
        $invite->plan = Plan::Free;
        $invite->account_id = $account->id;
        $invite->max_devices = $maxDevices;
        $invite->expires_at = '2026-12-15 10:00:00';
        $invite->save();

        return $invite;
    }

    private function device(Account $account, ?Invite $invite = null, string $lastSeen = '2026-12-01 10:00:00', bool $revoked = false): DeviceSession
    {
        $device = new DeviceSession;
        $device->account_id = $account->id;
        $device->invite_id = $invite?->id;
        $device->token_hash = hash('sha256', 'test-'.Str::random(16));
        $device->user_agent = 'TestBrowser/1.0';
        $device->last_seen_at = $lastSeen;
        if ($revoked) {
            $device->revoked_at = '2026-12-01 11:00:00';
        }
        $device->save();

        return $device;
    }
}
