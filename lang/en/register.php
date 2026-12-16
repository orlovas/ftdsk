<?php

// Open sign-up copy in English (D-316…D-319, G2). Keys match lang/lt/register.php.
return [
    'title' => 'Sign up',
    'lead' => 'Create an account and choose the address where clients will see your galleries. We\'ll email you a link: opening it confirms your account.',
    'email' => 'Email',
    'slug' => 'Address',
    'slug_hint' => 'Your galleries will be at :host/address/… 3 to 63 characters: lowercase Latin letters, digits and hyphens between them. Once your first gallery is published, you can\'t change the address.',
    'slug_taken' => 'This address is taken. If it\'s your unfinished sign-up, get a new link on the sign-in page.',
    'terms_before' => 'I agree to the',
    'terms_link' => 'terms',
    'submit' => 'Sign up',
    'have_account' => 'Already have an account? Sign in',
    'no_account' => 'No account yet? Sign up',
    'error' => [
        'terms' => 'You can\'t sign up without agreeing to the terms.',
        'expired' => 'The form has expired or was already sent. Check your details and press "Sign up" again.',
        'too_fast' => 'The form was sent too quickly. Check your details and press "Sign up" again.',
    ],
    'sent' => [
        'title' => 'Check your email',
        'text' => 'We sent a link to :email. Open it on this device within :minutes min and press the button to confirm your account.',
        'missing' => 'No email? Wait a few minutes and check your spam folder.',
        'again' => 'Enter a different address',
    ],
    'confirm' => [
        'title' => 'Confirm your email?',
        'lead' => 'Press the button to confirm :email and connect this device to your new account.',
        'button' => 'Confirm and continue',
    ],
    'mail' => [
        'subject' => 'Confirm your email for ftdsk',
        'lead' => 'To finish signing up for ftdsk, open this link on the device you\'ll be using:',
        'expires' => 'The link works for :minutes min and only once.',
        'ignore' => 'If you didn\'t sign up, you don\'t need to do anything: without this link the account won\'t be confirmed.',
    ],
    'admin' => [
        'registrations_day' => 'Sign-ups in the last 24 h',
        'registrations_waiting' => 'Sign-ups waiting for email confirmation',
    ],
];
