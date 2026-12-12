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
        'sections' => 'Sections',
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
            'lead_web' => 'All gallery photos in web size in one ZIP archive.',
            'several_web' => 'All gallery photos in web size, split into several ZIP archives. Download all of them.',
            'size' => 'Photo size',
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

    'slug' => [
        'length' => 'The address part must be :min to :max characters.',
        'format' => 'The address part can only contain lowercase Latin letters, digits and hyphens between them.',
        'reserved' => 'This word is reserved by the system.',
        'taken' => 'This address part is already taken.',
        'missing' => 'No --slug given: without an address part, this account can\'t publish galleries.',
        'change_title' => 'Address',
        'change_lead' => 'Your galleries are available at :host/address/… You can change the address until you publish your first gallery.',
        'change_label' => 'Address part',
        'change_hint' => ':min to :max characters: lowercase letters without diacritics, digits and hyphens between them. Once your first gallery is published, you can\'t change the address. The old address is released immediately.',
        'change_warning' => 'After you change the address, links you shared earlier will stop working.',
        'change_save' => 'Save address',
        'change_saved' => 'Address changed.',
        'change_locked' => 'The address can no longer be changed: a gallery has been published and clients may have its link.',
        'change_same' => 'This is already your address.',
    ],

    'email' => [
        'label' => 'Email',
        'hint' => 'Galleries will be published once you add your email. You\'ll need it to sign in on another device.',
        'save' => 'Save',
        'invalid' => 'Enter a valid email address.',
        'taken' => 'This email is already in use.',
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

    // RAW (D-352). Juodraštis (Q-055).
    'raw' => [
        'link' => 'RAW files',
        'title' => 'RAW files',
        'lead' => 'Original camera files. Gallery guests do not see them.',
        'usage' => ':used of :limit used',
        'empty' => 'This gallery has no RAW files.',
        'refused' => 'These files were not uploaded: not RAW, or the upload was interrupted. Choose the folder again.',
        'confirm' => 'I understand: the selected files will be moved to the trash.',
        'not_confirmed' => 'Tick the box to confirm.',
        'none_selected' => 'No file selected.',
        'delete_selected' => 'Delete selected',
        'deleted' => 'Files moved to the trash: :count. Days to restore them: :days.',
        'restored' => 'Files restored: :count',
        'in_album' => ':title – deleted RAW files: :count',
        'no_space' => 'Not enough space for RAW files: it is counted separately from photos. Free some RAW space and try again.',
        'plus_only' => 'RAW files are part of ftdsk+ only.',
        'quota' => 'The RAW files do not fit within the limit (:limit). Used :used, trying to upload :requested.',
    ],
];
