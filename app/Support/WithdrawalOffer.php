<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Ką vartotojas gautų atsisakęs dabar (ToS 12): kiek centų grąžinama ir iki kada galima. $payment null – pirmo mokėjimo dar
 * nebuvo: atšaukiama be pinigų ir be dokumentų (B10).
 *
 * Grąžinama = sumokėta × nepanaudotos dienos / laikotarpio dienos, centai suapvalinami į viršų – kliento naudai (D-463, D-490).
 * Kas už šį mokėjimą jau grąžinta, atimama. Panaudota diena – kiekviena pilna para nuo mokėjimo, todėl tą pačią dieną atsisakius grąžinama viskas.
 */
final readonly class WithdrawalOffer
{
    private const int DAY = 86400;

    public function __construct(
        public int $refundCents,
        public ?Carbon $until = null,
        public ?FirstPayment $payment = null,
    ) {}

    /** Null – terminas praėjęs arba grąžinti nebėra ko. */
    public static function after(FirstPayment $payment, Carbon $now, int $refundedCents = 0): ?self
    {
        // Paskutinė diena galioja visa, žmogaus laiku: terminas skaičiuojamas dienomis, ne valandomis.
        $until = Carbon::createFromTimestampUTC($payment->paidAt)
            ->setTimezone((string) config('ftdsk.display_timezone'))
            ->addDays((int) config('ftdsk.billing.withdrawal_days'))
            ->endOfDay();

        $cents = self::cents($payment, $now) - $refundedCents;

        return $now->greaterThan($until) || $cents <= 0 ? null : new self($cents, $until, $payment);
    }

    private static function cents(FirstPayment $payment, Carbon $now): int
    {
        $total = (int) round(($payment->periodEnd - $payment->periodStart) / self::DAY);

        if ($total < 1 || $payment->amountCents < 1) {
            throw new InvalidArgumentException('The first payment has no period or amount: '.$payment->stripeInvoiceId);
        }

        $unused = $total - min($total, intdiv(max(0, $now->getTimestamp() - $payment->paidAt), self::DAY));

        return intdiv($payment->amountCents * $unused + $total - 1, $total);
    }
}
