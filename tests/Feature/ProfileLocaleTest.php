<?php

namespace Tests\Feature;

use App\Jobs\SendAlbumBlockedNotice;
use App\Jobs\SendEmailChangedNotice;
use App\Mail\AlbumBlocked;
use App\Mail\EmailChanged;
use App\Mail\EmailChangeLink;
use App\Mail\LoginLink;
use App\Models\Account;
use App\Models\Album;
use App\Services\EmailChangeIssuer;
use App\Services\LoginLinkIssuer;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * Paskyros kalbos pasirinkimas profilyje (D-331, LOC4). Ką paskyros kalba keičia, kai ji jau įrašyta, tikrina LocaleCoreTest;
 * čia – kad fotografas ją pasirenka pats.
 */
class ProfileLocaleTest extends TestCase
{
    use RefreshDatabase;

    private string $device;

    private Account $account;

    private string $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->device = $this->signIn();
        $this->account = $this->accountOf($this->device);
        $this->other = Locales::other(Locales::default());
    }

    public function test_the_profile_offers_every_language_and_marks_the_one_in_use(): void
    {
        // Pakviesta paskyra kalbos neturi: pažymėta ta, kuria kabinetas rodomas iš tikrųjų.
        $this->assertNull($this->account->locale);
        $this->assertSame(Locales::default(), $this->markedOn($this->profile()));

        $this->account->forceFill(['locale' => $this->other])->save();
        $this->assertSame($this->other, $this->markedOn($this->profile()));

        foreach (Locales::all() as $page) {
            foreach (Locales::all() as $offered) {
                $this->assertTrue(Lang::hasForLocale('ftdsk.profile.locale_names.'.$offered, $page), $page.': '.$offered);
            }
        }
    }

    public function test_choosing_a_language_turns_the_cabinet_to_it_at_once_and_back(): void
    {
        $stranger = $this->accountOf($this->signIn());

        foreach ([$this->other, Locales::default()] as $locale) {
            $this->save(['locale' => $locale])->assertRedirect(route('app.profile'))->assertSessionHasNoErrors();
            $this->assertSame($locale, $this->account->fresh()->locale);

            $this->profile()
                ->assertSee('<html lang="'.$locale.'"', false)
                ->assertSee(__('ftdsk.profile.saved', [], $locale));
        }

        $this->assertNull($stranger->fresh()->locale);
    }

    public function test_letters_follow_the_choice(): void
    {
        Mail::fake();
        $this->account->forceFill(['email' => 'jonas@example.com'])->save();

        $this->save(['locale' => $this->other])->assertSessionHasNoErrors();
        app(LoginLinkIssuer::class)->send('jonas@example.com');

        Mail::assertSent(LoginLink::class, fn (LoginLink $mail): bool => $mail->hasTo('jonas@example.com') && $mail->locale === $this->other);
    }

    public function test_letters_that_do_not_go_through_the_account_address_follow_the_choice_too(): void
    {
        Mail::fake();
        $this->account->forceFill(['email' => 'senas@example.com', 'slug' => 'jonas'])->save();
        $this->save(['locale' => $this->other])->assertSessionHasNoErrors();

        $album = Album::query()->create(['account_id' => $this->account->id, 'slug' => 'vestuves-bcdfgh', 'title' => 'Vestuvės']);
        $album->forceFill(['blocked_at' => now(), 'blocked_reason' => 'x'])->save();
        (new SendAlbumBlockedNotice($album->id))->handle();
        Mail::assertSent(AlbumBlocked::class, fn (AlbumBlocked $mail): bool => $mail->hasTo('senas@example.com') && $mail->locale === $this->other);

        $url = '';
        app(EmailChangeIssuer::class)->send($this->account->id, 'naujas@example.com');
        Mail::assertSent(EmailChangeLink::class, function (EmailChangeLink $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('naujas@example.com') && $mail->locale === $this->other;
        });

        // Eilė testuose netikra (TestCase): pastatytą užduotį vykdo pats testas.
        $this->asNewBrowser()->post($url)->assertOk();
        Queue::pushed(SendEmailChangedNotice::class)->sole()->handle();
        Mail::assertSent(EmailChanged::class, fn (EmailChanged $mail): bool => $mail->hasTo('senas@example.com') && $mail->locale === $this->other);
    }

    public function test_a_notice_queued_before_the_language_was_added_still_goes_out(): void
    {
        Mail::fake();

        // Eilė atkuria objektą be konstruktoriaus: senoje užduotyje lauko „locale“ nėra.
        $old = (new ReflectionClass(SendEmailChangedNotice::class))->newInstanceWithoutConstructor();
        (fn () => $this->oldEmail = 'senas@example.com')->call($old);
        $old->handle();

        Mail::assertSent(EmailChanged::class, fn (EmailChanged $mail): bool => $mail->hasTo('senas@example.com') && $mail->locale === null);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function refused(): array
    {
        return [
            'nežinoma' => ['zz'],
            'tuščia' => [''],
            'didžiosiomis' => ['EN'],
            'su regionu' => ['en-US'],
            'masyvas' => [['en']],
        ];
    }

    #[DataProvider('refused')]
    public function test_a_language_that_is_not_on_the_list_is_refused_and_nothing_is_saved(mixed $locale): void
    {
        $this->account->forceFill(['locale' => $this->other])->save();

        $this->save(['display_name' => 'Ona', 'locale' => $locale])
            ->assertRedirect(route('app.profile'))
            ->assertSessionHasErrors(['locale' => __('ftdsk.profile.locale_invalid', [], $this->other)]);

        $this->assertSame($this->other, $this->account->fresh()->locale);
        $this->assertNull($this->account->fresh()->display_name);

        $this->followingRedirects()->save(['locale' => $locale])
            ->assertOk()
            ->assertSee(__('ftdsk.profile.locale_invalid', [], $this->other));
    }

    public function test_a_form_without_the_language_leaves_it_as_it_was(): void
    {
        $this->account->forceFill(['locale' => $this->other])->save();

        $this->save(['display_name' => 'Ona'])->assertSessionHasNoErrors();

        $this->assertSame($this->other, $this->account->fresh()->locale);
        $this->assertSame('Ona', $this->account->fresh()->display_name);
    }

    public function test_after_another_mistake_the_form_keeps_the_chosen_language_but_does_not_apply_it(): void
    {
        $this->save(['locale' => $this->other, 'booking_url' => 'jonas@example.com'])->assertSessionHasErrors('booking_url');

        $page = $this->profile()->assertSee('<html lang="'.Locales::default().'"', false);
        $this->assertSame($this->other, $this->markedOn($page));
        $this->assertNull($this->account->fresh()->locale);
    }

    private function profile(): TestResponse
    {
        return $this->asDevice($this->device)->get(route('app.profile'))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function save(array $fields): TestResponse
    {
        return $this->asDevice($this->device)->from(route('app.profile'))->post(route('app.profile.update'), $fields);
    }

    /** Vienintelė pažymėta kalba sąraše. */
    private function markedOn(TestResponse $page): string
    {
        preg_match('~<select[^>]*name="locale".*?</select>~s', (string) $page->getContent(), $select);
        $this->assertNotEmpty($select);
        $this->assertSame(count(Locales::all()), substr_count($select[0], '<option'));
        $this->assertSame(1, preg_match_all('~<option value="([^"]+)"\s+selected~', $select[0], $marked));

        return $marked[1][0];
    }
}
