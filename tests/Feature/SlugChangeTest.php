<?php

namespace Tests\Feature;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Models\Account;
use App\Models\ActionLogEntry;
use App\Services\ActionLog;
use App\Services\AlbumCreator;
use App\Services\SlugChanger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * D-346: fotografas pats keičia adreso dalį, kol neturi nė vienos paskelbtos galerijos.
 */
class SlugChangeTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->account->forceFill(['slug' => 'jonas'])->save();
    }

    public function test_the_form_shows_the_current_address_while_nothing_is_published(): void
    {
        $this->asDevice($this->device)->get(route('app.slug'))
            ->assertOk()
            ->assertSee(__('ftdsk.slug.change_title'))
            ->assertSee('name="slug"', false)
            ->assertSee('value="jonas"', false);
    }

    public function test_the_address_changes_and_the_old_one_is_free_at_once(): void
    {
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'jonas-foto'])
            ->assertRedirect(route('app.slug'))
            ->assertSessionHas('slug_saved');

        $this->assertSame('jonas-foto', $this->account->refresh()->slug);

        $other = new Account(['plan' => $this->account->plan]);
        $other->slug = 'jonas';
        $other->email = 'kitas@example.com';
        $other->save();
        $this->assertTrue($other->exists, 'The old address is free immediately.');
    }

    public function test_the_change_is_logged_with_both_addresses_and_nothing_else(): void
    {
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'jonas-foto'])->assertRedirect();

        $entry = ActionLogEntry::query()->where('action', LoggedAction::SlugChanged->value)->sole();
        $this->assertSame(ActorType::System, $entry->actor_type);
        $this->assertSame($this->account->id, $entry->target_id);
        $this->assertSame(['old_slug' => 'jonas', 'new_slug' => 'jonas-foto'], $entry->meta);
    }

    public function test_an_account_without_an_address_gets_one_and_the_log_has_only_the_new_one(): void
    {
        $this->account->forceFill(['slug' => null])->save();

        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'naujas'])->assertRedirect();

        $this->assertSame('naujas', $this->account->refresh()->slug);
        $this->assertSame(['new_slug' => 'naujas'], ActionLogEntry::query()->where('action', 'slug_changed')->sole()->meta);
    }

    public function test_capital_letters_are_lowercased_and_spaces_trimmed(): void
    {
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => '  Jonas-Foto '])->assertRedirect();

        $this->assertSame('jonas-foto', $this->account->refresh()->slug);
    }

    public function test_the_same_rules_as_for_any_new_address_apply(): void
    {
        $taken = new Account(['plan' => $this->account->plan]);
        $taken->slug = 'uzimtas';
        $taken->email = 'uzimtas@example.com';
        $taken->save();

        foreach (['ab', 'Su Tarpu', 'jonas--x', '-jonas', 'admin', 'login-jonas', 'uzimtas'] as $bad) {
            $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => $bad])->assertSessionHasErrors('slug');
        }

        $this->assertSame('jonas', $this->account->refresh()->slug);
        $this->assertSame(0, ActionLogEntry::query()->where('action', 'slug_changed')->count());
    }

    public function test_an_empty_an_unchanged_and_a_non_text_address_are_refused_without_an_error_page(): void
    {
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => ''])->assertSessionHasErrors('slug');
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'jonas'])->assertSessionHasErrors(['slug' => __('ftdsk.slug.change_same')]);
        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => ['jonas-foto']])->assertSessionHasErrors('slug');

        $this->assertSame('jonas', $this->account->refresh()->slug);
    }

    public function test_the_address_is_locked_after_the_first_publication_even_if_the_gallery_is_trashed(): void
    {
        $album = app(AlbumCreator::class)->createDraft($this->account, 'Vestuvės');
        $album->forceFill(['published_at' => now(), 'trashed_at' => now()])->save();

        $this->asDevice($this->device)->get(route('app.slug'))->assertOk()->assertDontSee('name="slug"', false)->assertSee(__('ftdsk.slug.change_locked'));

        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'jonas-foto'])
            ->assertSessionHasErrors(['slug' => __('ftdsk.slug.change_locked')]);

        $this->assertSame('jonas', $this->account->refresh()->slug);
    }

    public function test_an_unpublished_draft_does_not_lock_the_address(): void
    {
        app(AlbumCreator::class)->createDraft($this->account, 'Juodraštis');

        $this->asDevice($this->device)->post(route('app.slug.update'), ['slug' => 'jonas-foto'])->assertRedirect(route('app.slug'));

        $this->assertSame('jonas-foto', $this->account->refresh()->slug);
    }

    public function test_the_service_turns_a_lost_race_for_an_address_into_the_taken_error(): void
    {
        $taken = new Account(['plan' => $this->account->plan]);
        $taken->slug = 'uzimtas';
        $taken->email = 'uzimtas@example.com';
        $taken->save();

        try {
            app(SlugChanger::class)->change($this->account, 'uzimtas', null);
            $this->fail('A taken address must not be saved.');
        } catch (ValidationException $e) {
            $this->assertSame([__('ftdsk.slug.taken')], $e->errors()['slug']);
        }

        $this->assertSame('jonas', $this->account->refresh()->slug);
    }

    public function test_the_log_refuses_a_slug_meta_that_is_not_an_address(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(ActionLog::class)->record(ActorType::System, null, LoggedAction::SlugChanged, $this->account, ['new_slug' => 'jonas@example.com'], null);
    }

    public function test_the_address_page_is_closed_to_a_browser_without_a_device(): void
    {
        $this->asNewBrowser()->get(route('app.slug'))->assertUnauthorized();
        $this->asNewBrowser()->post(route('app.slug.update'), ['slug' => 'svetimas'])->assertUnauthorized();
        $this->assertSame('jonas', $this->account->refresh()->slug);
    }
}
