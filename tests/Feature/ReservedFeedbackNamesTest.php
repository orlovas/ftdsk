<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Support\HumanCheck;
use App\Support\SlugPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Būsimų puslapių keliai (/ideas, /bug-report) negali tapti fotografo adresu.
 */
class ReservedFeedbackNamesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function names(): array
    {
        return ['the idea board' => ['ideas'], 'the bug form' => ['bug-report']];
    }

    #[DataProvider('names')]
    public function test_the_policy_refuses_the_name(string $name): void
    {
        $this->assertSame(SlugPolicy::NAME, SlugPolicy::violation($name));
    }

    #[DataProvider('names')]
    public function test_registration_refuses_the_name(string $name): void
    {
        $this->asNewBrowser()
            ->post(route('register.store'), [
                'email' => 'jonas@example.com',
                'slug' => $name,
                'terms' => '1',
                'started' => Crypt::encryptString((string) (now()->getTimestamp() - 60)),
                HumanCheck::HONEYPOT => '',
            ])
            ->assertSessionHasErrors(['slug' => __('ftdsk.slug.reserved')]);

        $this->assertSame(0, Account::query()->count());
    }
}
