<?php

// Guest-facing gallery copy in English (D-062, D-096). Key tree matches guest subtrees and keys of lang/lt/ftdsk.php.

return [

    'brand' => 'ftdsk',

    'report' => [
        'link' => 'Report',
        'title' => 'Report illegal content',
        'lead' => 'If you have seen illegal content in an ftdsk gallery, report it. We will review your report and write to the email address you provide with our decision.',
        'url' => 'Link to the gallery or photo',
        'category_label' => 'What kind of content is this',
        'category' => [
            'csam' => 'Child sexual exploitation',
            'copyright' => 'Copyright infringement',
            'privacy' => 'Privacy violation (e.g. intimate photos without consent)',
            'other' => 'Other',
        ],
        'explanation' => 'Why this content is illegal',
        'name' => 'Full name (optional)',
        'email' => 'Email',
        'email_hint' => 'Required, except for reports of child sexual exploitation.',
        'good_faith' => 'I have a good-faith belief that the information in this report is accurate and complete.',
        'submit' => 'Submit report',
        'sent' => 'Thank you, we have received your report. If you provided an email address, we have sent a confirmation there.',
        'contact' => 'For other inquiries: :email.',
        'error' => [
            'url' => 'Enter a link (up to 2048 characters).',
            'category' => 'Select what kind of content this is.',
            'explanation' => 'Explain why this content is illegal.',
            'explanation_max' => 'Explanation is too long: no more than :max characters.',
            'name' => 'Name is too long: no more than 200 characters.',
            'email' => 'Enter a valid email address.',
            'good_faith' => 'Confirm that the information is accurate and complete.',
        ],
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

    // Photographer address change in the cabinet (D-346). Draft English, to be reviewed in LOC2.
    'slug_change' => [
        'title' => 'Address',
        'lead' => 'Your galleries live at :host/address/… You can change the address until you have published a gallery.',
        'label' => 'Address',
        'hint' => ':min to :max characters: lowercase Latin letters without diacritics, digits and hyphens between them. Once your first gallery is published, the address can no longer be changed. The old address is released immediately, and a link you have already sent with the old address will stop working.',
        'save' => 'Save address',
        'saved' => 'Address changed.',
        'locked' => 'The address can no longer be changed: a gallery has been published and its link may already be with your clients.',
        'same' => 'This is already your address.',
    ],

];
