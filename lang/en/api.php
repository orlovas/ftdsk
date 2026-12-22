<?php

return [
    'errors' => [
        'unauthorized' => 'The token is not valid. Create a new one in ftdsk, on the “Lightroom” page.',
        'not_found' => 'No such address, album or photo.',
        'method_not_allowed' => 'This address does not accept such a request.',
        'invalid_request' => 'The request is not valid.',
        'section_exists' => 'A section with this name already exists.',
        'plan_required' => 'Uploading through the plugin needs ftdsk+.',
        'album_blocked' => 'Files cannot be uploaded to a blocked gallery.',
        'unsupported_format' => 'Files of this format cannot be uploaded.',
        'empty_file' => 'The file is empty.',
        'file_too_large' => 'The file is too large.',
        'quota_exceeded' => 'There is no room left in the account.',
        'extension_mismatch' => 'A photo can only be replaced by a file of the same format.',
        'checksum_mismatch' => 'The storage holds other content. Upload the file again.',
        'upload_failed' => 'The upload failed. Upload the file again.',
        'storage_unavailable' => 'The storage does not answer. Try again later.',
        'rate_limited' => 'Too many requests. Wait a minute and try again.',
        // Guest favourites in a gallery (docs/favorites.md).
        'email_required' => 'Enter your email to mark photos.',
        'download_email_required' => 'Enter your email to download photos.',
        'download_pin_required' => 'Enter the PIN to download photos.',
        'invalid_email' => 'Check the email address.',
        'favorites_unavailable' => 'Photos cannot be marked in this gallery.',
        'guests_full' => 'This gallery cannot take new guests. Write to the photographer.',
        'list_submitted' => 'The selection is already submitted. The photographer can reopen it.',
        'limit_reached' => 'Too many photos are marked. Remove some marks.',
        'nothing_marked' => 'Mark at least one photo.',
        'no_list' => 'The photographer did not ask this address for a selection.',
    ],
];
