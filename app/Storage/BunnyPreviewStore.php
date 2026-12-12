<?php

namespace App\Storage;

use App\Models\Photo;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Peržiūros Bunny Storage zonoje (D-028, D-029): PUT ir GET https://{host}/{zona}/{raktas} su AccessKey antraštėje.
 * Svečiams platina pull zona, kurią sukonfigūruoja žmogus; čia – įrašymas ir skaitymas web dydžio ZIP sudarymui.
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
        $this->send('PUT', $key, fn (PendingRequest $request, string $url) => $request->withBody($contents, $contentType)->put($url));
    }

    public function read(string $key): string
    {
        return $this->send('GET', $key, fn (PendingRequest $request, string $url) => $request->get($url))->body();
    }

    /**
     * @param  Closure(PendingRequest, string): Response  $call
     */
    private function send(string $method, string $key, Closure $call): Response
    {
        $url = 'https://'.$this->config['storage_host'].'/'.$this->config['zone'].'/'.$key;

        try {
            $response = $call(Http::withHeaders(['AccessKey' => $this->config['access_key']])->timeout($this->config['timeout_seconds']), $url);
        } catch (ConnectionException $e) {
            // Ryšio nutrūkimas, DNS, laiko riba: Bunny gali pakilti vėliau.
            throw new PreviewStoreUnavailable('Bunny '.$method.' failed for '.$key.': '.$e->getMessage(), previous: $e);
        }

        if (HttpStatus::isRefusal($response->status())) {
            // 401/403/404: raktas ar zona neteisingi (GET – ir nėra objekto). Pakartojimas nepadės, tad tai paprasta klaida (žr. HttpStatus).
            throw new RuntimeException('Bunny refused '.$method.' for '.$key.': HTTP '.$response->status());
        }

        if (! $response->successful()) {
            throw new PreviewStoreUnavailable('Bunny '.$method.' failed for '.$key.': HTTP '.$response->status());
        }

        return $response;
    }

    public function erasePhoto(string $albumId, string $photoId): void
    {
        // „/“ gale: Bunny ištrina aplanką su visu turiniu.
        $key = Photo::previewFolder($albumId, $photoId);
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
