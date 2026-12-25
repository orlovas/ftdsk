<?php

namespace App\Models;

use App\Enums\Plan;
use App\Support\Locales;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string|null $slug
 * @property string|null $email
 * @property Plan $plan
 * @property int $bytes_originals
 * @property Carbon|null $plan_until Iki kada galioja tarifas; null – be pabaigos
 * @property int|null $quota_bytes Sutarta originalų riba; null – kaip tarifo (Limits)
 * @property int|null $max_file_bytes Sutarta vieno failo riba; null – kaip tarifo
 * @property int|null $max_devices Sutartas įrenginių skaičius; null – kaip tarifo
 * @property string|null $limits_note Operatoriaus pastaba, kodėl sutarta kitaip (tik administravime)
 * @property Carbon|null $email_verified_at
 * @property string|null $locale Kabineto ir laiškų kalba; null – numatytoji (Locales)
 * @property string|null $display_name
 * @property string|null $website_url
 * @property string|null $instagram
 * @property string|null $booking_url
 * @property int|null $raw_quota_bytes Sutarta RAW riba; null – kaip tarifo (Limits)
 * @property Carbon|null $raw_erase_after Kada ištrinami RAW pasibaigus ftdsk+ (D-354); null – netrinami
 * @property Carbon|null $raw_erase_limit Vėliau šios datos RAW atkūrimas termino nebeatideda (D-413); null – dar neatidėta
 * @property string|null $stripe_customer_id Stripe klientas; sukuriamas per pirmą Checkout
 * @property string|null $stripe_subscription_id Dabartinė Stripe prenumerata; null – jos nėra arba uždaryta
 * @property string|null $subscription_interval month arba year (BillingInterval)
 * @property string|null $subscription_status Stripe prenumeratos būsenos veidrodis, atnaujinamas Stripe įvykiais
 * @property Carbon|null $subscription_cancel_at Klientas atšaukė: prenumerata baigsis šią dieną (D-267)
 * @property Carbon|null $price_locked_until Kainos garantija pakviestiems (D-269, D-481); null – nėra
 * @property Carbon|null $payment_disputed_at Atidarytas ginčas dėl kortelės; ftdsk+ automatiškai neišjungiamas
 * @property string|null $referred_by „Atvedė“ (B13): neprivalomas, pildo operatorius
 */
class Account extends Model implements HasLocalePreference
{
    use HasUlids;

    /** Stulpeliai, iš kurių sprendžia renews(): be jų effectivePlan() susiaurintoje užklausoje mokantį palaikytų Free. */
    public const array RENEWAL_COLUMNS = ['stripe_subscription_id', 'subscription_status', 'subscription_cancel_at'];

