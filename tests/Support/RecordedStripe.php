<?php

namespace Tests\Support;

use RuntimeException;
use Stripe\HttpClient\ClientInterface;

/** Stripe SDK be tinklo: įrašyti atsakymai pagal metodą ir kelią, o nenumatyta užklausa – klaida. */
final class RecordedStripe implements ClientInterface
{
    /** @var list<array{call: string, params: array<mixed>, headers: array<mixed>}> */
    public array $requests = [];

    /**
     * @param  array<string, array<string, mixed>>  $answers  pvz., „get /v1/refunds“ → atsakymo kūnas
     */
    public function __construct(private readonly array $answers) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $call = strtolower($method).' '.parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['call' => $call, 'params' => $params, 'headers' => $headers];

        return [json_encode($this->answers[$call] ?? throw new RuntimeException('Unexpected Stripe call: '.$call), JSON_THROW_ON_ERROR), 200, []];
    }

    /**
     * @return list<array{call: string, params: array<mixed>, headers: array<mixed>}>
     */
    public function created(): array
    {
        return array_values(array_filter($this->requests, fn (array $request): bool => $request['call'] === 'post /v1/refunds'));
    }
}
