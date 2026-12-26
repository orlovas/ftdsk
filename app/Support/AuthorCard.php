<?php

namespace App\Support;

use App\Models\Account;

/**
 * Fotografo duomenys, kuriuos mato svečiai (D-121): galerijos pabaigoje ir jo puslapyje. Kas neįrašyta – null. Nuorodos
 * dar kartą praeina PublicLink: net jei duomenų bazėje atsidurtų svetima schema (javascript:, data: ...), į puslapį ji
 * nepateks.
 */
final class AuthorCard
{
    /**
     * @return array{name: string|null, website: string|null, website_label: string|null, instagram: string|null, instagram_url: string|null, booking: string|null}
     */
    public static function of(Account $account): array
    {
        $website = PublicLink::address($account->website_url);
        $instagram = PublicLink::instagramName($account->instagram);

        return [
            'name' => $account->display_name,
            'website' => $website,
            'website_label' => $website === null ? null : PublicLink::host($website),
            'instagram' => $instagram,
            'instagram_url' => $instagram === null ? null : PublicLink::instagramAddress($instagram),
            'booking' => PublicLink::address($account->booking_url),
        ];
    }
}
