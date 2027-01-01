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
        'cta' => 'Open gallery',
        'caption' => 'How clients see the gallery cover on phone and desktop.',
        'credit' => 'Photo: Ruben Mavarez, Unsplash',
    ],

    'demos' => [
        'title' => 'Sample galleries',
        'lead' => 'Open one and see what your client will see.',
        'label' => 'Sample gallery',
        'types' => [
            'wedding' => 'Wedding',
            'family' => 'Family session',
            'event' => 'Business event',
            'product' => 'Product photography',
        ],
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
        'compare' => 'Compare the plans in full',
        'how_to_move' => 'How to move your galleries',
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

    'faq' => [
        'title' => 'Questions and answers',
        'items' => [
            'unlimited' => [
                'q' => 'What does “unlimited storage” mean?',
                'a' => 'With ftdsk+ we do not limit the number, size or traffic of the photos you deliver to clients. It does not cover a personal archive you share with no one, file hosting for websites, or reselling other photographers’ work. RAW files have a :raw_total limit.',
            ],
            'free' => [
                'q' => 'What is in the free plan?',
                'a' => 'You get :free and unlimited albums for free. Galleries open at name.ftd.sk and include favorites, slideshows and downloads with a PIN. You can connect up to :devices devices, and no card is required.',
            ],
            'ended' => [
                'q' => 'What happens to my photos if I stop paying?',
                'a' => 'They do not disappear right away: photos and galleries stay visible, and new uploads follow the free plan limits. After :days days we may delete what is above :free; we email you first and you choose which albums to keep. RAW files are kept for another :raw_days days, with warnings :notice_first and :notice_last days before they are deleted.',
            ],
            'account' => [
                'q' => 'Does my client need an account?',
                'a' => 'No, a link is enough. The gallery asks for an email address when your client marks the first favorite. In the gallery settings you can choose to ask for it on opening, or also before downloading.',
            ],
            'move' => [
                'q' => 'How do I move galleries from Pixieset or Pic-Time?',
                'a' => 'You download the archives from your current service and upload the folders to ftdsk, and we help. Months you have already paid for there are credited to ftdsk+, up to :months.',
            ],
            'formats' => [
                'q' => 'Which files can I upload?',
                'a' => 'JPEG, HEIC, PNG, TIFF and GIF up to :size. With ftdsk+ also RAW files up to :raw_each each, up to :raw_total in total. Video cannot be uploaded.',
            ],
            'storage' => [
                'q' => 'Where are photos stored, and does ftdsk replace my archive?',
                'a' => 'Originals are stored in the European Union, but ftdsk does not replace your archive. We keep two copies of originals, in Poland and Germany, and one copy of RAW files. Keep your originals yourself as well.',
            ],
            'missing' => [
                'q' => 'What does ftdsk not have?',
                'a' => 'ftdsk has no video, photo printing, store, watermarks or custom domains. Galleries open at name.ftd.sk.',
            ],
        ],
    ],

    'pricing_page' => [
        'title' => 'Pricing',
        'lead' => 'Two plans: free and ftdsk+. Prices are final – :company is not registered for VAT.',
        'rows' => [
            'month' => [
                'label' => 'Price per month',
                'free' => ':zero',
                'plus' => ':monthly',
            ],
            'year' => [
                'label' => 'Price per year',
                'free' => ':zero',
                'plus' => ':yearly (save :savings)',
            ],
            'storage' => [
                'label' => 'Photo storage',
                'free' => ':free',
                'plus' => 'Unlimited for photos you deliver to clients',
            ],
            'raw' => [
                'label' => 'RAW files',
                'free' => '–',
                'plus' => 'Up to :raw_total, single copy',
            ],
            'albums' => [
                'label' => 'Albums',
                'free' => 'Unlimited',
                'plus' => 'Unlimited',
            ],
            'devices' => [
                'label' => 'Connected devices',
                'free' => 'Up to :devices',
                'plus' => 'Unlimited',
            ],
            'address' => [
                'label' => 'Gallery address name.ftd.sk',
                'free' => '✓',
                'plus' => '✓',
            ],
            'hearts' => [
                'label' => 'Favorites and selection',
                'free' => '✓',
                'plus' => '✓',
            ],
            'slideshow' => [
                'label' => 'Slideshows',
                'free' => '✓',
                'plus' => '✓',
            ],
            'pin' => [
                'label' => 'Downloads with a PIN',
                'free' => '✓',
                'plus' => '✓',
            ],
            'copies' => [
                'label' => 'Two copies of originals in the EU',
                'free' => '✓',
                'plus' => '✓',
            ],
            'upload' => [
                'label' => 'Browser upload',
                'free' => '✓',
                'plus' => '✓',
            ],
        ],
        'credit' => [
            'title' => 'Already paying for Pixieset or Pic-Time?',
            'text' => 'We credit up to :months full months you have paid for in advance there: send us the invoice or a screenshot. Credited once, from the day ftdsk+ is activated, and not combined with invitation terms.',
        ],
        'ended' => [
            'title' => 'When ftdsk+ ends',
            'text' => 'Uploaded photos and galleries stay visible, and new uploads follow the free plan limits. We keep RAW files for another :raw_days days and then delete them, with warnings :notice_first and :notice_last days before.',
        ],
        'missing' => [
            'title' => 'What ftdsk does not have',
            'text' => 'Video, photo printing, a store, watermarks or custom domains.',
        ],
        'buyers' => [
            'title' => 'Who can buy',
            'text' => 'For now, we only sell ftdsk+ to buyers with a Lithuanian address. The free plan is for everyone.',
        ],
    ],

    'move' => [
        'title' => 'Move your galleries from Pixieset or Pic-Time',
        'lead' => 'For photographers who already have galleries in another service and do not want to pay twice.',
        'how' => 'How it works',
        'steps' => [
            'write' => [
                'title' => 'Write to us.',
                'text' => 'Tell us where your galleries are now and roughly how many photos you have.',
            ],
            'download' => [
                'title' => 'Download your archives.',
                'text' => 'From your current service to your computer.',
            ],
            'upload' => [
                'title' => 'Upload the folders.',
                'text' => 'Drag them into ftdsk in your browser. If you have questions, we will help.',
            ],
            'links' => [
                'title' => 'Send the new links.',
                'text' => 'Your clients will open the galleries at name.ftd.sk.',
            ],
        ],
        'blocks' => [
            'paid' => [
                'title' => 'Months already paid for',
                'text' => 'We credit up to :months full months: send an invoice or a screenshot showing the “paid until” date. Once; not combined with invitation terms.',
            ],
            'large' => [
                'title' => 'Large libraries',
                'text' => 'During the first :import_days days of ftdsk+ you can upload up to :import of older galleries.',
            ],
            'lost' => [
                'title' => 'What does not transfer',
                'text' => 'Old links, clients’ hearts and selections, gallery settings (passwords, PINs, covers) and videos.',
            ],
        ],
        'by_hand' => 'We move galleries by hand, so we do not promise a timeline in advance.',
        'write' => 'Write to us',
        'compare' => [
            'title' => 'ftdsk, Pixieset and Pic-Time: features',
            'feature' => 'Feature',
            'rows' => [
                'hearts' => [
                    'label' => 'Selection with hearts',
                    'ftdsk' => '✓',
                    'pixieset' => '✓',
                    'pictime' => '✓',
                ],
                'slideshow' => [
                    'label' => 'Slideshows',
                    'ftdsk' => '✓',
                    'pixieset' => '✓ (not in phone browsers)',
                    'pictime' => '✓',
                ],
                'password' => [
                    'label' => 'Gallery with a password or code',
                    'ftdsk' => '✓',
                    'pixieset' => '✓',
                    'pictime' => '✓',
                ],
                'raw' => [
                    'label' => 'RAW files',
                    'ftdsk' => 'ftdsk+, up to :raw_total',
                    'pixieset' => 'On higher-priced plans',
                    'pictime' => 'Not listed among upload formats',
                ],
                'lightroom' => [
                    'label' => 'Lightroom plugin',
                    'ftdsk' => 'Coming soon (ftdsk+)',
                    'pixieset' => '✓',
                    'pictime' => '✓',
                ],
                'video' => [
                    'label' => 'Video',
                    'ftdsk' => '–',
                    'pixieset' => 'On paid plans',
                    'pictime' => '✓',
                ],
                'print' => [
                    'label' => 'Print and store',
                    'ftdsk' => '–',
                    'pixieset' => '✓',
                    'pictime' => '✓',
                ],
                'watermark' => [
                    'label' => 'Watermarks',
                    'ftdsk' => '–',
                    'pixieset' => '✓',
                    'pictime' => 'On paid plans',
                ],
                'domain' => [
                    'label' => 'Custom domain',
                    'ftdsk' => '–',
                    'pixieset' => 'On paid plans',
                    'pictime' => 'On higher plans',
                ],
            ],
            'checked' => 'Checked on :date on each service’s own website.',
            'sources' => 'Sources:',
            'disclaimer' => 'ftdsk is not affiliated with Pixieset or Pic-Time; the names belong to their owners.',
        ],
    ],

    'final' => [
        'title' => 'You can upload your first gallery today.',
        'lead' => ':free free. No card required.',
        'cta' => 'Start free',
        'photo_alt' => 'Photographer with a backpack shooting the newlyweds dancing in a park',
    ],

    'footer' => [
        'move' => 'Move galleries',
        'company_country' => ':company, Lithuania',
        'terms' => 'Terms',
        'privacy' => 'Privacy',
        'report' => 'Report',
        'photo_credits' => 'Sample photos from Unsplash: Ruben Mavarez, Pedro Pulido, Ben Atkins, Diogo Ferrer, Leonardo Iribe, Pablo Heimplatz, Priscilla Du Preez, Hana El Zohiry, Mariah Krafft.',
    ],

];
