<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\BuyerType;
use App\Enums\InvoiceKind;
use App\Exceptions\InvoiceIsImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Sąskaita faktūra arba kreditinė sąskaita (docs/billing.md). Išduotas dokumentas nesikeičia (D-276): po įrašymo galima
 * tik vieną kartą pakeisti pdf_path ir pdf_sha256 iš null į reikšmę, kai PDF paruoštas. Trinti negalima: sąskaitos
 * lieka ir ištrynus paskyrą (D-480; ryšį su paskyra nutraukia duomenų bazė, ne modelis).
 *
 * @property string $id
 * @property InvoiceKind $kind
 * @property string $series
 * @property int $number
 * @property string $full_number
 * @property string|null $account_id
 * @property string|null $credits_invoice_id
 * @property Carbon $issued_at
 * @property Carbon $service_from
 * @property Carbon $service_to
 * @property BillingInterval $interval
 * @property BuyerType $buyer_type
 * @property string $buyer_name
 * @property string|null $buyer_company_code
 * @property string|null $buyer_vat_code
 * @property string|null $buyer_address
 * @property string $buyer_country
 * @property string $buyer_email
 * @property string $currency
 * @property int $amount_net Centais, be mokesčio
 * @property int $vat_rate_bp Baziniais punktais; kol kas 0 (D-256)
 * @property int $vat_amount Centais
 * @property int $amount_gross Centais; kreditinei – grąžinta suma, teigiamas skaičius
 * @property string|null $stripe_invoice_id
 * @property string|null $stripe_charge_id
 * @property string|null $stripe_refund_id
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
 * @property Carbon $created_at
 * @property-read Account|null $account
 * @property-read Invoice|null $credits
 */
class Invoice extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    /** Vieninteliai stulpeliai, kuriuos galima užpildyti po išdavimo, tik kartą ir kartu; abėcėlės tvarka. */
    private const array PDF_COLUMNS = ['pdf_path', 'pdf_sha256'];

    /** Eilutę rašo tik išdavimo kodas per forceFill; masinio priskyrimo iš užklausos nėra. */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => InvoiceKind::class,
            'interval' => BillingInterval::class,
            'buyer_type' => BuyerType::class,
            'number' => 'integer',
            'issued_at' => 'datetime',
            'service_from' => 'date',
            'service_to' => 'date',
            'amount_net' => 'integer',
            'vat_rate_bp' => 'integer',
            'vat_amount' => 'integer',
            'amount_gross' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Vienintelis leidžiamas pakeitimas: abu PDF stulpeliai kartu iš null į reikšmę. UPDATE turi sąlygą „pdf_path dar null“,
     * todėl du procesai vienu metu negali vienas kito PDF perrašyti. save() ir saveQuietly() eina per čia; masinius
     * update()/delete() per užklausą ir DB::table('invoices') tikrina tests/Architecture/InvoiceImmutableTest (tipines formas).
     * Pastaba: modelio įvykiai updating/updated čia nesiunčiami; stebėtojo (observer) ant Invoice nedėkite.
     *
     * @param  Builder<static>  $query
     *
     * @throws InvoiceIsImmutable
     */
    protected function performUpdate(Builder $query): bool
    {
        $changed = array_keys($this->getDirty());

        if ($changed === []) {
            return true;
        }

        sort($changed);

        if ($changed !== self::PDF_COLUMNS || $this->getOriginal('pdf_path') !== null || $this->getOriginal('pdf_sha256') !== null) {
            throw new InvoiceIsImmutable('An issued invoice cannot change (D-276); only the PDF can be attached, once.');
        }

        if ($this->setKeysForSaveQuery($query)->whereNull('pdf_path')->update($this->getDirty()) !== 1) {
            throw new InvoiceIsImmutable('The PDF of this invoice is already attached (or the invoice no longer exists).');
        }

        $this->syncChanges();

        return true;
    }

    /**
     * delete() ir deleteQuietly() eina per čia.
     */
    protected function performDeleteOnModel(): never
    {
        throw new InvoiceIsImmutable('An issued invoice cannot be deleted (D-276, D-480).');
    }

    /**
     * Įrašo paruošto PDF vietą ir hašą. Galima vieną kartą.
     *
     * @throws InvalidArgumentException jei kelias tuščias arba hašas nėra SHA-256
     * @throws InvoiceIsImmutable jei PDF jau įrašytas
     */
    public function attachPdf(string $path, string $sha256): void
    {
        if ($path === '') {
            throw new InvalidArgumentException('The PDF path cannot be empty.');
        }

        if (preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
            throw new InvalidArgumentException('The PDF hash must be a 64-character SHA-256.');
        }

        if ($this->pdf_path !== null || $this->pdf_sha256 !== null) {
            throw new InvoiceIsImmutable('The PDF of this invoice is already attached (or the invoice no longer exists).');
        }

        $this->pdf_path = $path;
        $this->pdf_sha256 = $sha256;
        $this->save();
    }

    /** Kaip rodoma žmogui: kreditinio dokumento suma duomenų bazėje teigiama (D-478), o popieriuje ir ekrane – su minusu (D-505). */
    public function signedCents(): int
    {
        return $this->kind === InvoiceKind::CreditNote ? -$this->amount_gross : $this->amount_gross;
    }

    /** Išrašymo diena žmogaus, ne UTC, laiku. */
    public function issuedOn(): string
    {
        return $this->issued_at->copy()->setTimezone((string) config('ftdsk.display_timezone'))->format('Y-m-d');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Sąskaita, kurią taiso šis kreditinis dokumentas.
     *
     * @return BelongsTo<self, $this>
     */
    public function credits(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credits_invoice_id');
    }
}
