<?php

namespace Tests\Feature\Landing;

use App\Support\SlugPolicy;
use Tests\TestCase;

/** Viešų puslapių adresai negali tapti fotografo vardu: registracija atvira. */
class PublicPageNamesTest extends TestCase
{
    public function test_public_page_paths_cannot_be_taken_as_a_photographer_address(): void
    {
        foreach (['kainos', 'perkelti-galerijas'] as $name) {
            $this->assertSame(SlugPolicy::NAME, SlugPolicy::violation($name), $name);
        }
    }
}
