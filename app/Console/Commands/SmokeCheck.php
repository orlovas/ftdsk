<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Album;
use App\Models\Photo;
use App\Services\InviteIssuer;
use App\Support\GalleryLinks;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Jcupitt\Vips\Image;
use RuntimeException;

/**
 * Dūmų patikra po išleidimo (B-02 PR 7): tas pats kelias, kurį eina fotografas ir svečias, per tikrą HTTPS adresą ir
 * tikras saugyklas. Kiekvienas paleidimas – nauja paskyra smoke-… su pakvietimu, albumas iš trijų sugeneruotų nuotraukų
 * (svetimų nuotraukų nėra). Pabaigoje (ir nepavykus) albumo režimas „Uždaryta“: galerija nebematoma, bet niekas netrinama
 * (invariantas 2). Kiekvienas paleidimas palieka paskyrą smoke-… ir tris mažus failus (~100 KB) saugyklose.
 *   docker compose -p ftdsk exec app php artisan ftdsk:smoke
 */
class SmokeCheck extends Command
{
    protected $signature = 'ftdsk:smoke
        {--url= : Svetainės adresas (numatyta APP_URL)}
        {--wait= : Kiek sekundžių laukti apdorojimo ir paskelbimo (numatyta ftdsk.smoke.wait_seconds)}
        {--archive-wait= : Kiek sekundžių laukti antros kopijos, tik su ARCHIVE_COPY_ENABLED (numatyta ftdsk.smoke.archive_wait_seconds)}';

    protected $description = 'Dūmų patikra: pakvietimas, albumas iš 3 sugeneruotų failų, peržiūros, galerija, atsisiuntimas, antra kopija';

    private CookieJar $cookies;

    private string $base;

    private ?string $album = null;

    private ?string $csrf = null;

    public function handle(InviteIssuer $invites): int
    {
        $this->base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $this->cookies = new CookieJar;

        try {
            $this->check($invites);
        } catch (RuntimeException $exception) {
            $this->error('FAIL '.$exception->getMessage());

            return self::FAILURE;
        } catch (ConnectionException) {
            // Klaidos tekste – visas adresas, o jame gali būti pakvietimo žetonas: rodomas tik serveris.
            $this->error('FAIL cannot connect to '.parse_url($this->base, PHP_URL_HOST).' (or the storage)');

            return self::FAILURE;
        } finally {
            // Nepavykus po atidarymo galerija neturi likti vieša.
            $this->closeGallery();
        }

        $this->info('smoke check passed');

        return self::SUCCESS;
    }

    /**
     * Kiekvienai užklausai naujas PendingRequest (jis keičiamas vietoje), bendri tik slapukai.
     */
    private function http(): PendingRequest
    {
        return Http::withOptions(['cookies' => $this->cookies])
            ->withUserAgent('ftdsk-smoke/1.0')
            ->timeout((int) config('ftdsk.smoke.timeout_seconds'));
    }

    private function closeGallery(): void
    {
        if ($this->album === null || $this->csrf === null) {
            return;
        }

        try {
            $closed = $this->http()->asForm()->post($this->base.'/app/albums/'.$this->album.'/access', ['_token' => $this->csrf, 'mode' => 'closed'])->successful();
        } catch (ConnectionException) {
            $closed = false;
        }

        $closed
            ? $this->line('OK album '.$this->album.' closed')
            : $this->error('FAIL album '.$this->album.' could not be closed: close it in the cabinet');
    }

