<?php

namespace Tests\Feature;

use App\Support\HelpArticle;
use App\Support\HelpLibrary;
use App\Support\HelpText;
use App\Support\Locales;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\TestCase;

/** Straipsnių pilnumas: kiekvienas abiem kalbomis, o tai, į ką jis rodo, egzistuoja (resources/help/README.md). */
class HelpContentTest extends TestCase
{
    public function test_every_topic_has_a_slug_and_a_name_in_every_language(): void
    {
        $library = new HelpLibrary;

        foreach (Locales::all() as $locale) {
            $slugs = [];

            foreach (array_keys($library->topics()) as $topic) {
                $slugs[] = $slug = $library->topicSlug($topic, $locale);
                $this->assertMatchesRegularExpression('/\A[a-z0-9-]+\z/', $slug);
                $this->assertTrue(app('translator')->hasForLocale('help.topics.'.$topic, $locale), $locale.': '.$topic);
            }

            $this->assertSame($slugs, array_unique($slugs));
        }
    }

    public function test_every_topic_has_its_tile_photo(): void
    {
        foreach ((new HelpLibrary)->topics() as $topic => $data) {
            $this->assertFileExists(public_path('img/landing/'.$data['photo'].'.webp'), $topic);
        }
    }

    public function test_every_file_is_an_article_of_a_known_topic(): void
    {
        $library = new HelpLibrary;
        $allowed = [];

        foreach (Locales::all() as $locale) {
            foreach (array_keys($library->topics()) as $topic) {
                $allowed[] = $locale.'/'.$library->topicSlug($topic, $locale);
            }
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('help'), FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen(resource_path('help')) + 1);

            if (in_array($relative, ['README.md', 'topics.php'], true)) {
                continue;
            }

            $this->assertContains(dirname($relative), $allowed, $relative);
            $this->assertMatchesRegularExpression('/\A[a-z0-9-]+\.md\z/', basename($relative), $relative);
        }
    }

    public function test_every_article_exists_in_every_language_in_the_same_place(): void
    {
        $library = new HelpLibrary;
        $all = [];

        foreach (array_keys($library->topics()) as $topic) {
            $places = [];

            foreach (Locales::all() as $locale) {
                $places[$locale] = array_values(array_map(
                    fn (HelpArticle $article): array => [$article->key, $article->order],
                    $library->articles($topic, $locale),
                ));
            }

            foreach ($places as $locale => $list) {
                $this->assertSame($places[Locales::default()], $list, $topic.': '.$locale.' – skiriasi „key“ arba „order“');
            }

            array_push($all, ...array_column($places[Locales::default()], 0));
        }

        $this->assertNotEmpty($all);
        $this->assertSame($all, array_unique($all), '„key“ kartojasi');
    }

    public function test_placeholders_links_and_images_of_every_article_exist(): void
    {
        foreach ($this->articles() as [$locale, $path, $article]) {
            $text = app(HelpText::class);
            // Nežinomas pakaitalas čia meta klaidą.
            $source = $text->fill(implode("\n", [$article->title, $article->lead, $article->body]), $locale);

            // Nė vienas pakaitalas nelieka tekste: praslydęs („iki:web_px“, „:Web_px“) matytųsi svečiui.
            $this->assertDoesNotMatchRegularExpression('/:[a-z_]/i', str_replace(['https:', 'mailto:'], '', $source), $path);

            preg_match_all('/(!?)\[[^\]]*\]\(\s*([^)\s]+)[^)]*\)/', $source, $links, PREG_SET_ORDER);

            foreach ($links as [, $image, $target]) {
                if (str_starts_with($target, 'https://')) {
                    continue;
                }

                if ($image === '!') {
                    $this->assertStringStartsWith('/img/help/', $target, $path);
                    $this->assertFileExists(public_path(ltrim($target, '/')), $path);
                } else {
                    $this->assertContains($target, $this->addresses(), $path.': nėra tokio puslapio');
                }
            }
        }
    }

    public function test_periods_and_limits_are_not_typed_by_hand(): void
    {
        foreach ($this->articles() as [, $path, $article]) {
            $this->assertDoesNotMatchRegularExpression(
                '/\d+([.,]\d+)?\s?(d\.|dien|days?\b|val\.|valand|hours?\b|min\b|min\.|minut|GB|MB|px|%|skaitmen|digits?\b)/iu',
                $article->title."\n".$article->lead."\n".$article->body,
                $path.': skaičius turi būti pakaitalas (README.md)',
            );
        }
    }

    public function test_placeholders_come_from_configuration(): void
    {
        config(['ftdsk.trash.days' => 21, 'ftdsk.zip.max_part_bytes' => 7 * 512 * 1024 * 1024]);
        $text = app(HelpText::class);

        $this->assertSame('21 d., https://ftd.sk:443, 10:00', $text->fill(':trash_days d., https://ftd.sk:443, 10:00', Locales::default()));
        $this->assertSame('3,5 GB', $text->fill(':zip_part_gb GB', Locales::default()));
    }

    public function test_an_unknown_placeholder_fails(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(':trash_weeks');

        app(HelpText::class)->fill('Po :trash_weeks savaičių', Locales::default());
    }

    public function test_html_and_unsafe_links_do_not_reach_the_page(): void
    {
        $html = app(HelpText::class)->html("<script>alert(1)</script>\n\n<b onclick=\"x()\">a</b> [b](javascript:alert(1))", Locales::default())->toHtml();

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    /**
     * @return list<array{string, string, HelpArticle}> kalba, kelias, straipsnis
     */
    private function articles(): array
    {
        $library = new HelpLibrary;
        $articles = [];

        foreach (Locales::all() as $locale) {
            foreach (array_keys($library->topics()) as $topic) {
                foreach ($library->articles($topic, $locale) as $slug => $article) {
                    $articles[] = [$locale, '/'.$locale.'/'.$library->topicSlug($topic, $locale).'/'.$slug, $article];
                }
            }
        }

        return $articles;
    }

    /**
     * @return list<string> visi pagalbos puslapiai: pradžia, temos su straipsniais ir straipsniai
     */
    private function addresses(): array
    {
        $paths = array_column($this->articles(), 1);

        return [...$paths, ...array_unique(array_map(dirname(...), $paths)), ...array_map(fn (string $locale): string => '/'.$locale, Locales::all())];
    }
}
