<?php

namespace App\Storage;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use DateTimeInterface;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Support\Str;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Originalai S3 suderinamoje saugykloje: OVH Object Storage (D-024), vietoje – RustFS konteineris.
 *
 * Du galiniai taškai reikalingi tik vietoje: programa konteinerį pasiekia vidiniu vardu,
 * o naršyklė – per localhost. Parašas apima mazgo vardą, todėl nuoroda pasirašoma viešuoju adresu.
 */
final class S3OriginalStore implements OriginalStore
{
    private ?S3Client $internal = null;

    private ?S3Client $public = null;

    /**
     * @param  array{endpoint: string, public_endpoint: string|null, region: string, bucket: string, key: string, secret: string, path_style: bool}  $config
     */
    public function __construct(private readonly array $config) {}

    public function uploadUrl(string $key, DateTimeInterface $expiresAt): string
    {
        $client = $this->publicClient();

        $command = $client->getCommand('PutObject', [
            'Bucket' => $this->config['bucket'],
            'Key' => $key,
        ]);

        return (string) $client->createPresignedRequest($command, $expiresAt)->getUri();
    }

    public function downloadUrl(string $key, string $filename, string $contentType, DateTimeInterface $expiresAt): string
    {
        $client = $this->publicClient();

        $command = $client->getCommand('GetObject', [
            'Bucket' => $this->config['bucket'],
            'Key' => $key,
            'ResponseContentDisposition' => $this->attachment($filename),
            'ResponseContentType' => $contentType,
        ]);

        return (string) $client->createPresignedRequest($command, $expiresAt)->getUri();
    }

    public function size(string $key): ?int
    {
        try {
            $result = $this->internalClient()->headObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $key,
            ]);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }

            throw new OriginalStoreUnavailable('HEAD failed for '.$key.': '.$e->getMessage(), previous: $e);
        }

        return (int) $result['ContentLength'];
    }

    public function read(string $key)
    {
        try {
            // „stream“: turinys nebuferiuojamas atmintyje, skaitomas tiek, kiek reikia.
            $result = $this->internalClient()->getObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $key,
                '@http' => ['stream' => true],
            ]);
        } catch (AwsException $e) {
            if (HttpStatus::isRefusal($e->getStatusCode())) {
                // Objekto nėra arba nėra teisių: pakartojimas nepadės (žr. HttpStatus).
                throw new RuntimeException('GET refused for '.$key.': '.$e->getMessage(), previous: $e);
            }

            throw new OriginalStoreUnavailable('GET failed for '.$key.': '.$e->getMessage(), previous: $e);
        }

        /** @var StreamInterface $body */
        $body = $result['Body'];

        return StreamWrapper::getResource($body);
    }

    /**
     * Sukuria kibirą, jei jo dar nėra. Tik vietinei aplinkai ir testams:
     * tikrą kibirą OVH sukuria ir CORS jam nustato žmogus.
     */
    public function ensureBucketExists(): void
    {
        $client = $this->internalClient();

        if (! $client->doesBucketExistV2($this->config['bucket'])) {
            $client->createBucket(['Bucket' => $this->config['bucket']]);
        }
    }

    /**
     * „attachment“ su originaliu vardu: filename* (RFC 5987) išsaugo lietuviškas raides, filename – ASCII atsarginis
     * variantas senoms naršyklėms (jame „%“ ir ne ASCII ženklai pakeičiami; vardui be ASCII raidžių – „photo“).
     * Kelio skyrikliai pakeičiami vardo viduje: antraštėje jų būti negali.
     */
    private function attachment(string $filename): string
    {
        $name = str_replace(['/', '\\'], '_', $filename);
        $fallback = Str::of(Str::ascii($name))->replaceMatches('/[^\x20-\x7e]|%/', '_')->toString();

        // Tuščias atsarginis vardas makeDisposition'ui reiškia „imk tikrąjį“, o jis ne ASCII ir iššauktų išimtį.
        if ($fallback === '') {
            $fallback = 'photo';
        }

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback);
    }

    private function internalClient(): S3Client
    {
        return $this->internal ??= $this->client($this->config['endpoint']);
    }

    private function publicClient(): S3Client
    {
        return $this->public ??= $this->client($this->config['public_endpoint'] ?? $this->config['endpoint']);
    }

    private function client(string $endpoint): S3Client
    {
        return new S3Client([
            'version' => 'latest',
            'region' => $this->config['region'],
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => $this->config['path_style'],
            // Kontrolinės sumos tik ten, kur protokolas jų reikalauja: kitaip SDK įrašo į pasirašytą
            // nuorodą tuščio turinio sumą, ir saugykla atmeta tikrą failą.
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'credentials' => [
                'key' => $this->config['key'],
                'secret' => $this->config['secret'],
            ],
        ]);
    }
}
