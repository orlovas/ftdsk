<?php

namespace App\Storage;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Peržiūros Bunny Storage zonoje (D-028, D-029): PUT https://{host}/{zona}/{raktas} su AccessKey antraštėje.
 * Platina per pull zoną, kurią sukonfigūruoja žmogus; čia tik įrašymas.
 */
final class BunnyPreviewStore implements PreviewStore
{
    /**
     * @param  array{storage_host: string, zone: string, access_key: string, public_url: string|null, timeout_seconds: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function url(string $key): string
    {
        $base = (string) $this->config['public_url'];

        if ($base === '') {
            // Tai konfigūracijos klaida, o ne laikinas gedimas: pakartojimas nepadės.
            throw new RuntimeException('BUNNY_PUBLIC_URL is not set');
        }

        return rtrim($base, '/').'/'.$key;
    }

    public function put(string $key, string $contents, string $contentType): void
    {
        $url = 'https://'.$this->config['storage_host'].'/'.$this->config['zone'].'/'.$key;

        try {
            $response = Http::withHeaders(['AccessKey' => $this->config['access_key']])
                ->timeout($this->config['timeout_seconds'])
                ->withBody($contents, $contentType)
                ->put($url);
        } catch (ConnectionException $e) {
            // Ryšio nutrūkimas, DNS, laiko riba: Bunny gali pakilti vėliau.
            throw new PreviewStoreUnavailable('Bunny PUT failed for '.$key.': '.$e->getMessage(), previous: $e);
        }

        if (HttpStatus::isRefusal($response->status())) {
            // 401/403/404: raktas ar zona neteisingi. Pakartojimas nepadės, tad tai paprasta klaida (žr. HttpStatus).
            throw new RuntimeException('Bunny refused PUT for '.$key.': HTTP '.$response->status());
        }

        if (! $response->successful()) {
            throw new PreviewStoreUnavailable('Bunny PUT failed for '.$key.': HTTP '.$response->status());
        }
    }

    public function erase(string $key): void
    {
        $url = 'https://'.$this->config['storage_host'].'/'.$this->config['zone'].'/'.$key;

        try {
            $response = Http::withHeaders(['AccessKey' => $this->config['access_key']])
                ->timeout($this->config['timeout_seconds'])
                ->delete($url);
        } catch (ConnectionException $e) {
            throw new PreviewStoreUnavailable('Bunny DELETE failed for '.$key.': '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful() && $response->status() !== 404) {
            throw new PreviewStoreUnavailable('Bunny DELETE failed for '.$key.': HTTP '.$response->status());
        }
    }
}
