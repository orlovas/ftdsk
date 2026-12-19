<?php

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\BuyerType;
use App\Enums\InvoiceKind;
use App\Exceptions\InvoiceIsImmutable;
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
 */
class Invoice extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    /** Vieninteliai stulpeliai, kuriuos galima užpildyti po išdavimo ir tik kartą. */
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

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice): void {
            foreach (array_keys($invoice->getDirty()) as $column) {
                if (! in_array($column, self::PDF_COLUMNS, true) || $invoice->getOriginal($column) !== null) {
                    throw new InvoiceIsImmutable("Išduoto dokumento stulpelis „{$column}“ nekeičiamas (D-276).");
                }
            }
        });

        static::deleting(function (): void {
            throw new InvoiceIsImmutable('Išduoto dokumento trinti negalima (D-276, D-480).');
        });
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
            throw new InvalidArgumentException('PDF kelias negali būti tuščias.');
        }

        if (preg_match('/^[0-9a-f]{64}$/', $sha256) !== 1) {
            throw new InvalidArgumentException('PDF hašas turi būti 64 simbolių SHA-256.');
        }

        $this->pdf_path = $path;
        $this->pdf_sha256 = $sha256;
        $this->save();
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
