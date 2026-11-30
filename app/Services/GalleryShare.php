<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Enums\PhotoStatus;
use App\Models\Album;
use App\Support\DisplayTime;

/**
 * Ką fotografas gali perduoti klientui įkėlimo ekrane (D-074, D-122): galerijos adresą, žinomą nuo pat albumo
 * sukūrimo, tiesą apie tai, ar nuoroda jau veikia, ir paruoštą tekstą klientui. Nieko nekeičia: kada galerija
 * skelbiama, sprendžia AlbumPublisher, o ką mato svečias – GalleryAccess.
 */
final class GalleryShare
{
    public function __construct(private readonly GalleryAccess $guests) {}

    /**
     * url – null, kai paskyra neturi adreso dalies; message – null, kai siųsti klientui nėra ko;
     * waiting – būsena netrukus pasikeis savaime, todėl verta paklausti dar kartą.
     *
     * @return array{url: string|null, state: string, message: string|null, needs_email: bool, waiting: bool, status_url: string}
     */
    public function of(Album $album): array
    {
        $account = $album->account;
        $url = $account->slug === null
            ? null
            : route('gallery.show', ['photographer' => $account->slug, 'gallery' => $album->slug]);
        $published = $album->published_at !== null;
        $photos = $album->photos()->whereNull('deleted_at');
        // Keliamos ir apdorojamos: svečiai jų dar nemato, net paskelbtoje galerijoje.
        $pending = (clone $photos)->whereIn('status', [PhotoStatus::Uploading, PhotoStatus::Processing])->exists();
        // Visos nuotraukos nepavyko: tokio albumo AlbumPublisher nepaskelbs, todėl laukti nėra ko.
        $nothingToShow = ! $published && ! $pending
            && (clone $photos)->exists() && ! (clone $photos)->where('status', PhotoStatus::Ready)->exists();
        $needsEmail = $url !== null && ! $published && ! $nothingToShow && $account->email === null;
        // Atvira arba su galiojančiu slaptažodžiu; kitaip svečias gautų „galerija uždaryta“.
        $open = $album->access_mode === AccessMode::Open || $this->guests->acceptsPassword($album);

        $state = match (true) {
            $url === null => 'no_address',
            $nothingToShow => 'nothing_to_show',
            $needsEmail => 'needs_email',
            ! $published => $open ? 'preparing' : 'preparing_closed',
            ! $open => 'closed',
            $pending => 'updating',
            default => 'published',
        };

        return [
            'url' => $url,
            'state' => __('ftdsk.share.state.'.$state),
            'message' => $url !== null && $open && ! $nothingToShow ? $this->message($album, $url) : null,
            'needs_email' => $needsEmail,
            // Be el. pašto savaime niekas nepasikeis: naršyklė paklaus, kai fotografas grįš į skirtuką.
            'waiting' => $url !== null && ! $nothingToShow && ! $needsEmail && (! $published || $pending),
            'status_url' => route('app.albums.share', ['album' => $album->id]),
        ];
    }

    /**
     * Tekstas klientui pagal prieigos režimą. Slaptažodžio jame nėra: saugoma tik jo maiša.
     */
    private function message(Album $album, string $url): string
    {
        return __('ftdsk.share.message.'.$album->access_mode->value, [
            'url' => $url,
            'date' => (string) DisplayTime::format($album->temp_password_expires_at),
        ]);
    }
}
