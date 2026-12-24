<?php

namespace Tests\Feature\Lang;

use App\Enums\InvoiceKind;
use App\Enums\ReportStatus;
use App\Mail\AlbumBlocked;
use App\Mail\BillingNotice;
use App\Mail\EmailChanged;
use App\Mail\EmailChangeLink;
use App\Mail\GuestListSubmitted;
use App\Mail\InvoiceIssued;
use App\Mail\LoginLink;
use App\Mail\PlanEnding;
use App\Mail\RawErasing;
use App\Mail\ReportDecided;
use App\Mail\VerifyEmail;
use App\Mail\WithdrawalReceived;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\LithuanianLeftovers;
use Tests\TestCase;

/**
 * D-331 (LOC5): kiekvienas laiškas anglų kalba – tema ir tekstas be lietuviškų raidžių ir žodžių. ReportReceived čia
 * nėra: patvirtinimas siunčiamas tik lietuviškai (D-320, konstruktoriuje Mailable::locale).
 */
class EnglishMailsTest extends TestCase
{
    use LithuanianLeftovers;

    /**
     * @return array<string, array{0: Closure}>
     */
    public static function mails(): array
    {
        return [
            'login-link' => [fn () => new LoginLink('https://ftd.sk/login/abc', 15)],
            'email-change-link' => [fn () => new EmailChangeLink('https://ftd.sk/email/abc', 24)],
            'email-changed' => [fn () => new EmailChanged],
            'verify-email' => [fn () => new VerifyEmail('https://ftd.sk/login/abc', 15)],
            'invoice' => [fn () => new InvoiceIssued(InvoiceKind::Invoice, 'FTD-000001', '%PDF-')],
            'credit-note' => [fn () => new InvoiceIssued(InvoiceKind::CreditNote, 'FTDK-000001', '%PDF-')],
            'album-blocked' => [fn () => new AlbumBlocked('Wedding', 'https://ftd.sk/jonas/wedding', Carbon::parse('2026-12-18 10:00:00'), 'copyright; basis - notice')],
            'report-decided-actioned' => [fn () => new ReportDecided('https://ftd.sk/jonas/wedding', ReportStatus::Actioned, 'copyright')],
            'report-decided-rejected' => [fn () => new ReportDecided('https://ftd.sk/jonas/wedding', ReportStatus::Rejected, 'not illegal')],
            'guest-list-submitted' => [fn () => new GuestListSubmitted('Wedding', 'guest@example.com', 12, 20, 'https://ftd.sk/app/albums/1/guests')],
            'plan-ending' => [fn () => new PlanEnding(7, '2026-12-25', '100', 25, 'hello@example.com')],
            'plan-ending-with-raw' => [fn () => new PlanEnding(7, '2026-12-25', '100', 25, 'hello@example.com', ['Wedding'], 90)],
            'withdrawal-received' => [fn () => new WithdrawalReceived('jonas@example.com (jonas)', 'sub_1', '2026-12-22 09:41:07 (Europe/Vilnius, UTC+02:00)', 'hello@example.com')],
            'payment-failed' => [fn () => new BillingNotice('payment_failed', '2027-05-11')],
            'renewal' => [fn () => new BillingNotice('renewal', '2027-05-11')],
            'raw-erasing' => [fn () => new RawErasing(7, '2027-03-25', ['Wedding'], 'hello@example.com')],
        ];
    }

    #[DataProvider('mails')]
    public function test_the_mail_is_fully_english(Closure $make): void
    {
        App::setLocale('en');
        $mail = $make();

        $subject = (string) $mail->envelope()->subject;
        $body = $mail->render();

        $this->assertNotSame('', trim($subject));
        $this->assertSame([], $this->lithuanianLeftovers($subject), 'Subject: '.$subject);
        $this->assertSame([], $this->lithuanianLeftovers($body), 'Body: '.$body);
        $this->assertDoesNotMatchRegularExpression('/\b(ftdsk|plan|register|lightroom|guests|billing)\.[a-z_]+\.[a-z_.]+\b/', $subject.$body, 'A raw translation key is shown.');
    }
}
