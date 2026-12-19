<?php

namespace App\Services\Billing;

use Illuminate\Support\Arr;

/**
 * Patikrintas Stripe įvykis: id, tipas, laikas ir data.object kaip masyvas. SDK čia nenaudojamas (StripeSdkTest): turinys
 * skaitomas tik per string()/int()/array() su taškų keliu, o trūkstamas ar netinkamo tipo laukas duoda null. Įvykio turinys
 * niekur nesaugomas ir nerašomas į žurnalą: ten pirkėjo el. paštas ir adresas.
 */
final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $object
     */
    public function __construct(
        public string $id,
        public string $type,
        public int $created,
        public bool $live,
        public array $object,
    ) {}

    /**
     * Null, jei tai ne Stripe įvykio forma (pasirašytas, bet nesuprantamas turinys).
     */
    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '' || ! is_string($data['type'] ?? null) || $data['type'] === '') {
            return null;
        }

        $inner = is_array($data['data'] ?? null) ? ($data['data']['object'] ?? null) : null;
        /** @var array<string, mixed> $object */
        $object = is_array($inner) ? $inner : [];

        return new self(
            $data['id'],
            $data['type'],
            is_int($data['created'] ?? null) ? $data['created'] : 0,
            ($data['livemode'] ?? false) === true,
            $object,
        );
    }

    public function string(string $path): ?string
    {
        $value = Arr::get($this->object, $path);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function int(string $path): ?int
    {
        $value = Arr::get($this->object, $path);

        return is_int($value) ? $value : null;
    }

    public function bool(string $path): ?bool
    {
        $value = Arr::get($this->object, $path);

        return is_bool($value) ? $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function array(string $path): array
    {
        $value = Arr::get($this->object, $path);

        return is_array($value) ? $value : [];
    }
}
