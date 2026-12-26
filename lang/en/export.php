<?php

// Export of all albums (D-450…D-452, ToS 7.4). Draft: checked by Sergej (Q-055).
return [
    'link' => 'Download all albums',
    'title' => 'Export of all albums',
    'back' => '← To albums',
    'lead' => 'Originals of all galleries in ZIP parts, and the data (albums, sections, file names, guest selections) as JSON. RAW files are not included: download them from the album. Galleries in the trash are not included either: restore them first.',
    'files' => 'Files',
    'new' => 'New export',
    'missing' => 'Not in the export',
    'submit' => 'Download all albums',
    'pending' => 'We are preparing it. We will email you when everything is ready – you can close this page.',
    'ready' => 'Ready. The links work until :until.',
    'data' => 'Data (JSON)',
    'data_hint' => 'The file contains guest email addresses: keep it safe.',
    'download' => 'Download',
    'rebuilding' => 'The album has changed: its ZIP is being prepared again and some photos may be missing here for now. Refresh the page later.',
    'blocked' => 'The blocked gallery “:title” is not included.',
    'changed' => 'The album has just changed, so this part no longer matches. Refresh the page in a few minutes.',
    'failed' => '“:title”: :count files could not be processed, so they are not in the ZIP. They are listed in the data file.',
    'too_soon' => 'You can ask for the next export on :date.',
    'email_required' => 'Your email and gallery address are needed first: without them galleries are not published and no ZIP is prepared.',
    'mail' => [
        'subject' => 'Your albums are ready to download',
        'text' => "The export of all your albums is ready. You can download it from your account until :until:\n\n:url",
    ],
];
