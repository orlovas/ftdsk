<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use App\Support\Subdomains;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * robots.txt ir sitemap.xml. Statinio public/robots.txt nėra tyčia: Caddy jį atiduotų anksčiau už programą, o taisyklės
 * skiriasi pagal serverį – fotografo subdomene (galerijos) DI robotams draudžiama, pagrindiniame domene leidžiama visiems.
 * Paprastiems robotams subdomenas atviras: kitaip jie nepamatytų puslapių „noindex“. robots.txt yra prašymas, ne apsauga.
 */
final class SiteFilesController extends Controller
{
    public function robots(Request $request): Response
    {
        $lines = [];

        if (Subdomains::label($request->getHost()) !== null) {
            foreach ((array) config('ftdsk.robots.ai_user_agents') as $agent) {
                $lines[] = 'User-agent: '.$agent;
            }
            array_push($lines, 'Disallow: /', '', 'User-agent: *', 'Disallow:');
        } else {
            array_push($lines, 'User-agent: *', 'Disallow:');

            if (config('ftdsk.landing.enabled')) {
                array_push($lines, '', 'Sitemap: '.route('sitemap'));
            }
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Tik indeksuojami vieši puslapiai; kol pradinis puslapis išjungtas, tokių nėra. */
    public function sitemap(): Response
    {
        abort_unless((bool) config('ftdsk.landing.enabled'), 404);

        return response()->view('site.sitemap', [
            'pages' => [$this->page(Locales::homeRoute(...))],
            'defaultLocale' => Locales::default(),
        ], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * @param  callable(string): string  $routeName  maršruto vardas kalbai
     * @return array<string, string> kalba => adresas
     */
    private function page(callable $routeName): array
    {
        $urls = [];

        foreach (Locales::all() as $locale) {
            $urls[$locale] = route($routeName($locale));
        }

        return $urls;
    }
}
