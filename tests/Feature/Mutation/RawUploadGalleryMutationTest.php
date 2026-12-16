<?php

namespace Tests\Feature\Mutation;

use App\Enums\AccessMode;
use App\Enums\GuestAccess;
use App\Enums\Plan;
use App\Enums\ZipVariant;
use App\Exceptions\QuotaExceeded;
use App\Models\Photo;
use App\Processing\StoredPreview;
use App\Services\GalleryAccess;
use App\Services\RawTransitions;
use App\Services\UploadIntake;
use App\Storage\PreviewStore;
use App\Support\GalleryLinks;
use App\Uploads\DeclaredFile;
use App\Uploads\Verdict;
use App\Zip\ZipPartTransitions;
use App\Zip\ZipPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use Tests\Support\GalleryFixtures;
use Tests\TestCase;

class RawUploadGalleryMutationTest extends TestCase
{
    use GalleryFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGallery();
    }

    protected function tearDown(): void
    {
        $this->tearDownGallery();
        parent::tearDown();
    }

    public function test_raw_transitions_logs_boundaries_and_multibyte_free_names(): void
    {
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $raws = app(RawTransitions::class);

        $ready = $raws->startUpload($this->album, 'IMG_1.CR3', 500, now()->addHour());
        $this->originals->put($ready->original_key, 500);
        $raws->confirmUpload($ready);

        try {
            $raws->extendUpload($ready, now()->addHours(2));
            $this->fail('Expected LogicException');
        } catch (LogicException $e) {
            $this->assertSame('Only a RAW upload in progress can be extended: '.$ready->id, $e->getMessage());
        }

        $this->originals->down = true;
        $this->assertSame($ready->id, $raws->confirmUpload($ready->refresh())->id);
        $this->originals->down = false;

        Log::spy();
        $mismatch = $raws->startUpload($this->album, 'IMG_2.CR3', 1000, now()->addHour());
        $this->originals->put($mismatch->original_key, 999);
        $raws->confirmUpload($mismatch);
        Log::shouldHaveReceived('warning')
            ->with('RAW upload has an unexpected size.', [
                'raw' => $mismatch->id,
                'declared' => 1000,
                'actual' => 999,
            ])
            ->once();

        $toReject = $raws->startUpload($this->album, 'IMG_3.CR3', 500, now()->addHour());
        $this->originals->put($toReject->original_key, 500);
        $raws->confirmUpload($toReject);
        $raws->reject($toReject->refresh(), str_repeat('a', 64));
        Log::shouldHaveReceived('warning')
            ->with('RAW file refused: the content is not RAW.', ['raw' => $toReject->id])
            ->once();

        $expiredUpload = $raws->startUpload($this->album, 'IMG_4.CR3', 500, now()->subMinute());
        $this->originals->put($expiredUpload->original_key, 500);
        $raws->confirmUpload($expiredUpload);
        $raws->abandon($expiredUpload->refresh(), now()->addHour());
        $this->assertNull($expiredUpload->refresh()->deleted_at);

        // restore prefers bytes over bytes_declared
        $this->account->forceFill(['raw_quota_bytes' => 500])->save();
        $heavy = $raws->startUpload($this->album, 'Heavy.CR3', 100, now()->addHour());
        $this->originals->put($heavy->original_key, 100);
        $raws->confirmUpload($heavy);
        $heavy->forceFill(['bytes' => 1000])->save();
        $raws->delete($this->album, [$heavy->id]);

        $thrown = false;
        try {
            $raws->restore($this->album, [$heavy->id]);
        } catch (QuotaExceeded) {
            $thrown = true;
        }
        $this->assertTrue($thrown);
        $this->account->forceFill(['raw_quota_bytes' => null])->save();

        // Multibyte case-insensitive freeNames with sidecar pairing
        $liveZiedas = $raws->startUpload($this->album, 'Žiedas.CR3', 500, now()->addHour());
        $this->originals->put($liveZiedas->original_key, 500);
        $raws->confirmUpload($liveZiedas);

        $trashedZiedas = $raws->startUpload($this->album, 'žiedas.cr3', 500, now()->addHour());
        $trashedXmp = $raws->startUpload($this->album, 'ŽIEDAS.xmp', 100, now()->addHour());
        $trashedA1 = $raws->startUpload($this->album, 'Ąžuolas.cr3', 500, now()->addHour());
        $trashedA2 = $raws->startUpload($this->album, 'ąžuolas.cr3', 500, now()->addHour());
        foreach ([$trashedZiedas, $trashedA1, $trashedA2] as $item) {
            $this->originals->put($item->original_key, 500);
            $raws->confirmUpload($item);
        }
        $this->originals->put($trashedXmp->original_key, 100);
        $raws->confirmUpload($trashedXmp);
        $raws->delete($this->album, [$trashedZiedas->id, $trashedXmp->id, $trashedA1->id, $trashedA2->id]);

        $restoredCount = $raws->restore($this->album, [$trashedZiedas->id, $trashedXmp->id, $trashedA1->id, $trashedA2->id]);
        $this->assertSame(4, $restoredCount);
        $this->assertSame('žiedas [2].cr3', $trashedZiedas->refresh()->original_name);
        $this->assertSame('ŽIEDAS [2].xmp', $trashedXmp->refresh()->original_name);
        $this->assertSame('Ąžuolas.cr3', $trashedA1->refresh()->original_name);
        $this->assertSame('ąžuolas [2].cr3', $trashedA2->refresh()->original_name);

        // eraseExpired return value
        $this->account->plan = Plan::Free;
        $this->account->save();
        $this->travel((int) config('ftdsk.raw.erase_after_days') + 1)->days();
        $this->assertTrue($raws->eraseExpired($liveZiedas->refresh(), function (): void {}));
    }

    public function test_upload_intake_plan_continues_through_batch_and_uses_multibyte_case_folding(): void
    {
        $intake = app(UploadIntake::class);
        $this->ready('Done.jpg');
        $doneVerdicts = $intake->plan($this->album, [
            new DeclaredFile('Done.jpg', 1000),
            new DeclaredFile('Next.jpg', 1000),
        ])['verdicts'];
        $this->assertSame([Verdict::DONE, Verdict::UPLOAD], [$doneVerdicts[0]->status, $doneVerdicts[1]->status]);

        $this->accepted('žiedas.jpg', str_repeat('a', 1000));
        $this->accepted('ŽIEDAS (2).jpg', str_repeat('b', 2000));

        // 1st no collision, 2nd multibyte collides with existing and batch reservation
        $collisionPlan = $intake->plan($this->album, [
            new DeclaredFile('Fresh.jpg', 1000),
            new DeclaredFile('žiedas.jpg', 3000),
            new DeclaredFile('ŽIEDAS (3).jpg', 4000),
        ])['verdicts'];
        $this->assertNull($collisionPlan[0]->keepAs);
        $this->assertSame('žiedas (4).jpg', $collisionPlan[1]->keepAs);

        // Existing numbered copy match + subsequent collision in the same call
        $resumeAndCollide = $intake->plan($this->album, [
            new DeclaredFile('žiedas.jpg', 2000),
            new DeclaredFile('Fresh2.jpg', 1000),
            new DeclaredFile('žiedas.jpg', 5000),
        ])['verdicts'];
        $this->assertSame(Verdict::DONE, $resumeAndCollide[0]->status);
        $this->assertSame('žiedas (3).jpg', $resumeAndCollide[2]->keepAs);
    }

    public function test_gallery_access_and_controller_paths(): void
    {
        $access = app(GalleryAccess::class);

        $nullModeAlbum = clone $this->album;
        $nullModeAlbum->access_mode = null;
        $this->assertSame(GuestAccess::Closed, $access->of($nullModeAlbum, $this->app['session.store']));
        $this->assertSame('20010db812345678::/64', $access->network('2001:db8:1234:5678:8000::1'));
        $this->assertSame('not-an-ip', $access->network('not-an-ip'));
        $this->assertSame('0000000000000000::/64', $access->network('::1:192.0.2.1'));

        $this->album->forceFill([
            'access_mode' => AccessMode::Password,
            'password_hash' => bcrypt('secret123'),
        ])->save();
        $session = $this->app['session.store'];
        $this->assertTrue($access->unlock($this->album, $session, 'secret123'));
        $this->assertTrue($session->has('gallery_access.'.$this->album->id));

        // GalleryController::raw returns 403 gallery.closed when Password mode has null hash
        $this->account->forceFill(['plan' => Plan::Plus])->save();
        $this->album->forceFill([
            'raw_for_guests' => true,
            'password_hash' => null,
        ])->save();

        $this->get('/jonas/'.$this->album->slug.'/raw')
            ->assertStatus(403)
            ->assertViewIs('gallery.closed');

        // webSize Cache-Control no-store, private + photo section_order + zip sizes
        $p1 = $this->ready('SecB/one.jpg');
        $p2 = $this->ready('SecA/two.jpg');
        $web1 = Photo::previewKey($this->album->id, $p1->id, 'web', str_repeat('a', 16), 'jpg');
        $web2 = Photo::previewKey($this->album->id, $p2->id, 'web', str_repeat('b', 16), 'jpg');
        app(PreviewStore::class)->put($web1, 'w1', 'image/jpeg');
        app(PreviewStore::class)->put($web2, 'w2', 'image/jpeg');
        $this->transitions->addPreview($p1, new StoredPreview('web', $web1, 2));
        $this->transitions->addPreview($p2, new StoredPreview('web', $web2, 2));

        $this->album->forceFill([
            'access_mode' => AccessMode::Open,
            'section_order' => ['SecA', 'SecB'],
        ])->save();

        $plannedWeb = app(ZipPlanner::class)->plan($this->album, ZipVariant::Web)[0];
        $webPart = app(ZipPartTransitions::class)->create($this->album->refresh(), $plannedWeb);
        app(ZipPartTransitions::class)->markReady($webPart);

        $webRes = $this->asNewBrowser()->get('/jonas/'.$this->album->slug.'/'.$p1->id.'/web');
        $webRes->assertRedirect();
        $cc = (string) $webRes->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cc);
        $this->assertStringContainsString('private', $cc);

        $photoRes = $this->asNewBrowser()->get('/jonas/'.$this->album->slug.'/'.$p1->id)->assertOk();
        $this->assertSame(2, $photoRes->viewData('number'));

        $zipRes = $this->asNewBrowser()->get('/jonas/'.$this->album->slug.'/zip')->assertOk();
        $sizes = $zipRes->viewData('sizes');
        $this->assertSame(
            GalleryLinks::route('gallery.zip', ['photographer' => 'jonas', 'gallery' => $this->album->slug]),
            $sizes['original'],
        );

        // unlock RateLimiter key, clear, session regenerate, and intended redirect check
        $this->album->forceFill([
            'access_mode' => AccessMode::Password,
            'password_hash' => bcrypt('goodpass'),
        ])->save();
        $back = route('gallery.show', ['photographer' => 'jonas', 'gallery' => $this->album->slug]);
        $rateKey = 'gallery-password:'.$this->album->id.'|127.0.0.1';
        RateLimiter::clear($rateKey);

        $this->asNewBrowser()
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->post('/jonas/'.$this->album->slug, ['password' => 'wrongpass'])
            ->assertRedirect($back);
        $this->assertSame(1, RateLimiter::attempts($rateKey));

        $oldSessionId = session()->getId();
        $unlockRes = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withSession(['url.intended' => $back.'-evil'])
            ->post('/jonas/'.$this->album->slug, ['password' => 'goodpass']);
        $unlockRes->assertRedirect($back);
        $this->assertSame(0, RateLimiter::attempts($rateKey));
        $this->assertNotSame($oldSessionId, session()->getId());
    }
}
