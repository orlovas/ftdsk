<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Photo;
use App\Processing\RenderedPreview;
use App\Processing\ShareRenderer;
use App\Storage\PreviewStore;
use App\Storage\PreviewStoreUnavailable;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use UnexpectedValueException;

/**
 * Galerijos nuorodos paveikslai iš dabartinio viršelio (Album::coverAmong): „share“ – aiškus, „share-locked-{kalba}“ –
 * sulietas su užrašu galerijai su slaptažodžiu. Abu daromi iš karto, todėl pakeitus prieigą laukti nereikia; kalba –
 * paskyros, jai pasikeitus trūkstamas pridaromas. Saugomi kaip kiti variantai (PreviewStore ir previews eilutė),
 * todėl TrashPurger juos ištrina kartu su nuotrauka.
 */
final class ShareImages
{
    public const OPEN = 'share';

    public function __construct(
        private readonly PreviewStore $previews,
        private readonly ShareRenderer $renderer,
        private readonly PreviewWriter $writer,
        private readonly PhotoTransitions $transitions,
    ) {}

    public static function lockedVariant(string $locale): string
    {
        return 'share-locked-'.$locale;
    }

    /**
     * Ko dar neturi šis viršelis.
     *
     * @param  Photo  $cover  su įkeltomis previews
     * @return list<string>
     */
    public function missing(Album $album, Photo $cover): array
    {
        $needed = [self::OPEN, self::lockedVariant(self::localeOf($album))];

        return array_values(array_diff($needed, $cover->previews->pluck('variant')->all()));
    }

    /**
     * @throws PreviewStoreUnavailable
     * @throws UnexpectedValueException
     */
    public function prepare(Album $album): void
    {
        $cover = Album::coversOf(new EloquentCollection([$album]))->get($album->id);
        $missing = $cover === null ? [] : $this->missing($album, $cover);

        if ($cover === null || $missing === []) {
            return;
        }

        $view = $this->view($cover);

        foreach ($missing as $variant) {
            $label = $variant === self::OPEN ? null : resource_path('share/locked-'.self::localeOf($album).'.png');
            $rendered = new RenderedPreview($variant, $this->renderer->render($view, $label), 'jpg', 'image/jpeg');

            foreach ($this->writer->store($cover, [$rendered]) as $stored) {
                $this->transitions->addPreview($cover, $stored);
            }
        }
    }

    /** Kalba, kuria paveikslas ir kortelė: paskyros, nepasirinkta – numatytoji. */
    public static function localeOf(Album $album): string
    {
        return Locales::ofAccount($album->account) ?? Locales::default();
    }

    private function view(Photo $cover): string
    {
        $preview = $cover->previews->firstOrFail('variant', 'view');
        $contents = $this->previews->read($preview->key);

        // Nutrūkęs skaitymas neturi tapti pusiau pilku paveikslu, kurį žinučių programėlė įsimintų.
        if (strlen($contents) < $preview->bytes) {
            throw new PreviewStoreUnavailable('Reading '.$preview->key.' ended after '.strlen($contents).' bytes.');
        }

        if (strlen($contents) !== $preview->bytes || ! str_starts_with(hash('sha256', $contents), $preview->contentHash())) {
            throw new UnexpectedValueException('The view of photo '.$cover->id.' is not the one that was stored.');
        }

        return $contents;
    }
}
