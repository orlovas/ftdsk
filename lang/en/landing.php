<?php

// Landing page copy in English (reviewed by Sergej alongside the Lithuanian original).

return [

    'meta' => [
        'title' => 'ftdsk — Photo galleries for photographers',
        'description' => 'Unlimited gallery storage for :price a month. Favorites, slideshows, and downloads with a PIN.',
    ],

    'cta' => [
        'start_free' => 'Start free',
        'start_short' => 'Start free',
    ],

    'nav' => [
        'label' => 'Main navigation',
        'sample' => 'Sample',
        'features' => 'Features',
        'pricing' => 'Pricing',
        'switch_lang' => 'LT',
        'login' => 'Sign in',
    ],

    'hero' => [
        'kicker' => 'Photo galleries for photographers',
        'title_line_1' => 'Unlimited gallery storage.',
        'title_line_2' => ':price a month.',
        'unlimited_note' => 'For photos you deliver to clients.',
        'lead' => 'ftdsk is a service photographers use to deliver photos to clients: you upload a shoot and send a link, and your client views it, picks favorites with a heart and downloads the originals.',
        'cta_secondary' => 'Sample gallery',
        'note' => ':free free, no card required',
    ],

    'cover' => [
        'alt' => 'Guests lifting the newlyweds in the air surrounded by photographer flashes',
        'photographer' => 'Photographer Austėja Kairė',
        'album' => 'Rūta and Mantas',
        'meta' => '14 June 2026, Trakai',
        'cta' => 'Open gallery',
        'caption' => 'How clients see the gallery cover on phone and desktop.',
        'credit' => 'Photo: Ruben Mavarez, Unsplash',
    ],

    'sample' => [
        'title' => 'Clients select and download on their own.',
        'lead' => 'The couple marks their favorite photos with a heart, and you see their selection to know what to retouch. They download the whole gallery as ZIP files using the PIN you share.',
        'album' => 'Rūta and Mantas',
        'photos' => [
            'g_lift' => 'Bride lifted up in the middle of the dance circle, black and white',
            'g_table' => 'Friends laughing at the dinner table',
            'g_champ' => 'Newlyweds opening champagne beside a stone wall',
            'g_dip' => 'Groom kissing the bride in a meadow, black and white',
            'g_shoe' => 'Guest holding a shoe up above the crowd, black and white',
            'g_confetti' => 'Confetti falling over wedding guests',
            'g_hands' => 'Holding hands in the wind by the sea',
            'g_walk' => 'Couple walking through tall grass',
            'cliff' => 'Newlyweds on a cliff with the photographer in the foreground',
        ],
    ],

    // The album screen of the account; button and setting labels come from the real screen (ftdsk, guests, pin).
    'album' => [
        'title' => 'Your album on one screen.',
        'lead' => 'Sections, guest selections, access and the PIN sit next to the photos.',
        'label' => 'Album screen in the photographer’s account',
        'ceremony' => 'Ceremony',
        'party' => 'Party',
    ],

    'access' => [
        'title' => 'You decide who sees each gallery.',
        'modes' => [
            ['title' => 'Open', 'text' => 'Anyone with the link can open it. Convenient for wedding guests.'],
            ['title' => 'Password protected', 'text' => 'Only those who have the password you shared.'],
            ['title' => 'Closed', 'text' => 'Visible only to you while the gallery is being prepared.'],
            ['title' => 'Temporary password', 'text' => 'Show your work to a prospective client and revoke access once the conversation ends.'],
        ],
    ],

    'features' => [
        'title' => 'What you get with ftdsk',
        'phone_label' => 'Gallery on phone',
        'phone_title' => 'Gintarė’s family',
        'phone_meta' => 'September, Kaunas Lagoon',
        'items' => [
            'subdomain' => [
                'title' => 'Your own address',
                'text' => 'Galleries open under your name: name.ftd.sk.',
            ],
            'lightroom' => [
                'title' => 'Upload from Lightroom',
                'note' => 'ftdsk+ · coming soon',
                'text' => 'Export straight into a gallery, without intermediate folders.',
            ],
            'originals' => [
                'title' => 'Unaltered originals',
                'text' => 'JPEG, HEIC, PNG, TIFF and GIF up to :mb MB. Each file stays exactly as you uploaded it, with metadata.',
            ],
            'languages' => [
                'title' => 'Lithuanian and English',
                'text' => 'Guests see the gallery in their own language.',
            ],
        ],
    ],

    'trust' => [
        'title' => 'How your photos are stored',
        'rows' => [
            'two_copies' => [
                'title' => 'Two copies',
                'text' => 'Every original is kept with two separate providers, and each copy is verified by checksum. RAW files are stored as a single copy only.',
            ],
            'eu_only' => [
                'title' => 'EU only',
                'text' => 'Originals are stored in the EU — OVH (Warsaw, Poland) and Hetzner (Germany).',
            ],
            'yours' => [
                'title' => 'Your originals',
                'text' => 'Files are never altered, all albums can be downloaded with one click; if the service ever closes, :days days to download.',
            ],
            'company' => [
                'title' => 'Lithuanian company',
                'code' => 'Company code :code',
                'invoice' => 'Invoice in Lithuanian.',
            ],
        ],
    ],

    'pricing' => [
        'title' => 'Pricing',
        'free' => [
            'name' => 'Free',
            'items' => [
                ':free storage',
                'Unlimited albums',
                'Gallery address name.ftd.sk',
                'Browser upload',
                'Favorites, slideshows and downloads with a PIN',
            ],
            'cta' => 'Start free',
        ],
        'plus' => [
            'name' => 'ftdsk+',
            'per_month' => 'a month',
            'yearly' => 'or :yearly a year, save :savings',
            'yearly_only' => 'or :yearly a year',
            'unlimited' => 'Unlimited photo storage',
            'includes_free' => 'Everything in the free plan',
            'cta' => 'Choose ftdsk+',
            'raw' => 'RAW files up to :size',
            'raw_note' => 'RAW files are stored as a single copy.',
            'buy_from' => 'ftdsk+ will be available to buy from :month :year.',
        ],
        'notes' => [
            'ended_title' => 'When ftdsk+ ends:',
            'ended_text' => 'after :days days we may delete photos above :free. We will email you first and let you choose which albums to keep.',
            'migrate_title' => 'Already using Pixieset or Pic-Time?',
            'migrate_text' => 'We will credit up to :months months you have already paid for there and help move your galleries.',
            'invite_title' => 'Got an invite?',
            'invite_text' => 'ftdsk+ is free for you until :date.',
            'lithuania_only' => 'For now, we only sell ftdsk+ to buyers in Lithuania. The free plan is for everyone.',
        ],
    ],

    'final' => [
        'title' => 'You can upload your first gallery today.',
        'lead' => ':free free. No card required.',
        'cta' => 'Start free',
        'photo_alt' => 'Photographer with a backpack shooting the newlyweds dancing in a park',
    ],

    'footer' => [
        'company_country' => ':company, Lithuania',
        'terms' => 'Terms',
        'privacy' => 'Privacy',
        'report' => 'Report',
        'photo_credits' => 'Sample photos from Unsplash: Ruben Mavarez, Pedro Pulido, Ben Atkins, Diogo Ferrer, Leonardo Iribe, Pablo Heimplatz, Priscilla Du Preez, Hana El Zohiry, Mariah Krafft.',
    ],

];
