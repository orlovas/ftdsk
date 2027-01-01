<?php

namespace App\Http\Controllers;

use App\Http\GuestLocale;
use App\Support\HelpArticle;
use App\Support\HelpHost;
use App\Support\HelpLibrary;
use App\Support\HelpText;
use App\Support\Locales;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Pagalbos puslapiai (help.ftdsk.com) ir nuoroda į juos iš pagrindinio domeno. Kiekvienas puslapis perduoda `alternates` –
 * to paties puslapio kelią kiekviena kalba (kalbos perjungikliui).
 */
final class HelpController extends Controller
{
    /** „/“ pagalbos serveryje: į puslapį naršyklės kalba. Slapukų čia nėra, todėl sprendžia tik Accept-Language. */
    public function root(Request $request): RedirectResponse
    {
        $header = $request->header('Accept-Language');
        $locale = GuestLocale::fromAcceptLanguage(is_string($header) ? $header : null);

        return redirect()->away(HelpHost::url($locale))->setVary('Accept-Language');
    }

    public function home(HelpLibrary $library): View
    {
        $locale = app()->getLocale();
        $topics = [];

        foreach ($library->topics() as $topic => $data) {
            $topics[] = [
                'key' => $topic,
                'slug' => $data[$locale],
                'photo' => $data['photo'],
                'count' => count($library->articles($topic, $locale)),
            ];
        }

        return view('help.home', ['topics' => $topics, 'alternates' => $this->alternates(fn (string $other): string => $other)]);
    }

    public function topic(HelpLibrary $library, HelpText $text, string $topic): View
    {
        $locale = app()->getLocale();
        [$key, $articles] = $this->section($library, $topic);

        return view('help.topic', [
            'topic' => ['key' => $key, 'slug' => $topic],
            'articles' => array_map(fn (HelpArticle $article): array => [
                'slug' => $article->slug,
                'title' => $text->fill($article->title, $locale),
                'lead' => $text->fill($article->lead, $locale),
            ], $articles),
            'alternates' => $this->alternates(fn (string $other): string => $other.'/'.$library->topicSlug($key, $other)),
        ]);
    }

    public function article(HelpLibrary $library, HelpText $text, string $topic, string $article): View
    {
        $locale = app()->getLocale();
        [$key, $articles] = $this->section($library, $topic);
        $page = $articles[$article] ?? abort(404);

        return view('help.article', [
            'topic' => ['key' => $key, 'slug' => $topic],
            'title' => $text->fill($page->title, $locale),
            'lead' => $text->fill($page->lead, $locale),
            'body' => $text->html($page->body, $locale),
            'current' => $page->slug,
            'siblings' => array_map(fn (HelpArticle $other): string => $text->fill($other->title, $locale), $articles),
            'alternates' => $this->alternates(function (string $other) use ($library, $key, $page): string {
                $pair = $library->pair($page, $key, $other);

                return $other.'/'.$library->topicSlug($key, $other).($pair === null ? '' : '/'.$pair->slug);
            }),
        ]);
    }

    /** Gyvybės patikra pagalbos serveryje; veikia ir išjungus pagalbą. */
    public function up(): Response
    {
        return response('OK');
    }

    /** ftdsk.com/pagalba ir /help. */
    public function link(): RedirectResponse
    {
        abort_unless(HelpHost::enabled(), 404);

        return redirect()->away(HelpHost::url());
    }

    /**
     * Tema pagal adreso dalį; be straipsnių jos puslapio nėra.
     *
     * @return array{string, non-empty-array<string, HelpArticle>}
     */
    private function section(HelpLibrary $library, string $slug): array
    {
        $key = $library->topicKey(app()->getLocale(), $slug);
        $articles = $key === null ? [] : $library->articles($key, app()->getLocale());

        return $key === null || $articles === [] ? abort(404) : [$key, $articles];
    }

    /**
     * @param  Closure(string): string  $path
     * @return array<string, string> kalba => kelias pagalbos serveryje
     */
    private function alternates(Closure $path): array
    {
        return array_combine(Locales::all(), array_map($path, Locales::all()));
    }
}
