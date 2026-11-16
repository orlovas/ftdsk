<?php

namespace App\Storage;

use Illuminate\Support\Facades\Http;

/**
 * Peržiūros Bunny Storage zonoje (D-028, D-029): PUT https://{host}/{zona}/{raktas} su AccessKey antraštėje.
 * Platina per pull zoną, kurią sukonfigūruoja žmogus; čia tik įrašymas.
 */
final class BunnyPreviewStore implements PreviewStore
{
    /**
     * @param  array{storage_host: string, zone: string, access_key: string, timeout_seconds: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function put(string $key, string $contents, string $contentType): void
    {
        $url = 'https://'.$this->config['storage_host'].'/'.$this->config['zone'].'/'.$key;

        $response = Http::withHeaders(['AccessKey' => $this->config['access_key']])
            ->timeout($this->config['timeout_seconds'])
            ->withBody($contents, $contentType)
            ->put($url);

        if (! $response->successful()) {
            throw new PreviewStoreUnavailable('Bunny PUT failed for '.$key.': HTTP '.$response->status());
        }
    }
}
