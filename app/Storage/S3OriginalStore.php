<?php

namespace App\Storage;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Aws\Signature\SignatureProvider;
use DateTimeInterface;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Throwable;

/**
 * Originalai S3 suderinamoje saugykloje: OVH Object Storage (D-024), vietoje – RustFS konteineris.
 *
 * Du galiniai taškai reikalingi tik vietoje: programa konteinerį pasiekia vidiniu vardu,
 * o naršyklė – per localhost. Parašas apima mazgo vardą, todėl nuoroda pasirašoma viešuoju adresu.
 */
final class S3OriginalStore implements OriginalStore
{
    /** Sąskaitos PDF – kelios dešimtys KB. */
    private const int INVOICE_TIMEOUT_SECONDS = 30;

    /** Kiek laukiama, kol saugykla priims ryšį: be ribos pakibusi saugykla sustabdytų eilę ir tvarkaraštį. */
    private const int CONNECT_TIMEOUT_SECONDS = 5;

    /** Užklausos be turinio (HEAD, DELETE, ZIP dalių pradžia ir atšaukimas): ilgiau laukti nėra ko. SDK dar kartoja, todėl iš viso – kelis kartus tiek. */
    private const int REQUEST_TIMEOUT_SECONDS = 15;

    private ?S3Client $internal = null;

    private ?S3Client $public = null;

    /**
     * @param  array{endpoint: string, public_endpoint: string|null, region: string, bucket: string, key: string, secret: string, path_style: bool, conditional_put?: bool, request_timeout?: int}  $config
     */
    public function __construct(private readonly array $config) {}

    public function uploadUrl(string $key, int $bytes, DateTimeInterface $expiresAt): string
    {
        $client = $this->publicClient();

        // ContentLength pasirašomas (PutSignature): naršyklė tikslų dydį deda pati, o saugykla kitokio nepriima.
        // ContentType tyčia nepasirašomas: Uppy siunčia file.type, o HEIC jis dažnai tuščias – parašas išsiskirtų.
        $command = $client->getCommand('PutObject', [
            'Bucket' => $this->config['bucket'],
            'Key' => $key,
            'ContentLength' => $bytes,
        ] + ($this->uploadHeaders() === [] ? [] : ['IfNoneMatch' => '*']));

        return (string) $client->createPresignedRequest($command, $expiresAt)->getUri();
    }