    private function check(InviteIssuer $invites): void
    {
        $slug = 'smoke-'.now('UTC')->format('ymdHis');
        $issued = $invites->issue(Plan::Free, 1, $slug);
        $invite = $this->get('/invite/'.$issued['token']);
        $this->expect($this->post('/invite/'.$issued['token'], ['_token' => $this->csrf($invite->body())])->successful(), 'invite activation');

        $upload = $this->get('/app/albums/new');
        $csrf = $this->csrf = $this->csrf($upload->body());
        $this->expect($this->post('/app/account/email', ['_token' => $csrf, 'email' => $slug.'@ftd.sk'])->successful(), 'email');

        $album = $this->album = (string) $this->json('/app/albums', $csrf, ['title' => 'Smoke '.$slug])->json('id');
        $files = [];

        foreach (['a', 'b', 'c'] as $index => $name) {
            $bytes = Image::gaussnoise(1200 + 100 * $index, 800, ['mean' => 128, 'sigma' => 40])->cast('uchar')
                ->bandjoin([Image::black(1200 + 100 * $index, 800)->add(90)->cast('uchar'), Image::black(1200 + 100 * $index, 800)->add(160)->cast('uchar')])
                ->copy(['interpretation' => 'srgb'])
                ->jpegsave_buffer(['Q' => 90]);
            $files['smoke-'.$name.'.jpg'] = $bytes;
        }

        $declared = array_map(fn (string $name): array => ['name' => $name, 'size' => strlen($files[$name])], array_keys($files));
        $this->json('/app/albums/'.$album.'/uploads/plan', $csrf, ['files' => $declared]);

        /** @var list<array{photo: string, url: string}> $opened */
        $opened = (array) $this->json('/app/albums/'.$album.'/uploads', $csrf, ['files' => $declared])->json('files');

        foreach ($opened as $index => $item) {
            $bytes = $files[$declared[$index]['name']];
            // Tiesiai į saugyklą pasirašyta nuoroda, kaip naršyklė (invariantas 4).
            $this->expect(Http::timeout((int) config('ftdsk.smoke.timeout_seconds'))->withBody($bytes, 'image/jpeg')->put($item['url'])->successful(), 'PUT '.$declared[$index]['name']);
            $this->expect($this->json('/app/albums/'.$album.'/photos/'.$item['photo'].'/uploaded', $csrf, [])->json('stored') === true, 'upload confirmed');
        }

        $this->line('OK uploaded 3 files straight to the bucket');

        $model = Album::query()->findOrFail($album);
        $this->until('photos ready and the gallery published', (int) ($this->option('wait') ?: config('ftdsk.smoke.wait_seconds')), fn (): bool => $model->refresh()->published_at !== null
            && $model->photos()->whereNull('deleted_at')->where('status', PhotoStatus::Ready)->count() === 3);

        $this->expect($this->post('/app/albums/'.$album.'/access', ['_token' => $csrf, 'mode' => 'open'])->successful(), 'gallery opened');
        // Tas pats adresas, kurį gauna klientas: su dviem domenais – subdomenas.
        $gallery = $this->onBase(GalleryLinks::shared($slug, $model->slug));
        $page = $this->get($gallery)->body();
        $this->expect(preg_match('/<img[^>]+src="([^"]+)"/', $page, $preview) === 1, 'gallery shows previews');
        $src = html_entity_decode($preview[1] ?? '');
        // Bunny – pilnas adresas; vietoje (PREVIEWS_DRIVER=folder) – kelias galerijos serveryje.
        $origin = substr($gallery, 0, (int) strpos($gallery, '/', (int) strpos($gallery, '//') + 2));
        $image = Http::timeout((int) config('ftdsk.smoke.timeout_seconds'))->get(str_starts_with($src, '/') ? $origin.$src : $src);
        $this->expect($image->successful() && str_starts_with((string) $image->header('Content-Type'), 'image/'), 'preview loads');
        $this->line('OK gallery and previews');

        $photo = $model->photos()->whereNull('deleted_at')->orderBy('uploaded_seq')->firstOrFail();
        $original = $this->http()->get($gallery.'/'.$photo->id.'/download');
        $this->expect($original->successful() && hash('sha256', $original->body()) === hash('sha256', $files[$photo->original_name]), 'downloaded original has the uploaded SHA-256');
        $this->line('OK download: '.$photo->original_name.', same SHA-256');

        if ((bool) config('ftdsk.archive.copy.enabled')) {
            $this->until('second copy (archived_at) for all 3', (int) ($this->option('archive-wait') ?: config('ftdsk.smoke.archive_wait_seconds')), fn (): bool => Photo::query()
                ->where('album_id', $album)->whereNull('deleted_at')->whereNotNull('archived_at')->count() === 3);
        } else {
            $this->warn('SKIP second copy: ARCHIVE_COPY_ENABLED=false');
        }

        $this->line('OK account '.$slug);
    }

    /** shared() adresas prasideda APP_URL; --url (vietoje http://localhost:8000) jį pakeičia. Subdomeno adresas lieka. */
    private function onBase(string $url): string
    {
        $app = rtrim((string) config('app.url'), '/');

        return str_starts_with($url, $app.'/') ? $this->base.substr($url, strlen($app)) : $url;
    }

    /** $path – kelias svetainėje arba visas adresas (galerija subdomene). */
    private function get(string $path): Response
    {
        $response = $this->http()->get(str_starts_with($path, '/') ? $this->base.$path : $path);
        // Pakvietimo žetonas yra adrese: į išvestį (ir į CI žurnalą) jis nepatenka.
        $this->expect($response->successful(), 'GET '.preg_replace('#^/invite/.+#', '/invite/…', $path).' → '.$response->status());

        return $response;
    }

    /**
     * @param  array<string, mixed>  $form
     */
    private function post(string $path, array $form): Response
    {
        return $this->http()->asForm()->post($this->base.$path, $form);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function json(string $path, string $csrf, array $body): Response
    {
        $response = $this->http()->acceptJson()->withHeaders(['X-CSRF-TOKEN' => $csrf])->post($this->base.$path, $body);
        $this->expect($response->successful(), 'POST '.$path.' → '.$response->status());

        return $response;
    }

    private function csrf(string $html): string
    {
        $found = preg_match('/name="_token" value="([^"]+)"|"csrf":"([^"]+)"/', $html, $match);
        $this->expect($found === 1, 'CSRF token on the page');

        return ($match[1] ?? '') ?: ($match[2] ?? '');
    }

    private function until(string $what, int $seconds, callable $condition): void
    {
        $deadline = time() + $seconds;

        while (! $condition()) {
            $this->expect(time() < $deadline, $what.' within '.$seconds.' s');
            sleep((int) config('ftdsk.smoke.poll_seconds'));
        }

        $this->line('OK '.$what);
    }

    private function expect(bool $condition, string $what): void
    {
        if (! $condition) {
            throw new RuntimeException($what);
        }
    }
}
