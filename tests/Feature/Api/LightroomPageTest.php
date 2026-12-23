<?php

namespace Tests\Feature\Api;

use App\Console\Commands\BuildPluginZip;
use App\Models\ApiToken;
use App\Models\DeviceSession;
use App\Services\ApiTokens;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Kabineto puslapis „Lightroom“ (L6, L7, L15): įskiepio tokenai.
 */
class LightroomPageTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
    }

    public function test_the_page_needs_a_device_and_is_in_the_cabinet_menu(): void
    {
        $this->asNewBrowser()->get('/app/lightroom')->assertStatus(401);

        $this->asDevice($this->device)->get(route('app.albums'))->assertOk()->assertSee(route('app.lightroom'), false);
        $this->asDevice($this->device)->get(route('app.lightroom'))->assertOk()->assertSee(__('lightroom.title'));
    }

    public function test_a_new_token_is_shown_once_and_kept_nowhere_in_plain_text(): void
    {
        $response = $this->create('MacBook')->assertOk()->assertSee('MacBook');

        $this->assertSame(1, preg_match('/value="([a-f0-9]{64})"/', (string) $response->getContent(), $shown));
        $this->assertSame(hash('sha256', $shown[1]), ApiToken::query()->sole()->token_hash);
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString($shown[1], (string) json_encode(session()->all()));

        $this->asDevice($this->device)->get(route('app.lightroom'))->assertSee('MacBook')->assertDontSee($shown[1]);
    }

    public function test_a_token_needs_a_short_name(): void
    {
        $this->create('')->assertSessionHasErrors('name');
        $this->create('   ')->assertSessionHasErrors('name');
        $this->create(str_repeat('a', ApiToken::NAME_LENGTH + 1))->assertSessionHasErrors('name');

        $this->assertSame(0, ApiToken::query()->count());
    }

    public function test_one_token_above_the_limit_is_refused_with_an_explanation(): void
    {
        config(['ftdsk.api.max_tokens' => 1]);
        $this->create('one')->assertOk();

        $this->create('two')->assertSessionHasErrors(['name' => __('lightroom.limit', ['max' => 1])]);

        $this->assertSame(1, ApiToken::query()->count());
    }

    public function test_a_refusal_on_the_page_that_shows_a_token_returns_to_the_token_list(): void
    {
        config(['ftdsk.api.max_tokens' => 1]);
        $this->create('one')->assertOk();

        // Puslapis su ką tik sukurtu tokenu yra POST atsakymas: tuo adresu GET nėra, todėl grįžti ten negalima.
        foreach (['', 'two'] as $name) {
            $this->from(route('app.lightroom.tokens.store'));
            $this->create($name)->assertRedirect(route('app.lightroom'))->assertSessionHasErrors('name');
        }
    }

    public function test_only_own_active_tokens_are_listed_and_can_be_revoked(): void
    {
        $mine = $this->issue($this->device, 'Mine-token');
        $other = $this->signIn();
        $theirs = $this->issue($other, 'Theirs-token');

        $this->asDevice($this->device)->get(route('app.lightroom'))->assertSee('Mine-token')->assertDontSee('Theirs-token');
        $this->asDevice($this->device)->post(route('app.lightroom.tokens.revoke', ['token' => $theirs->id]))->assertNotFound();
        $this->assertNull($theirs->fresh()?->revoked_at);

        $this->asDevice($this->device)->post(route('app.lightroom.tokens.revoke', ['token' => $mine->id]))
            ->assertRedirect(route('app.lightroom'));

        $this->assertNotNull($mine->fresh()?->revoked_at);
        $this->asDevice($this->device)->get(route('app.lightroom'))->assertDontSee('Mine-token');
    }

    public function test_the_download_link_appears_only_when_there_is_a_plugin(): void
    {
        config(['ftdsk.plugin.download_url' => null]);
        $this->asDevice($this->device)->get(route('app.lightroom'))->assertSee(__('lightroom.download_soon'));

        config(['ftdsk.plugin.download_url' => 'https://example.test/ftdsk.zip']);

        $this->asDevice($this->device)->get(route('app.lightroom'))->assertSee('https://example.test/ftdsk.zip', false)
            ->assertDontSee(__('lightroom.download_soon'));
    }

    public function test_the_hint_about_guest_selections_names_the_menu_item_of_the_plugin(): void
    {
        $info = File::get(base_path(BuildPluginZip::SOURCE.'/Info.lua'));
        $this->assertSame(1, preg_match("/LrLibraryMenuItems = \\{\\s*\\{ title = '([^']+)\\.\\.\\.'/", $info, $item));

        foreach (['lt', 'en'] as $locale) {
            $this->assertStringContainsString('Library → Plug-in Extras → '.$item[1].'.', __('lightroom.selections', [], $locale));
        }

        $this->asDevice($this->device)->get(route('app.lightroom'))->assertSee(__('lightroom.selections'));
        config(['ftdsk.plugin.download_url' => null]);
        $this->asDevice($this->device)->get(route('app.lightroom'))->assertDontSee(__('lightroom.selections'));
    }

    public function test_a_form_sent_again_leaves_one_working_token(): void
    {
        $form = ['name' => 'MacBook', 'form' => $this->formId()];

        $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), $form)
            ->assertOk()->assertDontSee(__('lightroom.replaced'));
        $first = ApiToken::query()->sole();

        $second = $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), $form)
            ->assertOk()->assertSee(__('lightroom.replaced'));

        $this->assertNotNull($first->refresh()->revoked_at);
        $active = ApiToken::query()->whereNull('revoked_at')->sole();
        // Parodyta paslaptis – būtent likusio galioti tokeno.
        $this->assertSame(1, preg_match('/id="token-secret" type="text" value="([^"]+)"/', (string) $second->getContent(), $shown));
        $this->assertTrue(app(ApiTokens::class)->authenticate($shown[1])?->is($active));
    }

    public function test_a_form_whose_token_was_revoked_creates_nothing_more(): void
    {
        $form = ['name' => 'MacBook', 'form' => $this->formId()];
        $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), $form)->assertOk();
        ApiToken::query()->update(['revoked_at' => now()]);

        $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), $form)
            ->assertRedirect(route('app.lightroom'))
            ->assertSessionHasErrors(['name' => __('lightroom.repeated')]);

        $this->assertSame(1, ApiToken::query()->count());
    }

    /** Įrenginys atjungiamas jau praėjus AuthenticateDevice, kaip per el. pašto keitimą kitame įrenginyje. */
    public function test_a_device_disconnected_during_the_request_gets_no_token(): void
    {
        $revoked = false;
        DB::listen(function (QueryExecuted $query) use (&$revoked): void {
            if (! $revoked && str_contains($query->sql, 'from "accounts"')) {
                $revoked = true;
                DeviceSession::query()->update(['revoked_at' => now()]);
            }
        });

        $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), ['name' => 'MacBook'])->assertForbidden();

        $this->assertTrue($revoked);
        $this->assertSame(0, ApiToken::query()->count());
    }

    private function formId(): string
    {
        $html = (string) $this->asDevice($this->device)->get(route('app.lightroom'))->getContent();
        $this->assertSame(1, preg_match('/name="form" value="([0-9A-Za-z]{26})"/', $html, $found));

        return $found[1];
    }

    /**
     * @return TestResponse<Response>
     */
    private function create(string $name): TestResponse
    {
        return $this->asDevice($this->device)->post(route('app.lightroom.tokens.store'), ['name' => $name]);
    }

    private function issue(string $device, string $name): ApiToken
    {
        return app(ApiTokens::class)->issue($this->accountOf($device), $name)['token'];
    }
}
