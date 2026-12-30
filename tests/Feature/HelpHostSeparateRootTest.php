<?php

namespace Tests\Feature;

/** Tie patys reikalavimai, kai galerijų domenas atskiras nuo programos (kaip ftd.sk ir ftdsk.com). */
class HelpHostSeparateRootTest extends HelpHostTest
{
    protected function environment(): array
    {
        return [...parent::environment(), 'FTDSK_ROOT_DOMAIN' => 'galleries.test'];
    }
}
