<?php

// The "Guests" page in the account. Keys match lang/lt/guests.php.
return [
    'link' => 'Guests and selections',
    'title' => 'Guests',
    'back' => 'Back to the gallery',
    'saved' => 'Saved.',
    'none' => 'No guests yet: they appear when they mark a photo.',
    'unverified' => 'address not verified',
    'marked' => 'Marked: :count',
    'marked_of' => 'Marked: :count of :limit',
    'submitted' => 'Submitted :when',
    'deleted' => 'Deleted photos: :count',
    'files' => 'File names',
    'downloaded' => [
        'photo' => 'Originals downloaded: :count',
        'web' => 'Web size downloaded: :count',
        'zip' => 'Downloaded a ZIP',
        'raw' => 'RAW files downloaded: :count',
    ],
    'reopen' => 'Allow changes',
    'delete' => 'Delete guest',
    'delete_warning' => 'The address, marks and download records will be deleted. This cannot be undone.',
    'delete_confirm' => 'Yes, delete',
    'invalid_limit' => 'The number of photos is from 1 to :max.',
    'invalid_instruction' => 'The note can be at most :max characters.',
    'request' => [
        'title' => 'Ask for a selection',
        'hint' => 'We do not email the guest: send them the gallery link yourself and ask them to enter this address.',
        'email' => 'Guest email',
        'limit' => 'How many photos to choose',
        'instruction' => 'Note for the guest (optional)',
        'save' => 'Save',
    ],
    'ask' => [
        'title' => 'When to ask for the guest email',
        'entry' => 'When the gallery is opened',
        'action' => 'When they first mark a photo',
        'download' => 'Before any download (and when they first mark a photo)',
        'save' => 'Save',
    ],
];
