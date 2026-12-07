<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;

/**
 * Viešas pradinis puslapis ftd.sk (D-247): kol vėliava išjungta, „/“ rodo esamą užsklandą, o „/en“ – 404.
 */
final class LandingController extends Controller
{
    public function show(string $locale): View
    {
        if (! config('ftdsk.landing.enabled')) {
            if ($locale === 'en') {
                abort(404);
            }

            return view('home');
        }

        App::setLocale($locale);

        $phone = $this->nonEmpty(config('ftdsk.landing.contact_phone'));
        $phoneDigits = $phone === null ? '' : (preg_replace('/[^\d+]/', '', $phone) ?? '');

        return view('landing.show', [
            'locale' => $locale,
            'ogLocale' => $locale === 'en' ? 'en_US' : 'lt_LT',
            'canonicalUrl' => route($locale === 'en' ? 'home.en' : 'home'),
            'switchLocaleUrl' => route($locale === 'en' ? 'home' : 'home.en'),
            'switchLocaleCode' => $locale === 'en' ? 'lt' : 'en',
            'ogImage' => null,
            'priceMonthly' => $this->formatPrice((int) config('ftdsk.landing.price_monthly_cents'), $locale),
            'freeQuota' => Number::fileSize((int) config('ftdsk.quota.free_bytes')),
            'signupUrl' => $this->nonEmpty(config('ftdsk.landing.signup_url')) ?? route('login'),
            'demoUrl' => $this->nonEmpty(config('ftdsk.landing.demo_url')) ?? '#pavyzdys',
            'companyName' => $this->nonEmpty(config('ftdsk.landing.company_name')),
            'contactEmail' => $this->nonEmpty(config('ftdsk.landing.contact_email')),
            'contactPhone' => $phone,
            'contactPhoneHref' => $phoneDigits !== '' ? 'tel:'.$phoneDigits : null,
            'reportUrl' => Route::has('report') ? route('report') : null,
        ]);
    }

    private function formatPrice(int $cents, string $locale): string
    {
        $amount = $cents % 100 === 0
            ? (string) intdiv($cents, 100)
            : number_format($cents / 100, 2, $locale === 'en' ? '.' : ',', '');

        return $locale === 'en' ? '€'.$amount : $amount."\u{00A0}€";
    }

    private function nonEmpty(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
