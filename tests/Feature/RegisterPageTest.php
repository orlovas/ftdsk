<?php

namespace Tests\Feature;

use App\Support\HumanCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * G6: /registracija ekranų apipavidalinimas, klaidų prieinamumas ir angliškų šablonų tekstai.
 */
class RegisterPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_renders_lt_layout_and_display_heading(): void
    {
        $this->asNewBrowser()
            ->get(route('register'))
            ->assertOk()
            ->assertSee(__('register.title'))
            ->assertSee('display-font', false)
            ->assertSee('page--register', false)
            ->assertSee('button--block', false)
            ->assertSee(route('login'), false);
    }

    public function test_register_views_render_in_english(): void
    {
        $previous = app()->getLocale();
        app()->setLocale('en');

        try {
            $this->withViewErrors([])
                ->view('register.create', [
                    'started' => '1',
                    'honeypot' => HumanCheck::HONEYPOT,
                ])
                ->assertSee('Sign up')
                ->assertSee('Address')
                ->assertSee('display-font', false);

            $this->view('register.sent', [
                'email' => 'jonas@example.com',
                'minutes' => 30,
            ])
                ->assertSee('Check your email')
                ->assertSee('jonas@example.com')
                ->assertSee('display-font', false)
                ->assertSee('page--register', false);

            $this->view('register.confirm', [
                'token' => 'token-123',
                'email' => 'jonas@example.com',
            ])
                ->assertSee('Confirm your email?')
                ->assertSee('Confirm and continue')
                ->assertSee('display-font', false)
                ->assertSee('page--register', false);
        } finally {
            app()->setLocale($previous);
        }
    }

    public function test_validation_errors_mark_fields_invalid_and_link_descriptions(): void
    {
        $this->asNewBrowser()
            ->from(route('register'))
            ->post(route('register.store'), $this->form(['slug' => 'admin']))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('ftdsk.slug.reserved'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="register-slug-error"', false)
            ->assertSee('aria-describedby="register-slug-hint register-slug-error"', false);

        $this->asNewBrowser()
            ->from(route('register'))
            ->post(route('register.store'), $this->form(['terms' => null]))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('register.error.terms'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="register-terms-error"', false)
            ->assertSee('aria-describedby="register-terms-error"', false);

        $this->asNewBrowser()
            ->from(route('register'))
            ->post(route('register.store'), $this->form(['email' => 'bad']))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('ftdsk.email.invalid'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="register-email-error"', false)
            ->assertSee('aria-describedby="register-email-error"', false);

        $this->asNewBrowser()
            ->from(route('register'))
            ->post(route('register.store'), $this->form(['slug' => 'Ab_c']))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('ftdsk.slug.format'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="register-slug-error"', false)
            ->assertSee('aria-describedby="register-slug-hint register-slug-error"', false);

        $this->asNewBrowser()
            ->post(route('register.store'), $this->form())
            ->assertRedirect(route('register'));

        $this->asNewBrowser()
            ->from(route('register'))
            ->post(route('register.store'), $this->form(['email' => 'kitas@example.com']))
            ->assertRedirect(route('register'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee(__('register.slug_taken'))
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('id="register-slug-error"', false)
            ->assertSee('aria-describedby="register-slug-hint register-slug-error"', false);
    }

    public function test_login_page_links_to_registration(): void
    {
        $this->asNewBrowser()
            ->get(route('login'))
            ->assertOk()
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee(__('register.no_account'));
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function form(array $override = []): array
    {
        return array_filter([
            'email' => 'jonas@example.com',
            'slug' => 'jonas',
            'terms' => '1',
            'started' => Crypt::encryptString((string) (now()->getTimestamp() - 60)),
            ...$override,
        ], fn (mixed $value): bool => $value !== null);
    }
}
