<?php

namespace App\Services;

use App\Enums\AccessMode;
use App\Models\Album;
use App\Support\DisplayTime;
use App\Support\GalleryLinks;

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
            : GalleryLinks::shared($account->slug, $album->slug);
        $published = $album->published_at !== null;
        // Tie patys skaičiai kaip albumų sąraše; keliamų ir apdorojamų svečiai nemato net paskelbtoje galerijoje.
        $counts = Album::withPhotoCounts()->findOrFail($album->id);
        $pending = (int) $counts->photos_uploading + (int) $counts->photos_processing > 0;
        // Be nė vienos paruoštos ar ruošiamos nuotraukos AlbumPublisher albumo nepaskelbs, todėl laukti nėra ko.
        $stuck = ! $published && ! $pending && (int) $counts->photos_ready === 0;
        $problems = (int) $counts->photos_problem > 0;
        $empty = $stuck && ! $problems;
        $nothingToShow = $stuck && $problems;
        $needsEmail = $url !== null && ! $published && ! $nothingToShow && $account->email === null;
        // Atvira arba su galiojančiu slaptažodžiu; kitaip svečias gautų „galerija uždaryta“.
        $open = $album->access_mode === AccessMode::Open || $this->guests->acceptsPassword($album);

        $state = match (true) {
            $url === null => 'no_address',
            $nothingToShow => 'nothing_to_show',
            $empty => $needsEmail ? 'empty_needs_email' : 'empty',
            $needsEmail => 'needs_email',
            ! $published => $open ? 'preparing' : 'preparing_closed',
            ! $open => 'closed',
            $pending => 'updating',
            $problems => 'incomplete',
            default => 'published',
        };

        return [
            'url' => $url,
            'state' => __('ftdsk.share.state.'.$state),
            'message' => $url !== null && $open && ! $empty && ! $nothingToShow ? $this->message($album, $url) : null,
            'needs_email' => $needsEmail,
            // Be el. pašto savaime niekas nepasikeis: naršyklė paklaus, kai fotografas grįš į skirtuką.
            'waiting' => $url !== null && ! $empty && ! $nothingToShow && ! $needsEmail && (! $published || $pending),
            'status_url' => route('app.albums.share', ['album' => $album->id]),
        ];
    }

    /**
     * Tekstas klientui pagal prieigos režimą. Slaptažodžio jame nėra: saugoma tik jo maiša. PIN – irgi tik paminimas: kartu su
     * nuoroda persiųstas jis nebesaugotų. Laikinas slaptažodis atsisiųsti neleidžia, todėl ten PIN neminimas.
     */
    private function message(Album $album, string $url): string
    {
        $text = (string) __('ftdsk.share.message.'.($album->access_mode ?? AccessMode::Open)->value, [
            'url' => $url,
            'date' => (string) DisplayTime::format($album->temp_password_expires_at),
        ]);

        return $album->download_pin_encrypted === null || $album->access_mode === AccessMode::Temporary
            ? $text
            : $text.' '.__('ftdsk.share.message_pin');
    }
}
