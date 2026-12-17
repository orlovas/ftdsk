<?php

namespace Tests\Feature\Lang;

use App\Enums\ReportStatus;
use App\Mail\AlbumBlocked;
use App\Mail\EmailChanged;
use App\Mail\EmailChangeLink;
use App\Mail\LoginLink;
use App\Mail\ReportDecided;
use App\Mail\ReportReceived;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CabinetEnTest extends TestCase
{
    public function test_photographer_and_report_mails_render_in_english_without_unreplaced_placeholders(): void
    {
        app()->setLocale('en');
        $at = Carbon::parse('2026-12-16 12:00:00');

        /** @var list<array{Mailable, list<string>}> $cases */
        $cases = [
            [new LoginLink('https://ftd.sk/l/abc', 30), ['https://ftd.sk/l/abc', '30']],
            [new EmailChangeLink('https://ftd.sk/e/xyz', 24), ['https://ftd.sk/e/xyz', '24']],
            [new EmailChanged, []],
            [new AlbumBlocked('Wedding', 'https://ftd.sk/a/g', $at, 'Reason X'), ['Wedding', 'https://ftd.sk/a/g', 'Reason X']],
            [new ReportDecided('https://ftd.sk/a/g', ReportStatus::Actioned, 'Reason Y'), ['https://ftd.sk/a/g', 'Reason Y']],
            [(new ReportReceived(config('app.url').'/a/g', $at))->locale('en'), [config('app.url').'/a/g']],
        ];

        foreach ($cases as [$mailable, $needles]) {
            $mailable->locale('en');
            $subject = (string) $mailable->envelope()->subject;
            $body = $mailable->render();

            $this->assertNotSame('', trim($subject));
            $this->assertDoesNotMatchRegularExpression('/(?<![a-z0-9:]):[a-z_][a-z0-9_]*/i', $subject);
            $this->assertDoesNotMatchRegularExpression('/(?<![a-z0-9:]):[a-z_][a-z0-9_]*/i', $body);

            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $body);
            }

            $ltBody = $mailable->locale('lt')->render();
            $this->assertNotSame($ltBody, $body);
        }
    }
}
