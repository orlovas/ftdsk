<?php

// Plan validity (LIM2). Draft (Q-055); keys match lang/lt/plan.php. The final lt and en texts are written by LIM5.
return [
    'mail' => [
        // lt has no plural forms ("d."), so the number of days stands alone: no "1 days".
        'subject' => 'Days until ftdsk+ ends: :days',
        'lead' => 'Your ftdsk+ is valid until :date.',
        'after' => 'After this date, new files will be uploaded under the free plan limits: up to :quota originals and up to :mb MB per file. Photos already uploaded stay visible.',
        'contact' => 'If you want to continue or have questions, write to: :email',
        'raw' => 'After the plan ends, we will keep the RAW files from these galleries for a limited time (days: :days), then erase them. Download them:',
    ],
    'raw_mail' => [
        'subject' => 'Days until RAW files are erased: :days',
        'lead' => 'Your ftdsk+ has ended. On :date we will erase the RAW files from these galleries (the photos stay):',
        'how' => 'To keep them, download them on a computer in Chrome or Edge: gallery → "RAW files". Or come back to ftdsk+.',
    ],
];
