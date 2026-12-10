<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Account;
use App\Rules\PhotographerSlug;
use App\Support\SlugPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * G1: rezervuoti vardai ir adreso formos taisyklė (D-324).
 */
class ReservedNamesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function slugs(): array
    {
        return [
            'an ordinary address' => ['jonas-foto', null],
            'with digits' => ['studio21', null],
            'a bank-like name is caught only by the exact list' => ['sandbank-foto', null],
            'an exact name' => ['seb', SlugPolicy::NAME],
            'a path of the app' => ['salygos', SlugPolicy::NAME],
            'a competitor' => ['pixieset', SlugPolicy::NAME],
            'a competitor with a hyphen' => ['pic-time', SlugPolicy::NAME],
            'the brand inside a longer word' => ['ftdskfoto', SlugPolicy::PATTERN],
            'the brand at the end' => ['jonas-ftdsk', SlugPolicy::PATTERN],
            'login-' => ['login-seb', SlugPolicy::PATTERN],
            'admin-' => ['adminas', SlugPolicy::PATTERN],
            'support at the end' => ['jonas-support', SlugPolicy::PATTERN],
            'support at the start is fine' => ['support-jonas', null],
            'www with a digit' => ['www2', SlugPolicy::PATTERN],
            'www with a digit and more' => ['www12-foto', SlugPolicy::PATTERN],
            'www followed by a letter is fine' => ['wwwfoto', null],
            'a double hyphen' => ['a--b', SlugPolicy::FORMAT],
            'xn-- prefix' => ['xn--abc', SlugPolicy::FORMAT],
            'a leading hyphen' => ['-ab', SlugPolicy::FORMAT],
            'a trailing hyphen' => ['ab-', SlugPolicy::FORMAT],
            'upper case' => ['Jonas', SlugPolicy::FORMAT],
            'too short' => ['ab', SlugPolicy::LENGTH],
            'too long' => [str_repeat('a', 64), SlugPolicy::LENGTH],
        ];
    }

    #[DataProvider('slugs')]
    public function test_the_policy_decides_each_address(string $slug, ?string $expected): void
    {
        $this->assertSame($expected, SlugPolicy::violation($slug));
        $this->assertSame($expected === null, ! Validator::make(['slug' => $slug], ['slug' => [new PhotographerSlug]])->fails());
    }

    public function test_every_listed_name_is_refused_even_when_it_is_too_short_for_the_form(): void
    {
        $names = (array) config('ftdsk.names.reserved');

        $this->assertNotEmpty($names);
        $this->assertSame(array_values(array_unique($names)), array_values($names), 'a name is listed twice');

        foreach ($names as $name) {
            $this->assertNotNull(SlugPolicy::violation($name), $name);
            $this->assertTrue(Validator::make(['slug' => $name], ['slug' => [new PhotographerSlug]])->fails(), $name);
        }
    }

    public function test_every_first_path_segment_of_the_app_is_reserved(): void
    {
        $segments = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => explode('/', ltrim($route->uri(), '/'))[0])
            // Parametras (galerijos adresas) ir segmentai, kurie pagal formą niekada nebūtų adresu („_previews“), nesvarbūs.
            ->filter(fn (string $segment) => preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $segment) === 1)
            ->unique()
            ->values();

        // Kad palyginimas nebūtų tuščias: šie keliai tikrai yra.
        foreach (['app', 'invite', 'login', 'salygos', 'pranesti', 'admin', 'en', 'up'] as $expected) {
            $this->assertTrue($segments->contains($expected), $expected.' is not a route segment any more: the test no longer sees the routes');
        }

        foreach ($segments as $segment) {
            $this->assertContains($segment, config('ftdsk.names.reserved'), 'The path segment "'.$segment.'" of routes/web.php is not in names.reserved.');
        }
    }

    public function test_every_public_directory_is_reserved(): void
    {
        $directories = collect(scandir(public_path()) ?: [])
            ->filter(fn (string $name) => is_dir(public_path($name)))
            // „.well-known“ ir kiti taškiniai aplankai pagal formą niekada nebūtų adresu.
            ->filter(fn (string $name) => preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $name) === 1)
            ->values();

        // Kad palyginimas nebūtų tuščias: šie aplankai tikrai yra public/.
        foreach (['css', 'js', 'fonts', 'img', 'vendor'] as $expected) {
            $this->assertTrue($directories->contains($expected), $expected.' is not in public/ any more: the test no longer sees the folders');
        }

        foreach ($directories as $directory) {
            $this->assertContains($directory, config('ftdsk.names.reserved'), 'The public/'.$directory.' folder is not in names.reserved: /'.$directory.'/… would be shadowed by the file server.');
        }
    }

    public function test_the_check_command_is_quiet_on_an_empty_database(): void
    {
        $this->assertSame(0, Account::query()->count());

        $this->artisan('ftdsk:check-reserved')->expectsOutputToContain('Visi esami adresai tinka.')->assertSuccessful();
    }

    public function test_the_check_command_lists_existing_addresses_that_are_now_forbidden_and_changes_nothing(): void
    {
        foreach (['jonas-foto' => 'jonas@example.com', 'seb' => 'seb@example.com', 'ftdskfoto' => 'foto@example.com', 'a--b' => 'ab@example.com'] as $slug => $email) {
            $account = new Account;
            $account->slug = $slug;
            $account->plan = Plan::Free;
            $account->email = $email;
            $account->save();
        }

        $this->artisan('ftdsk:check-reserved')
            ->expectsOutputToContain('seb: vardas iš sąrašo')
            ->expectsOutputToContain('ftdskfoto: šablonas')
            ->expectsOutputToContain('a--b: forma')
            ->expectsOutputToContain('Uždraustų esamų adresų: 3')
            ->doesntExpectOutputToContain('jonas-foto')
            ->assertSuccessful();

        $this->assertSame(['a--b', 'ftdskfoto', 'jonas-foto', 'seb'], Account::query()->orderBy('slug')->pluck('slug')->all());
    }

    public function test_the_check_command_is_quiet_when_every_address_is_fine(): void
    {
        $account = new Account;
        $account->slug = 'jonas-foto';
        $account->plan = Plan::Free;
        $account->save();

        $this->artisan('ftdsk:check-reserved')->expectsOutputToContain('Visi esami adresai tinka.')->assertSuccessful();
    }
}
