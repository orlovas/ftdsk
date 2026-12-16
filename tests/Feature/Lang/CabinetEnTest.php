<?php

namespace Tests\Feature\Lang;

use Tests\TestCase;

class CabinetEnTest extends TestCase
{
    public function test_cabinet_and_photographer_mail_strings_resolve_in_english(): void
    {
        $cases = [
            ['ftdsk.nav.albums', [], 'Albums'],
            ['ftdsk.albums.trash.album_trashed', ['title' => 'Wedding'], 'Gallery "Wedding" moved to the trash.'],
            ['ftdsk.access.mode.temporary', [], 'Temporary password'],
            ['ftdsk.login.mail.subject', [], 'Sign in to ftdsk'],
            ['ftdsk.email_change.mail.expires', ['hours' => 24], 'The link is valid for 24 hr and can be used once.'],
            ['ftdsk.blocked.mail.subject', [], 'Your gallery has been blocked'],
            ['ftdsk.report.decision.subject', [], 'Decision on your report'],
        ];

        foreach ($cases as [$key, $replace, $expected]) {
            $this->assertSame($expected, __($key, $replace, 'en'));
            $this->assertNotSame(__($key, $replace, 'lt'), __($key, $replace, 'en'));
        }
    }
}
