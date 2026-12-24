{{-- Atrinktų nuotraukų ir skyriaus atsisiuntimo langas (selection.js, D-442, D-361). Be JS mygtukai ir langas paslėpti. --}}
@php
    $missingWeb = [];
    $sectionsInfo = [];

    foreach ($tiles as $tile) {
        if (! $tile['web']) {
            $missingWeb[] = $tile['id'];
        }

        $sectionName = (string) $tile['section'];

        if ($sectionName === '') {
            continue;
        }

        if (! isset($sectionsInfo[$sectionName])) {
            $sectionsInfo[$sectionName] = ['count' => 0, 'originalBytes' => 0, 'webBytes' => 0, 'allWeb' => true];
        }

        $sectionsInfo[$sectionName]['count']++;
        $sectionsInfo[$sectionName]['originalBytes'] += (int) ($tile['bytes'] ?? 0);

        if ($tile['web']) {
            $sectionsInfo[$sectionName]['webBytes'] += (int) ($tile['webBytes'] ?? 0);
        } else {
            $sectionsInfo[$sectionName]['allWeb'] = false;
        }
    }

    $selectionConfig = [
        'urls' => [
            'manifest' => App\Support\GalleryLinks::route('gallery.selection', ['photographer' => $photographer, 'gallery' => $album->slug]),
            'original' => App\Support\GalleryLinks::route('gallery.photo.download', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => '__PHOTO__']),
            'web' => App\Support\GalleryLinks::route('gallery.photo.web', ['photographer' => $photographer, 'gallery' => $album->slug, 'photo' => '__PHOTO__']),
        ],
        'zipModuleUrl' => asset('js/vendor/client-zip.js'),
        'archiveName' => $album->slug,
        'webPx' => (int) config('ftdsk.processing.variants.web.size'),
        'shareLockMs' => (int) config('ftdsk.download.share_lock_ms'),
        'locale' => app()->getLocale(),
        'missingWeb' => $missingWeb,
        'sections' => $sectionsInfo,
        'texts' => __('ftdsk.gallery.selection') + [
            'open' => __('ftdsk.gallery.download_menu'),
            'loading' => __('ftdsk.gallery.pin.checking'),
            'close' => __('ftdsk.gallery.pin.close'),
            'cancel' => __('guests.gallery.cancel'),
            'reload' => __('guests.gallery.reload'),
            'original_label' => __('ftdsk.gallery.zip.note_original'),
            'web_px_note' => __('ftdsk.gallery.zip.note_web'),
        ],
    ];
@endphp
<dialog class="dialog dialog--pin" id="selection-dialog" aria-labelledby="selection-title">
    <div class="dialog__body">
        <h2 class="dialog__title display-font" id="selection-title" tabindex="-1"></h2>
        <p class="muted" id="selection-meta" hidden></p>
        <p id="selection-note" hidden></p>
        <div class="gallery__sizes selection__sizes" id="selection-sizes" role="group" aria-label="{{ __('ftdsk.gallery.zip.size') }}" hidden>
            <button class="zip__size selection__size" type="button" id="selection-size-original" data-selection-size="original" aria-pressed="true">
                <span class="zip__size-name">{{ __('ftdsk.gallery.save') }}</span>
                <span class="muted small" id="selection-original-note"></span>
            </button>
            <button class="zip__size selection__size" type="button" id="selection-size-web" data-selection-size="web" aria-pressed="false">
                <span class="zip__size-name">{{ __('ftdsk.gallery.save_web') }}</span>
                <span class="muted small" id="selection-web-note"></span>
            </button>
        </div>
        <div class="selection__progress" id="selection-progress" hidden>
            <p role="status" id="selection-progress-text"></p>
            <div class="meter"><div class="meter__fill" id="selection-fill"></div></div>
        </div>
        <p class="error" id="selection-error" role="alert" hidden></p>
        <p class="muted small" id="selection-notice" role="status" hidden></p>
        <div class="actions selection__actions">
            <button class="button" type="button" id="selection-primary"></button>
            <button class="link link--button" type="button" id="selection-secondary">{{ __('guests.gallery.cancel') }}</button>
        </div>
    </div>
</dialog>
<script type="application/json" id="selection-config">@json($selectionConfig)</script>
<script src="{{ asset('js/selection-zip.js') }}" defer></script>
<script src="{{ asset('js/selection.js') }}" defer></script>
