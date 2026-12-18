<?php

// Guest-facing gallery copy in English (D-062, D-096). Key tree matches guest subtrees and keys of lang/lt/ftdsk.php.

return [

    'brand' => 'ftdsk',

    'nav' => [
        'albums' => 'Albums',
        'devices' => 'Devices',
        'profile' => 'Profile',
        'trash' => 'Trash',
    ],

    'home' => [
        'title' => 'Photo galleries for photographers',
        'text' => 'Sign-up by invitation only.',
    ],

    // Account email change (D-208). Draft (Q-055).
    'email_change' => [
        'confirm' => [
            'title' => 'Change email?',
            'lead' => 'Your account email will be changed to :email. You will use it to sign in to ftdsk.',
            'devices' => 'All connected devices will be signed out: sign in again with the new email.',
            'button' => 'Change email',
        ],
        'done' => [
            'title' => 'Email changed',
            'text' => 'All devices are signed out. Sign in with the new email.',
        ],
        'unusable' => [
            'title' => 'Link not valid',
            'not_found' => 'There is no such link. Check that you copied all of it.',
            'expired' => 'The link has already been used, replaced by a newer one, or has expired.',
            'taken' => 'This email is already in use, so it cannot be set.',
        ],
        'changed_mail' => [
            'subject' => 'Your ftdsk account email was changed',
            'text' => 'The email of your ftdsk account was changed to a different address, and all connected devices were signed out.',
            'help' => 'If you did not do this, reply to this email right away.',
        ],
        'mail' => [
            'subject' => 'Confirm your new email for ftdsk',
            'lead' => 'A request was made to change the ftdsk account email to this address. To confirm, open the link:',
            'expires' => 'The link is valid for :hours h and works once.',
            'ignore' => 'If you did not request this, you do not need to do anything: the email will not change without confirmation.',
        ],
    ],

    'invite' => [
        'title' => 'Invitation to ftdsk',
        'lead' => 'Press the button and this device will be connected to your account. There is no sign-up form.',
        'button' => 'Start',
        'email_hint' => 'You will use this address to sign in on another device and to get emails about the end of ftdsk+.',
        'terms' => 'By pressing "Start" you agree to the',
        'devices_left' => 'Devices this link can still be used on: :count.',
        'computer_hint' => 'It is easier to upload photos from a computer. You can open the same link there too.',

        'unusable' => [
            'title' => 'Invitation not valid',
            'not_found' => 'There is no such invitation. Check that you copied the whole link.',
            'expired' => 'The invitation has expired. Ask for a new link.',
            'exhausted' => 'This link has already been used on all the devices it allows. Revoke one of them under "Devices" or ask for a new link.',
            'email_login' => 'This account is already signed in by email, so the invitation link no longer works. Connect the new device by email.',
        ],

        'in_app' => [
            'title' => 'Open the link in your browser',
            'text' => 'Instagram and Messenger open links in their own window, where sign-in is not kept. Copy the link and open it in Safari or Chrome.',
        ],
    ],

    'auth' => [
        'required' => [
            'title' => 'Sign-in required',
            'text' => 'This device is not connected to an account. Open your invitation link or sign in by email.',
        ],
    ],

    // Signing in on a new device with a link from an email (D-073).
    'login' => [
        'title' => 'Sign in',
        'link' => 'Sign in by email',
        'lead' => 'Enter the email you gave to ftdsk. We will send a link that connects this device to your account.',
        'send' => 'Send link',
        'sent' => [
            'title' => 'Check your email',
            'text' => 'If :email is an ftdsk account address, we have sent a sign-in link there. Open it on this device within :minutes min.',
            'missing' => 'No email? Wait a few minutes and check your spam folder.',
            'again' => 'Enter a different address',
        ],
        'confirm' => [
            'title' => 'Sign in on this device?',
            'lead' => 'Press the button and this device will be connected to the account :email.',
            'button' => 'Sign in',
            'replaces' => 'An account can have at most :max devices, so the least recently used one will be signed out: :device (last used :when).',
        ],
        'unusable' => [
            'title' => 'Link not valid',
            'not_found' => 'There is no such link. Check that you copied all of it.',
            'expired' => 'The link has already been used or has expired.',
            'again' => 'Get a new link',
        ],
        'mail' => [
            'subject' => 'Signing in to ftdsk',
            'lead' => 'To sign in to ftdsk, open this link on the device you want to connect:',
            'expires' => 'The link is valid for :minutes min and works once.',
            'ignore' => 'If you did not ask to sign in, you do not need to do anything: no one can sign in without this link.',
        ],
    ],

    // Album statuses: the same words everywhere (D-123).
    'status' => [
        'uploading' => 'Uploading',
        'processing' => 'Processing',
        'ready' => 'Ready',
        'two_copies' => 'Two copies',
    ],

    'profile' => [
        'title' => 'Profile',
        'lead' => 'Guests see these details at the end of each of your galleries. All fields are optional.',
        'display_name' => 'Name or studio name',
        'display_name_hint' => 'If empty, the address part of your gallery is shown.',
        'website' => 'Website',
        'website_hint' => 'For example, https://yourwebsite.com',
        'instagram' => 'Instagram',
        'instagram_hint' => 'Account name only, without @ and without a link.',
        'booking' => 'Link for booking a shoot',
        'booking_hint' => 'A page or form on your website. Guests open it with the "Book a shoot" button.',
        'save' => 'Save',
        'saved' => 'Saved.',
        'display_name_invalid' => 'Enter a name of up to :max characters on one line.',
        'website_invalid' => 'Enter a website address, for example https://yourwebsite.com',
        'instagram_invalid' => 'Enter only the Instagram account name: letters, digits, periods and underscores.',
        'booking_invalid' => 'Enter a link to a page, for example https://yourwebsite.com/booking. An email address or phone number will not work.',
    ],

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
            'expired' => 'The form has expired or was already sent, so the report was not sent. Check your details and press "Submit report" again.',
        ],
    ],

    'blocked' => [
        'title' => 'Gallery unavailable',
        'guest' => 'This gallery is currently unavailable.',
        'upload_forbidden' => 'Files cannot be uploaded to a blocked gallery.',
    ],

    'gallery' => [
        'raw' => [
            'lead' => 'Original camera files. Choose an empty folder – all files will be downloaded into it.',
            'start' => 'Download all into a folder',
            'unsupported' => 'RAW files can only be downloaded on a computer, in Chrome or Edge.',
            'count' => ':done of :total',
            'checking' => 'Getting the list…',
            'downloading' => 'Downloading. Keep this window open.',
            'retrying' => 'The connection dropped, trying again…',
            'offline' => 'No internet connection. The download resumes by itself.',
            'done' => 'All files downloaded.',
            'done_with_problems' => 'Finished, but not every file was downloaded. See the list below.',
            'exists' => 'the folder already has a different file with this name',
            'failed' => 'download failed, choose the same folder again',
            'disk' => 'Could not write to the disk. Check free space and choose the same folder again.',
            'error' => 'Something went wrong. Reload the page and choose the same folder again.',
            'unwritable' => 'this file could not be written to the folder',
            'pending' => 'Downloaded. Files still being checked: :count – choose the same folder again in a few minutes.',
            'empty' => 'There are no RAW files yet.',
        ],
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
        'slideshow' => [
            'start' => 'Slideshow',
            'title' => 'Slideshow',
            'close' => 'Close',
            'pause' => 'Pause',
            'play' => 'Play',
            'controls' => 'Slideshow controls',
            'interval' => 'Slide interval',
            'seconds' => ':seconds s',
            'scope' => 'Scope',
            'all' => 'All photos',
            'section' => 'This section',
            'error' => 'Could not load the photo.',
        ],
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
        'expired' => [
            'title' => 'This page has expired',
            'text' => 'Go back, reload the page and try again.',
        ],
        'server_error' => [
            'title' => 'Something went wrong',
            'text' => 'The error is on our side. Please try again in a few minutes.',
        ],
    ],

    // RAW (D-352). Juodraštis (Q-055).
    // A selection submitted by a guest: the letter to the photographer (F3). Draft (Q-055).
    'favorites' => [
        'mail' => [
            'subject' => 'A guest submitted a selection',
            'text' => 'In the gallery “:title” the guest :email submitted a selection: :count of :limit marked. The address is not verified. In your account: :url',
        ],
    ],

    'raw' => [
        'guests' => [
            'label' => 'Allow gallery guests to download RAW files',
            'hint' => 'Works only in galleries with a permanent password.',
            'save' => 'Save',
            'saved' => 'Saved.',
            'link' => 'Link for guests',
        ],
        'upload' => [
            'stopped' => 'The upload stopped: not every file was uploaded. Choose the same folder again.',
            'busy' => 'These files were not added: earlier ones are still uploading. Add them when the upload finishes.',
            'hint' => 'Drop a folder with RAW files or choose it. Camera RAW up to :mb MB and .xmp are accepted.',
            'count' => ':done of :total',
            'checking' => 'Checking what needs uploading…',
            'uploading' => 'Uploading',
            'keep_open' => 'Keep this window open until the upload finishes. If the connection drops, it resumes by itself.',
            'offline' => 'No internet connection. The upload resumes when it is back.',
            'done' => 'All files uploaded.',
            'done_with_problems' => 'Upload finished, but not every file was uploaded. See the list below.',
            'nothing_new' => 'No new files – everything is already uploaded.',
            'comparing' => 'Checking that stored files match: :done of :total',
            'done_unchecked' => 'Not every file was checked – do not erase them from the card. See the list below.',
            'nothing_found' => 'There are no RAW files among the selected ones.',
            'skipped' => 'Non-RAW files skipped: :count',
            'refresh' => 'Refresh the list',
            'server_down' => 'The server is not responding. Trying again – keep the tab open.',
            'error' => 'Something went wrong. Reload the page and choose the same folder again.',
            'too_many' => 'Too many files in the folder: at most :max.',
            'reason' => [
                'type' => 'wrong file type',
                'size' => 'the file is too large',
                'empty' => 'empty file',
                'name' => 'the file name is too long',
                'failed' => 'upload failed, choose the folder again',
                'rejected' => 'not accepted, choose the folder again',
                'different' => 'NOT uploaded: a different file with this name and size is already stored. Put this one (with its .xmp) into a subfolder and choose the folder again',
                'unverified' => 'NOT uploaded: the file could not be read, choose the folder again',
                'unchecked' => 'NOT checked: this name and size already exist, but the content is not compared yet. Choose the folder again later',
            ],
        ],
        'link' => 'RAW files',
        'title' => 'RAW files',
        'lead' => 'Original camera files.',
        'usage' => ':used of :limit used',
        'erase_after' => 'ftdsk+ has ended. These RAW files will be erased on :date – download them before then.',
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
