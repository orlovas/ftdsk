<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Support\AuthorCard;
use App\Support\GalleryLinks;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * Fotografo puslapis <vardas>.ftd.sk arba /{vardas}: vizitinė kortelė iš profilio. Puslapis yra tik įrašius vardą
 * (display_name), kitaip 404. Albumų, jų skaičiaus, datų ir el. pašto jame nėra, todėl ieškoma tik paskyros. Paieškos
 * sistemoms nerodomas, kaip ir galerijos.
 */
final class PhotographerController extends GalleryController
{
    public function __invoke(string $photographer): BaseResponse
    {
        $account = Account::query()->where('slug', $photographer)->first();

        if ($account === null || $account->display_name === null) {
            abort(404);
        }

        return $this->noindex(response()->view('gallery.photographer', [
            'author' => AuthorCard::of($account),
            'address' => GalleryLinks::current(),
        ]));
    }
}