    protected $fillable = [
        'plan',
        'display_name',
        'website_url',
        'instagram',
        'booking_url',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'bytes_originals' => 'integer',
            'plan_until' => 'datetime',
            'quota_bytes' => 'integer',
            'max_file_bytes' => 'integer',
            'max_devices' => 'integer',
            'email_verified_at' => 'datetime',
            'raw_quota_bytes' => 'integer',
            'raw_erase_after' => 'datetime',
            'raw_erase_limit' => 'datetime',
            'subscription_cancel_at' => 'datetime',
            'price_locked_until' => 'date',
            'payment_disputed_at' => 'datetime',
        ];
    }

    /**
     * RAW terminas (D-354) eina kartu su tarifu, kas jį bekeistų (ftdsk:expire-plans ar operatorius): išėjus iš ftdsk+ –
     * po raw.erase_after_days dienų, grįžus – nebėra.
     */
    protected static function booted(): void
    {
        static::saving(function (Account $account): void {
            if ($account->exists && $account->isDirty('plan')) {
                $account->raw_erase_after = $account->plan === Plan::Free
                    ? Carbon::now()->addDays((int) config('ftdsk.raw.erase_after_days'))
                    : null;
                $account->raw_erase_limit = null;
            }
        });
    }

    /**
     * Atideda RAW terminą, jei iki jo liko mažiau nei $days dienų (ar jis jau praėjo): fotografas turi gauti laiškus ir
     * spėti atsisiųsti. Ankstyvesniu terminas netampa. Tik operatoriaus veiksmui: ribos nėra, o atkūrimų riba skaičiuojama iš naujo.
     */
    public function postponeRawErasure(int $days): void
    {
        $earliest = Carbon::now()->addDays($days);

        if ($this->raw_erase_after !== null && $this->raw_erase_after->isBefore($earliest)) {
            $this->raw_erase_after = $earliest;
            $this->raw_erase_limit = null;
            $this->save();
        }
    }

    /**
     * Atkuriant RAW iš šiukšlinės: terminas atidedamas tiek, kiek failas dar būtų išbuvęs šiukšlinėje, bet niekada ne toliau
     * raw_erase_limit (D-413). Riba – dvi šiukšlinės trukmės po pirminio termino: tiek užtenka failui, ištrintam paskutinę
     * dieną ir atkurtam paskutinę šiukšlinės dieną; trinant ir atkuriant iš naujo ji nejuda.
     */
    public function postponeRawErasureForRestored(): void
    {
        if ($this->raw_erase_after === null) {
            return;
        }

        $days = (int) config('ftdsk.trash.days');
        $limit = $this->raw_erase_limit ?? $this->raw_erase_after->copy()->addDays(2 * $days);
        $earliest = Carbon::now()->addDays($days)->min($limit);

        if ($this->raw_erase_after->isBefore($earliest)) {
            $this->raw_erase_limit = $limit;
            $this->raw_erase_after = $earliest;
            $this->save();
        }
    }

    /**
     * RAW terminas praėjęs ar baigsis per raw.restore_min_hours, o trynimas įjungtas: atkurtas failas dingtų anksčiau, nei jį būtų galima
     * atsisiųsti.
     */
    public function rawErasureIsDue(): bool
    {
        return $this->plan === Plan::Free && $this->raw_erase_after !== null && $this->raw_erase_after->isBefore(Carbon::now()->addHours((int) config('ftdsk.raw.restore_min_hours')))
            && (bool) config('ftdsk.raw.expiry_purge_enabled') && (bool) config('ftdsk.trash.purge_enabled');
    }

    /**
     * Kalba, kuria siunčiami laiškai paskyros adresu (Mail::to($account)): nepasirinkta – numatytoji.
     */
    public function preferredLocale(): ?string
    {
        return Locales::ofAccount($this);
    }

    /**
     * Tarifas, pagal kurį paskyra gali dabar: pasibaigus ftdsk+ galiojimui – Free, net jei komanda ftdsk:expire-plans
     * dar nepaleista (D-327); išimtis – mokantis, kurio pratęsimas dar nenuskaičiuotas (awaitsRenewal()). Ribas pagal jį sako Limits.
     */
    public function effectivePlan(): Plan
    {
        if ($this->plan === Plan::Plus && $this->plan_until !== null && $this->plan_until->isPast() && ! $this->awaitsRenewal()) {
            return Plan::Free;
        }

        return $this->plan;
    }

    /**
     * Prenumerata pratęsiama pati: gyva ir kliento neatšaukta.
     */
    public function renews(): bool
    {
        return $this->stripe_subscription_id !== null
            && $this->subscription_cancel_at === null
            && in_array($this->subscription_status, ['trialing', 'active'], true);
    }

    /**
     * Apmokėtas laikotarpis ką tik baigėsi, o pratęsimas dar neapmokėtas: Stripe jo sąskaitą apie valandą laiko juodraščiu ir
     * tik tada nuskaičiuoja. Tuo metu mokantis klientas lieka ftdsk+ (ToS 5.4), bet ne ilgiau nei renewal_grace_hours: toliau
     * planą sprendžia invoice.paid, invoice.payment_failed arba prenumeratos pabaiga.
     */
    public function awaitsRenewal(): bool
    {
        return $this->renews()
            && $this->plan_until !== null
            && $this->plan_until->isPast()
            && $this->plan_until->copy()->addHours((int) config('ftdsk.billing.renewal_grace_hours'))->isFuture();
    }

    /**
     * Kaip el. paštas saugomas ir ieškomas: be tarpų kraštuose, mažosiomis raidėmis.
     */
    public static function normalizeEmail(mixed $input): string
    {
        return is_string($input) ? Str::lower(trim($input)) : '';
    }

    /**
     * Registracija laukia el. pašto patvirtinimo (G2): adresas nepatvirtintas, paskyra be kvietimo ir dar nė karto neturėjo
     * įrenginio (atšauktų taip pat). Tik tokiai paskyrai nuoroda iš laiško yra patvirtinimas, o ne vien prisijungimas.
     */
    public function awaitsVerification(): bool
    {
        return $this->email_verified_at === null
            && $this->invite()->doesntExist()
            && $this->deviceSessions()->doesntExist();
    }

    /**
     * @return HasMany<EmailChangeRequest, $this>
     */
    public function emailChangeRequests(): HasMany
    {
        return $this->hasMany(EmailChangeRequest::class);
    }

    /**
     * @return HasOne<Invite, $this>
     */
    public function invite(): HasOne
    {
        return $this->hasOne(Invite::class);
    }

    /**
     * @return HasOne<BillingProfile, $this>
     */
    public function billingProfile(): HasOne
    {
        return $this->hasOne(BillingProfile::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Album, $this>
     */
    public function albums(): HasMany
    {
        return $this->hasMany(Album::class);
    }

    /**
     * @return HasMany<ApiToken, $this>
     */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * @return HasMany<DeviceSession, $this>
     */
    public function deviceSessions(): HasMany
    {
        return $this->hasMany(DeviceSession::class);
    }
}
