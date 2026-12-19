<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Stripe įvykis, apdorotas vieną kartą (id = evt_…). Įvykio turinys nesaugomas: ten pirkėjo el. paštas ir adresas.
 *
 * @property string $id
 * @property string $type
 * @property Carbon $received_at
 * @property Carbon|null $processed_at null – apdorojimas nepavyko, Stripe atsiųs vėl
 */
class StripeEvent extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'id',
        'type',
        'received_at',
        'processed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
