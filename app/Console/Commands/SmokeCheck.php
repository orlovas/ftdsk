<?php

namespace App\Console\Commands;

use App\Enums\PhotoStatus;
use App\Enums\Plan;
use App\Models\Album;
use App\Models\Photo;
use App\Services\InviteIssuer;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Jcupitt\Vips\Image;
use RuntimeException;

/**
 * Dūmų patikra po išleidimo (B-02 PR 7): tas pats kelias, kurį eina fotografas ir svečias, per tikrą HTTPS adresą ir
 * tikras saugyklas. Kiekvienas paleidimas – nauja paskyra smoke-… su pakvietimu, albumas iš trijų sugeneruotų nuotraukų
 * (svetimų nuotraukų nėra). Pabaigoje albumo režimas „Uždaryta“: galerija nebematoma, bet niekas netrinama (invariantas 2).
 *   docker compose -p ftdsk exec app php artisan ftdsk:smoke
 */
class SmokeCheck extends Command
{
    protected $signature = 'ftdsk:smoke
        {--url= : Svetainės adresas (numatyta APP_URL)}
        {--wait=600 : Kiek sekundžių laukti apdorojimo ir paskelbimo}
        {--archive-wait=1500 : Kiek sekundžių laukti antros kopijos (tik su ARCHIVE_COPY_ENABLED)}';

    protected $description = 'Dūmų patikra: pakvietimas, albumas iš 3 sugeneruotų failų, peržiūros, galerija, atsisiuntimas, antra kopija';

    private PendingRequest $http;

    private string $base;

    public function handle(InviteIssuer $invites): int
    {
        $this->base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $this->http = Http::withOptions(['cookies' => new CookieJar])->withUserAgent('ftdsk-smoke/1.0')->timeout(30);

        try {
            $this->check($invites);
        } catch (RuntimeException $exception) {
            $this->error('FAIL '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('smoke check passed');

        return self::SUCCESS;
    }

    private function check(InviteIssuer $invites): void
    {
        $slug = 'smoke-'.now('UTC')->format('ymdHis');
        $issued = $invites->issue(Plan::Free, 1, $slug);
        $invite = $this->get('/invite/'.$issued['token']);
        $this->expect($this->post('/invite/'.$issued['token'], ['_token' => $this->csrf($invite->body())])->successful(), 'invite activation');

        $upload = $this->get('/app/albums/new');
        $csrf = $this->csrf($upload->body());
        $this->expect($this->post('/app/account/email', ['_token' => $csrf, 'email' => $slug.'@ftd.sk'])->successful(), 'email');

        $album = (string) $this->json('/app/albums', $csrf, ['title' => 'Smoke '.$slug])->json('id');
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
            $this->expect(Http::timeout(60)->withBody($bytes, 'image/jpeg')->put($item['url'])->successful(), 'PUT '.$declared[$index]['name']);
            $this->expect($this->json('/app/albums/'.$album.'/photos/'.$item['photo'].'/uploaded', $csrf, [])->json('stored') === true, 'upload confirmed');
        }

        $this->line('OK uploaded 3 files straight to the bucket');

        $model = Album::query()->findOrFail($album);
        $this->until('photos ready and the gallery published', (int) $this->option('wait'), fn (): bool => $model->refresh()->published_at !== null
            && $model->photos()->whereNull('deleted_at')->where('status', PhotoStatus::Ready)->count() === 3);

        $this->expect($this->post('/app/albums/'.$album.'/access', ['_token' => $csrf, 'mode' => 'open'])->successful(), 'gallery opened');
        $gallery = '/'.$slug.'/'.$model->slug;
        $page = $this->get($gallery)->body();
        $this->expect(preg_match('/<img[^>]+src="([^"]+)"/', $page, $preview) === 1, 'gallery shows previews');
        $image = Http::timeout(30)->get(html_entity_decode($preview[1]));
        $this->expect($image->successful() && str_starts_with((string) $image->header('Content-Type'), 'image/'), 'preview loads');
        $this->line('OK gallery and previews');

        $photo = $model->photos()->whereNull('deleted_at')->orderBy('uploaded_seq')->firstOrFail();
        $original = $this->http->get($this->base.$gallery.'/'.$photo->id.'/download');
        $this->expect($original->successful() && hash('sha256', $original->body()) === hash('sha256', $files[$photo->original_name]), 'downloaded original has the uploaded SHA-256');
        $this->line('OK download: '.$photo->original_name.', same SHA-256');

        if ((bool) config('ftdsk.archive.copy.enabled')) {
            $this->until('second copy (archived_at) for all 3', (int) $this->option('archive-wait'), fn (): bool => Photo::query()
                ->where('album_id', $album)->whereNull('deleted_at')->whereNotNull('archived_at')->count() === 3);
        } else {
            $this->warn('SKIP second copy: ARCHIVE_COPY_ENABLED=false');
        }

        $this->expect($this->post('/app/albums/'.$album.'/access', ['_token' => $csrf, 'mode' => 'closed'])->successful(), 'gallery closed again');
        $this->line('OK album '.$album.' closed (account '.$slug.')');
    }

    private function get(string $path): Response
    {
        $response = $this->http->get($this->base.$path);
        // Pakvietimo žetonas yra adrese: į išvestį (ir į CI žurnalą) jis nepatenka.
        $this->expect($response->successful(), 'GET '.preg_replace('#^/invite/.+#', '/invite/…', $path).' → '.$response->status());

        return $response;
    }

    /**
     * @param  array<string, mixed>  $form
     */
    private function post(string $path, array $form): Response
    {
        return $this->http->asForm()->post($this->base.$path, $form);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function json(string $path, string $csrf, array $body): Response
    {
        $response = $this->http->acceptJson()->withHeaders(['X-CSRF-TOKEN' => $csrf])->post($this->base.$path, $body);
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
            sleep(5);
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
