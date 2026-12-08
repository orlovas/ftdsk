<?php

// Guest-facing gallery copy in English (D-062, D-096). Key tree matches guest subtrees and keys of lang/lt/ftdsk.php.

return [

    'brand' => 'ftdsk',

    'report' => [
        'link' => 'Report',
    ],

    'blocked' => [
        'title' => 'Gallery unavailable',
        'guest' => 'This gallery is currently unavailable.',
    ],

    'gallery' => [
        'empty' => 'There are no photos in this gallery yet.',
        'count' => ':count photo|:count photos',
        'photo' => 'Photo :number',
        'by' => 'Photographer: :name',
        'instagram' => 'Instagram: @:name',
        'book' => 'Book a shoot',
        'position' => ':number / :count',
        'back' => '← All photos',
        'previous' => '← Previous',
        'next' => 'Next →',
        'neighbours' => 'Other photos',
        'save' => 'Original',
        'save_web' => 'Web size',
        'saving' => 'Preparing…',
        'save_ready' => 'Ready. Tap again',
        'zip' => [
            'lead' => 'All gallery photos in original quality in one ZIP archive.',
            'several' => 'All gallery photos in original quality, split into several ZIP archives. Download all of them.',
            'single' => 'ZIP archive',
            'part' => 'Part :number of :count',
            'download' => 'Download',
            'waiting' => 'Still preparing. This page refreshes on its own, or you can come back later.',
        ],
        'locked' => [
            'lead' => 'This gallery is password protected. Ask the photographer for the password.',
            'label' => 'Password',
            'submit' => 'Open',
            'wrong' => 'Incorrect password.',
            'too_many' => 'Too many attempts. Try again in :minutes min.',
        ],
        'closed' => 'This gallery is closed: the photographer is not sharing it right now.',
        'locale' => [
            'label' => 'Language',
            'lt' => 'LT',
            'en' => 'EN',
        ],
    ],

    'errors' => [
        'forbidden' => [
            'title' => 'Access denied',
            'text' => 'You cannot open this page.',
        ],
        'not_found' => [
            'title' => 'Page not found',
            'text' => 'This address does not exist or the gallery is no longer available.',
        ],
        'too_many_requests' => [
            'title' => 'Too many requests',
            'text' => 'Please wait a minute and try again.',
        ],
    ],

];