    public function uploadHeaders(): array
    {
        return ($this->config['conditional_put'] ?? false) ? ['If-None-Match' => '*'] : [];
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
                '@http' => $this->shortRequest(),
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

    public function restore(string $key, string $file): bool
    {
        if (! str_starts_with($key, 'o/')) {
            throw new InvalidArgumentException('Only originals are restored, got key: '.$key);
        }

        return $this->size($key) === null && $this->putIfAbsent($key, $file);
    }

    public function writeExport(ExportKey $key, string $file): void
    {
        $this->put($key->value, $file, 'application/json');
    }

    public function writeInvoice(InvoiceKey $key, string $file): void
    {
        // InvoicePdf tuo metu laiko užrakintą sąskaitos eilutę: pakibusi saugykla neturi sustabdyti Stripe vebhukų.
        $this->put($key->value, $file, 'application/pdf', ['timeout' => self::INVOICE_TIMEOUT_SECONDS]);
    }

    /**
     * Perrašo. Raktą duoda tik ExportKey ir InvoiceKey, todėl originalo čia būti negali (1 invariantas).
     *
     * @param  array<string, int>  $http
     */
    private function put(string $key, string $file, string $contentType, array $http = []): void
    {
        try {
            $this->internalClient()->putObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $key,
                'SourceFile' => $file,
                'ContentType' => $contentType,
                '@http' => $http,
            ]);
        } catch (AwsException $e) {
            $message = 'Writing '.$key.' failed: '.$e->getMessage();

            throw HttpStatus::isRefusal($e->getStatusCode())
                ? new RuntimeException($message, previous: $e)
                : new OriginalStoreUnavailable($message, previous: $e);
        }
    }

    public function writeZip(ZipKey $key, iterable $chunkFiles): void
    {
        if ($this->size($key->value) !== null) {
            return;
        }

        $client = $this->internalClient();
        $object = ['Bucket' => $this->config['bucket'], 'Key' => $key->value];
        $uploadId = null;

        try {
            $uploadId = (string) $client->createMultipartUpload($object + ['ContentType' => 'application/zip', '@http' => $this->shortRequest()])['UploadId'];
            $parts = [];

            foreach ($chunkFiles as $path) {
                $number = count($parts) + 1;
                $result = $client->uploadPart($object + ['UploadId' => $uploadId, 'PartNumber' => $number, 'SourceFile' => $path]);
                $parts[] = ['PartNumber' => $number, 'ETag' => $result['ETag']];
            }

            $client->completeMultipartUpload($object + ['UploadId' => $uploadId, 'MultipartUpload' => ['Parts' => $parts]]);
        } catch (Throwable $e) {
            if ($uploadId !== null) {
                $this->abortOwnUpload($object, $uploadId);
            }

            if (! $e instanceof AwsException) {
                throw $e;
            }

            $message = 'Writing '.$key->value.' failed: '.$e->getMessage();

            throw HttpStatus::isRefusal($e->getStatusCode())
                ? new RuntimeException($message, previous: $e)
                : new OriginalStoreUnavailable($message, previous: $e);
        }
    }

    /**
     * PUT su If-None-Match: * – saugykla pati atsisako, jei objektas tarp HEAD ir rašymo atsirado. OVH tai aprašo
     * dokumentacijoje; su tikru kibiru patikrina žmogus.
     */
    private function putIfAbsent(string $key, string $file): bool
    {
        try {
            $this->internalClient()->putObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $key,
                'SourceFile' => $file,
                'IfNoneMatch' => '*',
            ]);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 412) {
                return false;
            }

            $message = 'Restoring '.$key.' failed: '.$e->getMessage();

            // 409: tuo pačiu metu kažkas rašo tą patį raktą; pakartojus bus aišku, ar objektas atsirado.
            throw $e->getStatusCode() !== 409 && HttpStatus::isRefusal($e->getStatusCode())
                ? new RuntimeException($message, previous: $e)
                : new OriginalStoreUnavailable($message, previous: $e);
        }

        return true;
    }

    /**
     * Atšaukia tik šio kvietimo pradėtą ir nebaigtą įkėlimą: objekto dar nėra, lieka tik jo gabalai, už kuriuos
     * saugykla imtų mokestį (leido Sergej 2026-12-01). Esamų objektų niekas netrina (2 invariantas).
     *
     * @param  array{Bucket: string, Key: string}  $object
     */
    private function abortOwnUpload(array $object, string $uploadId): void
    {
        try {
            $this->internalClient()->abortMultipartUpload($object + ['UploadId' => $uploadId, '@http' => $this->shortRequest()]);
        } catch (AwsException $e) {
            // Pirminė klaida svarbesnė ir bus mesta toliau; likę gabalai matyti tik saugykloje, todėl įrašoma.
            Log::warning('Aborting a multipart upload failed.', ['key' => $object['Key'], 'upload' => $uploadId, 'error' => $e->getMessage()]);
        }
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

    public function erase(string $key): void
    {
        try {
            $this->internalClient()->deleteObject([
                'Bucket' => $this->config['bucket'],
                'Key' => $key,
                '@http' => $this->shortRequest(),
            ]);
        } catch (AwsException $e) {
            // Dingusį raktą S3 trina be klaidos (204); 404 čia reiškia, kad nėra kibiro, ir „ištrinta“ būtų netiesa.
            if ($e->getStatusCode() !== null && HttpStatus::isRefusal($e->getStatusCode())) {
                throw new RuntimeException('The store refused to erase '.$key.': '.$e->getMessage(), previous: $e);
            }

            throw new OriginalStoreUnavailable('DELETE failed for '.$key.': '.$e->getMessage(), previous: $e);
        }
    }

    /**
     * @return array{timeout: int}
     */
    private function shortRequest(): array
    {
        return ['timeout' => $this->config['request_timeout'] ?? self::REQUEST_TIMEOUT_SECONDS];
    }

    private function internalClient(): S3Client
    {
        return $this->internal ??= $this->client($this->config['endpoint']);
    }

    private function publicClient(): S3Client
    {
        return $this->public ??= $this->client($this->config['public_endpoint'] ?? $this->config['endpoint'], signsContentLength: true);
    }

    private function putSignatureProvider(): callable
    {
        $default = SignatureProvider::defaultProvider();

        return static fn (string $version, string $service, string $region) => in_array($version, ['v4', 's3v4'], true) && $service === 's3'
            ? new PutSignature($service, $region)
            : $default($version, $service, $region);
    }

    private function client(string $endpoint, bool $signsContentLength = false): S3Client
    {
        return new S3Client([
            'version' => 'latest',
            'region' => $this->config['region'],
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => $this->config['path_style'],
            // „@http“ prie užklausos tik papildo. read() negalioja: srautą skaito kita Guzzle tvarkyklė, jos riba – 60 s tylos.
            'http' => ['connect_timeout' => self::CONNECT_TIMEOUT_SECONDS],
            // Kontrolinės sumos tik ten, kur protokolas jų reikalauja: kitaip SDK įrašo į pasirašytą
            // nuorodą tuščio turinio sumą, ir saugykla atmeta tikrą failą.
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'credentials' => [
                'key' => $this->config['key'],
                'secret' => $this->config['secret'],
            ],
        ] + ($signsContentLength ? ['signature_provider' => $this->putSignatureProvider()] : []));
    }
}
