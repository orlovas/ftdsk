<?php

namespace App\Models;

use App\Enums\BuyerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pirkėjo duomenys kitoms sąskaitoms (B4, D-479): viena eilutė paskyrai. Išduota sąskaita turi savo kopiją (Invoice),
 * todėl profilio keitimas išduotų dokumentų nekeičia.
 *
 * @property string $account_id
 * @property BuyerType $buyer_type
 * @property string $name
 * @property string|null $company_code
 * @property string|null $vat_code
 * @property string|null $address
 * @property string $country
 * @property Carbon|null $terms_accepted_at
 * @property string|null $terms_version
 * @property Carbon|null $immediate_start_at
 * @property-read Account $account
 */
class BillingProfile extends Model
{
    protected $primaryKey = 'account_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'buyer_type',
        'name',
        'company_code',
        'vat_code',
        'address',
        'country',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'buyer_type' => BuyerType::class,
            'terms_accepted_at' => 'datetime',
            'immediate_start_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
