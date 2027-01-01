<?php

// Legal texts — English translation of lang/lt/legal.php (24-LEGAL-PROD.md, D-350, D-504).
// The Lithuanian text prevails. "Choose ftdsk+" matches lang/en/landing.php; billing.* buttons without EN stay in LT quotes.
return [
    'draft' => 'Draft',
    'translation_notice' => 'This is a translation. If the English and Lithuanian texts differ, the Lithuanian text applies.',
    'link_labels' => [
        'report' => 'ftd.sk/pranesti',
        'subprocessors' => 'ftd.sk/subtvarkytojai',
        'dpa' => 'Data Processing Agreement',
        'privacy' => 'Privacy Policy',
    ],
    'tos' => [
        'title' => 'ftdsk Terms of Service',
        'date_line' => 'Effective from :date.',
        'intro' => [],
        'blocks' => [],
        'sections' => [
            [
                'number' => '1',
                'title' => 'Parties and Definitions',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '1.1',
                        'text' => 'The ftdsk service (ftdsk.com and ftd.sk) is provided by :company, company code :code, registered office :address, Lithuania, email hello@jodians.com (hereinafter – [[b]]we[[/b]]).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '1.2',
                        'text' => '[[b]]User[[/b]] – a person who has created an ftdsk account (usually a photographer). [[b]]Guest[[/b]] – a person who opens a user\'s gallery via a link. [[b]]Consumer[[/b]] – a user who is a natural person using the service for non-business or non-professional purposes.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '1.3',
                        'text' => 'These terms, their annex "Data Processing Agreement" and the Privacy Policy form our entire agreement. Only adults may create an account and accept these terms.',
                    ],
                ],
            ],
            [
                'number' => '2',
                'title' => 'The Service',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '2.1',
                        'text' => 'ftdsk lets you upload photos, create galleries from them and share them with clients. The service is meant for delivering work to clients. It is not cloud storage or an archive backup, so keep originals with you as well.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '2.2',
                        'text' => 'Supported files: JPEG, HEIC, PNG, TIFF and GIF up to 25 MB. Videos are not supported. On the ftdsk+ plan, you can also upload RAW files (CR2, CR3, NEF, NRW, ARW, RAF, RW2, ORF, DNG, PEF) up to 200 MB each, up to 1 TB total per account, together with .xmp editing files up to 1 MB.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '2.3',
                        'text' => 'We store originals unchanged, with all metadata, in the European Union: in OVH storage in Poland, and a second copy in Hetzner storage in Germany. We store only one copy of RAW files, in OVH storage. Reduced preview copies without metadata are served by Bunny CDN from servers in the European Economic Area.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '2.4',
                        'text' => 'Gallery availability is on a best-effort basis. We do not offer a guaranteed uptime (SLA).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '2.5',
                        'text' => 'Every user receives an address name.ftd.sk. Some names are reserved. We may change or take back a name if it is misleading, infringes someone else\'s trademark or name, or is used for impersonation. We will notify you in advance, except in cases of obvious fraud.',
                    ],
                ],
            ],
            [
                'number' => '3',
                'title' => 'Plans and Pricing',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '3.1',
                        'text' => '[[b]]Free plan[[/b]] – 15 GB for originals, unlimited albums, up to 3 connected devices. Photos together with the trash (clause 7.6) and files that could not be uploaded or processed can take up to 30 GB; once this limit is reached, nothing new can be uploaded until space is freed. Galleries, slideshow, heart selection and downloading with a PIN code work on all plans.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.2',
                        'text' => '[[b]]ftdsk+[[/b]] – unlimited space for photos under the rules in section 4, RAW files under clause 2.2, unlimited number of connected devices. Price – €19.90 per month or €199 per year. :company is not registered for VAT; prices are final.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.3',
                        'text' => 'For invited users, ftdsk+ is free until 31 March 2028 (or until the date stated in the invitation). If their subscription continues uninterrupted after that, their price will not increase until 31 March 2030.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.4',
                        'text' => 'For users switching from Pixieset or Pic-Time, we credit full months already paid there, up to 12, upon providing a screenshot of the billing page or an invoice. This credit is granted once and cannot be combined with the offer in clause 3.3.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.5',
                        'text' => 'For now, we only sell ftdsk+ to buyers with an address in Lithuania. The free plan is available to everyone.',
                    ],
                ],
            ],
            [
                'number' => '4',
                'title' => 'Unlimited Space Rules',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '4.1',
                        'text' => '"Unlimited" means we do not limit the number, volume or traffic of photos you deliver to your clients, subject to clause 2.2. You do not pay extra for having many such photos, and your account is not restricted.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.2',
                        'text' => 'One ftdsk+ account is for one photographer\'s business. Your assistants (second photographer, retoucher) may use it. For studios and agencies with multiple photographers, we offer an individual arrangement.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.3',
                        'text' => 'Unlimited space does not cover, and the following are prohibited:',
                        'subitems' => [
                            [
                                'label' => 'a',
                                'text' => 'a personal or family archive that is not delivered to anyone (portfolios and samples for clients are allowed);',
                            ],
                            [
                                'label' => 'b',
                                'text' => 'hosting images for websites or online stores where ftdsk files are embedded elsewhere (sharing a link to a gallery is allowed);',
                            ],
                            [
                                'label' => 'c',
                                'text' => 'storing other photographers\' work and reselling space;',
                            ],
                            [
                                'label' => 'd',
                                'text' => 'more than one free account per person.',
                            ],
                        ],
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.4',
                        'text' => 'If an account violates clause 4.3, we will write to explain exactly what is wrong and give 30 days to fix it. If it is not fixed, new uploads are paused, but galleries keep working and nothing is deleted. We may block embedding on other websites immediately. If the violation continues, we may terminate the agreement, leaving 90 days to download everything.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.5',
                        'text' => 'We manually review accounts that upload more than 1 TB in 12 months or more than 300 GB in 30 days. This is not a limit, only a reason to check compliance with clause 4.3.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.6',
                        'text' => 'When moving old galleries from another service, you may upload up to 1 TB during the first 90 days after activating ftdsk+; clause 4.5 does not apply to such imports.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.7',
                        'text' => 'We do not limit the number of gallery visitors or traffic, including large public galleries (events, marathons). If traffic is generated by an attack or automated programs, we may temporarily reduce speed without closing the gallery.',
                    ],
                ],
            ],
            [
                'number' => '5',
                'title' => 'Ordering, Payment, Renewal and Invoices',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '5.1',
                        'text' => 'ftdsk+ is ordered in your account by pressing "Choose ftdsk+": you enter the buyer details and pay by card through the payment provider Stripe. We do not see or store card details.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.2',
                        'text' => 'The monthly plan is €19.90 per month; the yearly plan is €199 once a year. Payment is made in advance for each period.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.3',
                        'text' => 'If your ftdsk+ is still active (for example, a free period), the button "Choose ftdsk+" appears 30 days before it ends. You enter your card then, and the first payment is charged on the day your current ftdsk+ ends. Until that day, you can cancel the subscription without paying anything.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.4',
                        'text' => 'The plan renews automatically for the same period until you cancel it; the fee is charged at the start of the period. We send an email reminder 30 days before a yearly plan renews, stating the date and amount.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.5',
                        'text' => 'You can cancel the plan at any time in your account using the button "Cancel ftdsk+". Cancellation takes effect at the end of the paid period. You can change your card at any time; switching from the monthly plan to the yearly plan or vice versa takes effect at the end of the current period, without extra charges or refunds.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.6',
                        'text' => 'If charging the fee fails, we retry for up to 14 days and notify you by email; during that time ftdsk+ keeps working. If payment still fails, ftdsk+ ends and clause 7.2 applies. We do not pursue debt collection. You can order ftdsk+ again later under clause 5.1.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.7',
                        'text' => 'After each successful payment, we issue an invoice in Lithuanian, send it by email, and make it available to download in your account. An issued invoice is not altered; any error or refund is documented with a credit note.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.8',
                        'text' => 'If you dispute a payment with your bank, the subscription does not renew while the dispute is being reviewed. If the dispute is resolved against us, ftdsk+ ends immediately, and a new ftdsk+ can only be ordered by contacting us.',
                    ],
                ],
            ],
            [
                'number' => '6',
                'title' => 'Price Changes',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '6.1',
                        'text' => 'We notify you of a price change by email at least 60 days in advance. The new price applies from the next paid period. A yearly plan stays at the old price until its end.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '6.2',
                        'text' => 'If you do not agree with the new price, you may terminate the agreement before it takes effect without any penalty.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '6.3',
                        'text' => 'The price guarantee in clause 3.3 for invited users does not change.',
                    ],
                ],
            ],
            [
                'number' => '7',
                'title' => 'Termination and What Happens to Data',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '7.1',
                        'text' => 'You can cancel ftdsk+ at any time. The plan works until the end of the paid month or year; no refund is given for unused time, except under clause 8.2 and section 12.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.2',
                        'text' => 'We remind you by email 30 and 7 days before ftdsk+ ends and on the day it ends (if the plan does not renew automatically). When ftdsk+ ends (including a free period):',
                        'subitems' => [
                            [
                                'label' => 'a',
                                'text' => 'new files are uploaded under free plan limits, while already uploaded photos and galleries remain visible;',
                            ],
                            [
                                'label' => 'b',
                                'text' => 'connected devices remain; when connecting a new device, the least recently used ones are disconnected so that no more than 3 remain;',
                            ],
                            [
                                'label' => 'c',
                                'text' => 'we keep RAW files for another 90 days, warning you by email 30 and 7 days before, then we delete them; guests can no longer download them;',
                            ],
                            [
                                'label' => 'd',
                                'text' => 'after 90 days, we may delete photos that exceed the free plan\'s 15 GB limit. Before doing so, we will notify you by email and let you choose which albums to keep.',
                            ],
                        ],
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.3',
                        'text' => 'If you do not sign in to a free account for 24 months, we may delete it together with its photos after warning you by email. Guest visits do not count as activity.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.4',
                        'text' => 'You can download all albums (originals in ZIP parts and data in JSON format) with one button in your account, no more than once every 30 days; in the cases stated in clauses 4.4, 7.7 and section 8 – without this restriction. You can delete your account by writing to us from the account\'s email address; we fulfil the request within a month.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.5',
                        'text' => 'An account can be transferred to another person (for example, when selling a business) upon written request by both parties.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.6',
                        'text' => 'Deleted photos, RAW files and galleries are kept in the trash for 14 days, where you can restore them; after that they are permanently deleted, and disappear from all copies, including backups, no later than 60 days after deletion. If you restore RAW files from the trash after ftdsk+ ends, their deletion under clause 7.2 is postponed when needed until 14 days after the restoration, but by no more than 28 days in total. When less than 24 hours remain until the latest possible deletion date, RAW files can no longer be restored.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '7.7',
                        'text' => 'We may terminate the agreement if you seriously violate section 9 or, under the procedure in clause 4.4, clause 4.3. We will notify you by email and state the reasons; you have 90 days to download all albums.',
                    ],
                ],
            ],
            [
                'number' => '8',
                'title' => 'Closing the Service',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '8.1',
                        'text' => 'If we decide to close the service, we will notify you by email at least 90 days in advance. During that time, you will be able to download all albums.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '8.2',
                        'text' => 'The advance payment for a yearly plan is refunded proportionally for the remaining time.',
                    ],
                ],
            ],
            [
                'number' => '9',
                'title' => 'Content and Rules',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '9.1',
                        'text' => 'The photos you upload belong to you. You grant us only the right to store them, process them (create reduced copies and ZIP archives) and show them to the people you choose, to the extent needed to provide the service. We do not use your photos or galleries in our advertising without your separate written consent.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '9.2',
                        'text' => 'A small ftdsk mark is shown at the bottom of galleries.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '9.3',
                        'text' => 'By uploading photos, you confirm that you have the right to publish and share them, and that the people in the photos (especially children) have given the necessary consent or there is another legal basis.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '9.4',
                        'text' => 'It is forbidden to upload and distribute: other people\'s photos without the rights holder\'s permission; intimate photos without the consent of the people in them; any child sexual exploitation content; content inciting violence or hatred; other illegal content. Usage restrictions are set out in clause 4.3.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '9.5',
                        'text' => 'We do not pre-moderate content and do not check it with automated tools. We act upon receiving a report (section 10).',
                    ],
                ],
            ],
            [
                'number' => '10',
                'title' => 'Reports of Illegal Content and Moderation',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '10.1',
                        'text' => 'Anyone can report illegal content through the form ftd.sk/pranesti. The report includes the link, reason, name and email (optional when reporting child sexual exploitation) and a confirmation that the information is submitted in good faith.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '10.2',
                        'text' => 'We confirm receipt by email. A human makes the decision within 2 working days, and in obviously serious cases on the same day.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '10.3',
                        'text' => 'If a report is justified, we block the entire gallery: guests can no longer see it, but the files are not deleted. We email the gallery owner the reasons for the decision, and the reporter the decision.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '10.4',
                        'text' => 'A person who disagrees with the decision may reply to the email and we will review the decision. You can also contact the Digital Services Coordinator – Communications Regulatory Authority (Ryšių reguliavimo tarnyba, www.rrt.lt) – or go to court.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '10.5',
                        'text' => 'If we suspect an offence posing a threat to a person\'s life or safety, we inform law enforcement authorities.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '10.6',
                        'text' => 'Point of contact for users and authorities: hello@jodians.com, in Lithuanian and English. Security vulnerability reports: hello@jodians.com.',
                    ],
                ],
            ],
            [
                'number' => '11',
                'title' => 'Liability',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '11.1',
                        'text' => 'We store every original in two locations with different providers (RAW files in one) and make a daily database backup. Nevertheless, we do not guarantee complete preservation of data (clause 2.1).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '11.2',
                        'text' => 'For business clients, our liability is limited to the amount you paid in the 12 months before the loss occurred, and for free plan and free ftdsk+ users – to €100. We do not compensate indirect losses (lost revenue, reputational damage) or claims by third parties, such as your clients.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '11.3',
                        'text' => 'Clause 11.2 does not apply to damage caused intentionally or through gross negligence, and does not limit consumer rights that cannot be limited by law.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '11.4',
                        'text' => 'You are responsible for the content you upload and compensate our losses if a third party brings a claim against us because of it.',
                    ],
                ],
            ],
            [
                'number' => '12',
                'title' => 'Consumer Rights',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '12.1',
                        'text' => 'A consumer may withdraw from the ftdsk+ agreement within 14 days of concluding it, without giving a reason, in their account using the button "Withdraw within 14 days" or by writing to hello@jodians.com.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '12.2',
                        'text' => 'When ordering ftdsk+, the consumer requests that the service start immediately. Upon withdrawing within 14 days, the amount paid is refunded minus a proportional part for the days already provided; the money is refunded to the payment card within 14 days, and a credit note is issued. If withdrawn before the first payment (clause 5.3), nothing is charged.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '12.3',
                        'text' => 'When buying as a company or a self-employed person, clauses 12.1 and 12.2 do not apply.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '12.4',
                        'text' => 'Regarding a dispute, a consumer may contact the State Consumer Rights Protection Authority (Valstybinė vartotojų teisių apsaugos tarnyba, www.vvtat.lt).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '12.5',
                        'text' => 'Any provisions of these terms that conflict with consumer protection laws do not apply to consumers.',
                    ],
                ],
            ],
            [
                'number' => '13',
                'title' => 'Personal Data',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '13.1',
                        'text' => 'We process account and buyer data as a controller under the Privacy Policy.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '13.2',
                        'text' => 'We process the data of people in photos and guests as a processor on your behalf under the annex "Data Processing Agreement".',
                    ],
                ],
            ],
            [
                'number' => '14',
                'title' => 'Changes to the Terms',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '14.1',
                        'text' => 'We notify you of material changes by email at least 30 days before they take effect. If you disagree, you may terminate the agreement before they take effect and download all albums. Section 6 applies to price changes.',
                    ],
                ],
            ],
            [
                'number' => '15',
                'title' => 'Governing Law and Disputes',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '15.1',
                        'text' => 'The law of the Republic of Lithuania applies. Disputes are resolved by negotiation and, failing that, in Lithuanian courts.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '15.2',
                        'text' => 'A consumer remains protected by the mandatory laws of their country of residence and may bring a claim in the courts of their country.',
                    ],
                ],
            ],
        ],
    ],
    'privacy' => [
        'title' => 'ftdsk Privacy Policy',
        'date_line' => 'Effective from :date.',
        'intro' => [],
        'blocks' => [],
        'sections' => [
            [
                'number' => '1',
                'title' => 'Who We Are',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'Data controller – :company, company code :code, registered office :address, Lithuania. Contact: hello@jodians.com.',
                    ],
                    [
                        'type' => 'paragraph',
                        'text' => 'This policy applies to data we process as a controller: photographer accounts, purchases, content reports, website visitors. We process photos and guest data on the photographer\'s behalf – the Data Processing Agreement applies to them (section 7 explains this briefly for guests).',
                    ],
                ],
            ],
            [
                'number' => '2',
                'title' => 'What Data We Collect, Why and How Long We Keep It',
                'blocks' => [
                    [
                        'type' => 'table',
                        'headers' => ['Data', 'Purpose', 'Legal basis', 'How long we keep it'],
                        'rows' => [
                            ['Email, address ftd.sk/name and name.ftd.sk, profile (name, website, Instagram, booking link)', 'account, email sign-in, gallery delivery', 'performance of a contract (GDPR Art. 6(1)(b))', 'while the account exists; after deletion – up to 60 days in backups'],
                            ['Who recommended ftdsk (the address name of the photographer who did)', 'keeping track of referrals', 'legitimate interest (point (f))', 'while the account exists'],
                            ['Connected devices (browser details), sign-in and last-use time', 'security, device list in account, identifying inactive accounts, registration and invitation status', 'legitimate interest (point (f))', 'browser details – while the device is connected; sign-in and use time – while the account exists'],
                            ['Action log: important actions in the account and administration with IP address and browser details', 'security, investigation of disputes and violations', 'legitimate interest (point (f))', 'while the account exists'],
                            ['Album and file names, sizes', 'operation of the service and support', 'performance of a contract', 'while the album exists'],
                            ['Buyer data: full name or company name, company and VAT codes, address, country, consents, Stripe customer ID', 'ftdsk+ sales, invoices', 'performance of a contract; legal obligation (point (c))', 'while the account exists; in invoices – 10 years, including after account deletion'],
                            ['Payment card details', 'payment', 'performance of a contract', 'we do not receive them: they are processed only by Stripe'],
                            ['Content reports (name, email, content)', 'fulfilling Digital Services Act obligations', 'legal obligation (point (c))', '3 years from the decision'],
                            ['Unconfirmed registration', 'completing registration', 'entering into a contract', '7 days; if you request a new link – up to 30 days'],
                            ['Request to change account email', 'email change', 'performance of a contract', '30 days'],
                            ['Emails to us', 'replying', 'legitimate interest', 'as long as needed to reply, no longer than 2 years'],
                            ['Website visitors\' IP addresses in server logs', 'security, blocking attacks', 'legitimate interest', '30 days'],
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'text' => 'There is no automated decision-making or profiling. We do not sell data or use it for advertising.',
                    ],
                ],
            ],
            [
                'number' => '3',
                'title' => 'Who Receives the Data',
                'blocks' => [
                    [
                        'type' => 'list',
                        'items' => [
                            'Providers whose services we use: OVH (server and storage, EU), Hetzner (backups, Germany), Bunny (delivery of reduced copies, EEA only), Brevo (emails, EU), Stripe (card payments, Ireland). Full list: ftd.sk/subtvarkytojai.',
                            'Authorities – only when required by law.',
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'text' => 'Stripe may transfer some payment data to its group company in the US; such transfers are covered by EU Standard Contractual Clauses. We do not transfer other data outside the EEA. Our DNS provider Cloudflare does not process personal data.',
                    ],
                ],
            ],
            [
                'number' => '4',
                'title' => 'Cookies',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'We use only technical cookies without which sign-in, gallery passwords and language selection would not work (session, device, CSRF protection and language cookies). On the payment page, Stripe uses its own cookies for payment security. We have no analytics, advertising or tracking cookies, so we do not ask for consent.',
                    ],
                ],
            ],
            [
                'number' => '5',
                'title' => 'Your Rights',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'You have the right to access your data, rectify it, erase it, restrict processing, object to processing based on legitimate interest, and receive your data in a portable format (export of all albums with one button in your account). You can change your profile and buyer data yourself in your account. In other cases write to hello@jodians.com; we will reply within a month. If you believe we are violating your rights, you may file a complaint with the State Data Protection Inspectorate (Valstybinė duomenų apsaugos inspekcija, vdai.lrv.lt).',
                    ],
                ],
            ],
            [
                'number' => '6',
                'title' => 'Security',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'Originals are stored in the EU with two different providers; every copy is verified with a checksum. Database backups are encrypted. Administration is only possible with two-factor authentication, and every action is logged. The administrator cannot see photos.',
                    ],
                ],
            ],
            [
                'number' => '7',
                'title' => 'If You Are a Gallery Guest',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'The gallery was created by the photographer – they are the controller of your data (photos, email if you entered it, selections and downloads). ftdsk processes it on the photographer\'s behalf solely so that the gallery works. Only the photographer sees your email; ftdsk does not send you emails. Data is deleted together with the gallery or when the photographer deletes you from the guest list. For your data, contact the photographer; if you do not have their contact details, write to us and we will forward the request.',
                    ],
                ],
            ],
            [
                'number' => '8',
                'title' => 'Changes',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'We notify account holders of material changes to this policy by email 30 days in advance.',
                    ],
                ],
            ],
        ],
    ],
    'dpa' => [
        'title' => 'Data Processing Agreement',
        'date_line' => 'Effective from :date.',
        'intro' => [
            'This agreement is an annex to the ftdsk Terms of Service and is concluded between the user ([[b]]controller[[/b]]) and :company, company code :code ([[b]]processor[[/b]]), under Article 28(3) of the GDPR. It takes effect when the user accepts the terms and remains in force while the processor processes data on the controller\'s behalf.',
        ],
        'blocks' => [],
        'sections' => [
            [
                'number' => '1',
                'title' => 'Subject Matter, Nature and Purpose',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '1.1',
                        'text' => 'The processor stores photos and RAW files uploaded by the controller, creates their reduced copies and ZIP archives, shows galleries to persons chosen by the controller, and logs guest actions in galleries (email, marked photos, submitted selections and downloads).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '1.2',
                        'text' => 'The purpose is to provide the ftdsk service under the terms. Data is not processed for other purposes.',
                    ],
                ],
            ],
            [
                'number' => '2',
                'title' => 'Data Subjects and Categories',
                'blocks' => [
                    [
                        'type' => 'table',
                        'headers' => ['Data subjects', 'Data'],
                        'rows' => [
                            ['People in photos (clients, guests, children)', 'images; file metadata (date, camera, GPS, if present)'],
                            ['Gallery guests', 'email (if enabled by the controller; not verified), marked and submitted photos, download log, IP address in server logs'],
                        ],
                    ],
                    [
                        'type' => 'paragraph',
                        'text' => 'The processor does not intentionally collect special category data, but it may be present in photos. The controller is responsible for the lawfulness of processing such data.',
                    ],
                ],
            ],
            [
                'number' => '3',
                'title' => 'Duration and Deletion',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '3.1',
                        'text' => 'Data is processed while the agreement is in force and until the controller deletes it.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.2',
                        'text' => 'When the controller deletes a photo, RAW file or album, it immediately stops being visible to guests, is kept in the trash for 14 days, then deleted from the primary storage, second copy and CDN, and from database backups by rotation no later than 60 days after deletion. Backups are used for recovery only in the event of an emergency; after recovery, already deleted data is deleted again.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.3',
                        'text' => 'Guest emails, selections and download logs are kept while the album exists. The controller may delete a guest at any time.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.4',
                        'text' => 'Server logs with IP addresses are kept for 30 days.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '3.5',
                        'text' => 'After the agreement ends, the controller has 90 days to download all albums with one button (ZIP and JSON). After that, data is deleted under clause 3.2.',
                    ],
                ],
            ],
            [
                'number' => '4',
                'title' => 'Obligations of the Processor',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '4.1',
                        'text' => 'To process data only on documented instructions from the controller. The terms, this agreement and the controller\'s actions in the account (uploading, access settings, deletion) count as instructions.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.2',
                        'text' => 'To ensure that persons authorised to process the data have committed themselves to confidentiality. Persons maintaining the service see account metadata (email, album and file names, sizes), but not photos or links to them. Every such view is recorded in a log.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.3',
                        'text' => 'To apply the security measures in section 7.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.4',
                        'text' => 'To assist the controller in fulfilling data subjects\' rights (access, erasure, portability): by providing an export of all albums, a guest list and the ability to delete guests, and by fulfilling other requests within a month.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.5',
                        'text' => 'To notify the controller of a personal data breach without undue delay and no later than 48 hours after becoming aware of it.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.6',
                        'text' => 'To provide information necessary to demonstrate compliance with Article 28 of the GDPR and allow audits, with timing and scope agreed in advance, no more than once a year, at the controller\'s expense.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '4.7',
                        'text' => 'To immediately inform the controller if, in its opinion, an instruction infringes the GDPR.',
                    ],
                ],
            ],
            [
                'number' => '5',
                'title' => 'Subprocessors',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '5.1',
                        'text' => 'The controller gives general authorisation to engage subprocessors. The current list is published at ftd.sk/subtvarkytojai.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.2',
                        'text' => 'We notify you of a new or replaced subprocessor by email at least 30 days in advance. The controller may object during that time and, if no agreement can be reached, terminate the agreement and receive a proportional refund of the advance payment.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.3',
                        'text' => 'Agreements are in place with subprocessors imposing data protection obligations no less protective.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '5.4',
                        'text' => 'Data covered by this agreement is not transferred outside the EEA.',
                    ],
                ],
            ],
            [
                'number' => '6',
                'title' => 'Obligations of the Controller',
                'blocks' => [
                    [
                        'type' => 'item',
                        'number' => '6.1',
                        'text' => 'To have a legal basis for processing and sharing photos, including data of children and special categories.',
                    ],
                    [
                        'type' => 'item',
                        'number' => '6.2',
                        'text' => 'To inform data subjects under Articles 13–14 of the GDPR. If the guest email prompt is enabled, text prepared by the processor is shown next to the field stating that only the gallery\'s photographer sees the address, with a link to the privacy policy. The controller is responsible for any further use of guest email addresses (for example, for marketing).',
                    ],
                    [
                        'type' => 'item',
                        'number' => '6.3',
                        'text' => 'To keep sign-in links, passwords and PIN codes safe.',
                    ],
                ],
            ],
            [
                'number' => '7',
                'title' => 'Security Measures',
                'blocks' => [
                    [
                        'type' => 'list',
                        'items' => [
                            'Data centres in the EU, two independent providers for originals (one for RAW), checksum verification (SHA-256) of every copy.',
                            'Originals are unchanged; metadata and GPS are removed from reduced copies.',
                            'Connections only over HTTPS; download links are temporary (15 min. for an original, 6 hours for a ZIP part).',
                            'Gallery access modes: public by link (not indexed), password-protected, closed, temporary password; PIN code for downloading; attempt limits.',
                            'Administration: sign-in only with password and TOTP, action log, administrator cannot see photos; server access only by key and over a private network.',
                            'Daily database backups, encrypted (age), private key stored off-server; recovery is tested regularly.',
                            'Automatic security updates, intrusion blocking (CrowdSec).',
                        ],
                    ],
                ],
            ],
            [
                'number' => '8',
                'title' => 'Liability',
                'blocks' => [
                    [
                        'type' => 'paragraph',
                        'text' => 'Section 11 of the Terms of Service applies to the parties\' liability to the extent it does not conflict with Article 82 of the GDPR.',
                    ],
                ],
            ],
        ],
    ],
    'subprocessors' => [
        'title' => 'Subprocessors',
        'date_line' => 'Updated :date.',
        'intro' => [],
        'blocks' => [
            [
                'type' => 'paragraph',
                'text' => 'Process photos and guest data on the photographer\'s behalf (section 5 of the Data Processing Agreement):',
            ],
            [
                'type' => 'table',
                'headers' => ['Provider', 'Country', 'Purpose', 'Data location'],
                'rows' => [
                    ['OVH SAS', 'France', 'original and RAW storage, ZIP archives, server', 'Poland (storage), EU (server)'],
                    ['Hetzner Online GmbH', 'Germany', 'second copy of originals, encrypted database backups', 'Germany'],
                    ['BunnyWay d.o.o. (bunny.net)', 'Slovenia', 'storage of reduced copies and CDN', 'EEA only'],
                    ['Sendinblue SAS (Brevo)', 'France', 'emails (sign-in links, notifications to the photographer, invoices)', 'EU'],
                ],
            ],
            [
                'type' => 'paragraph',
                'text' => 'Process our data as controller (section 3 of the Privacy Policy):',
            ],
            [
                'type' => 'table',
                'headers' => ['Provider', 'Country', 'Purpose', 'Data'],
                'rows' => [
                    ['Stripe Payments Europe, Ltd.', 'Ireland', 'card payments, subscriptions', 'buyer email, name or company name, country, payment card details; some may be transferred to Stripe, Inc. (US) under EU Standard Contractual Clauses'],
                    ['Cloudflare, Inc.', 'US', 'domain DNS only', 'does not process personal data'],
                ],
            ],
            [
                'type' => 'paragraph',
                'text' => 'We notify you of a new subprocessor by email at least 30 days in advance.',
            ],
        ],
        'sections' => [],
    ],
];
