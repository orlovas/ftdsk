<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Ženklai (x-icon): komponentas rodo į public/img/icons.svg, o kiekvienas šablonų prašomas vardas ten yra –
 * praleistas simbolis naršyklėje būtų tiesiog tuščia vieta.
 */
class IconTest extends TestCase
{
    public function test_an_icon_is_hidden_from_screen_readers_and_points_into_the_sprite(): void
    {
        $html = Blade::render('<x-icon name="check" class="more" />');

        $this->assertStringContainsString('class="icon more"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString(asset('img/icons.svg').'?v=', $html);
        $this->assertStringContainsString('#i-check"', $html);
    }

    public function test_every_icon_a_view_asks_for_is_in_the_sprite(): void
    {
        $sprite = simplexml_load_file(public_path('img/icons.svg'));
        $this->assertNotFalse($sprite);

        $known = [];
        foreach ($sprite->symbol as $symbol) {
            $known[] = (string) $symbol['id'];
        }
        $this->assertNotSame([], $known);

        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all('/<x-icon\b[^>]*>/', $view->getContents(), $tags);

            foreach ($tags[0] as $tag) {
                // Vardas turi būti įrašytas tiesiai: kintamo (:name) šis testas patikrinti negalėtų.
                $this->assertMatchesRegularExpression('/\sname=(["\'])[a-z0-9-]+\1/', $tag, $view->getRelativePathname());
                preg_match('/\sname=["\']([a-z0-9-]+)/', $tag, $name);
                $this->assertContains('i-'.$name[1], $known, $view->getRelativePathname().': '.$tag);
            }
        }
    }
}
