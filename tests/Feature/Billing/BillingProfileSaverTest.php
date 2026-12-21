<?php

namespace Tests\Feature\Billing;

use App\Enums\BuyerType;
use App\Models\Account;
use App\Models\BillingProfile;
use App\Services\BillingProfileSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pirkėjo forma (B4, D-479, D-489): privatus asmuo – vardas, šalis ir dvi žymos; įmonė – pavadinimas, kodas, adresas.
 * Šalis – tik iš config (B11). Laikas sustabdytas.
 */
class BillingProfileSaverTest extends TestCase
{
    use RefreshDatabase;

    private const string NOW = '2027-03-01 12:00:00';

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(self::NOW);
        config(['ftdsk.billing.countries' => ['LT'], 'ftdsk.billing.terms_version' => '2027-03-01']);
        $this->account = $this->accountOf($this->signIn());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_person_gives_a_name_a_country_and_two_consents(): void
    {
        $profile = $this->save(['buyer_type' => 'person', 'name' => '  Ona Žėrutė ', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1']);

        $this->assertSame(BuyerType::Person, $profile->buyer_type);
        $this->assertSame('Ona Žėrutė', $profile->name);
        $this->assertSame('LT', $profile->country);
        $this->assertNull($profile->address);
        $this->assertSame(self::NOW, $profile->terms_accepted_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-01', $profile->terms_version);
        $this->assertSame(self::NOW, $profile->immediate_start_at?->format('Y-m-d H:i:s'));
    }

    public function test_a_person_cannot_continue_without_the_immediate_start_mark(): void
    {
        $this->assertRefused(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1'], 'immediate_start');
    }

    public function test_company_fields_a_person_sends_are_not_stored(): void
    {
        $profile = $this->save([
            'buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1',
            'company_code' => '305000000', 'vat_code' => 'LT100000000', 'address' => 'Gedimino pr. 1, Vilnius',
        ]);

        $this->assertNull($profile->company_code);
        $this->assertNull($profile->vat_code);
        $this->assertNull($profile->address);
    }

    public function test_a_person_is_not_stopped_by_junk_in_the_hidden_company_fields(): void
    {
        $profile = $this->save([
            'buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1',
            'company_code' => str_repeat('9', 50), 'address' => "bad\u{202E}", 'vat_code' => str_repeat('x', 50),
        ]);

        $this->assertNull($profile->company_code);
        $this->assertNull($profile->address);
        $this->assertNull($profile->vat_code);
    }

    public function test_a_wrong_buyer_type_gets_our_own_text_not_the_framework_one(): void
    {
        try {
            $this->save(['buyer_type' => 'reseller', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1']);
            $this->fail('Expected a refusal.');
        } catch (ValidationException $e) {
            $this->assertSame([__('billing.error.invalid')], $e->errors()['buyer_type']);
        }
    }

    public function test_a_company_gives_name_code_and_address_and_has_no_withdrawal_mark(): void
    {
        $profile = $this->save([
            'buyer_type' => 'company', 'name' => 'UAB Kadras', 'company_code' => '305000000', 'vat_code' => '',
            'address' => 'Gedimino pr. 1, Vilnius', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1',
        ]);

        $this->assertSame(BuyerType::Company, $profile->buyer_type);
        $this->assertSame('305000000', $profile->company_code);
        $this->assertNull($profile->vat_code);
        $this->assertSame('Gedimino pr. 1, Vilnius', $profile->address);
        $this->assertNull($profile->immediate_start_at);
    }

    public function test_a_company_needs_a_code_and_an_address(): void
    {
        $base = ['buyer_type' => 'company', 'name' => 'UAB Kadras', 'country' => 'LT', 'terms' => '1'];

        $this->assertRefused($base + ['address' => 'Vilnius'], 'company_code');
        $this->assertRefused($base + ['company_code' => '305000000'], 'address');
    }

    public function test_only_the_configured_countries_are_sold_to(): void
    {
        $this->assertRefused(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LV', 'terms' => '1', 'immediate_start' => '1'], 'country');

        config(['ftdsk.billing.countries' => ['LT', 'LV']]);

        $this->assertSame('LV', $this->save(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LV', 'terms' => '1', 'immediate_start' => '1'])->country);
    }

    public function test_the_terms_and_a_name_are_required_and_the_type_is_one_of_two(): void
    {
        $this->assertRefused(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'immediate_start' => '1'], 'terms');
        $this->assertRefused(['buyer_type' => 'person', 'name' => '   ', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1'], 'name');
        $this->assertRefused(['buyer_type' => 'reseller', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1'], 'buyer_type');
        $this->assertRefused(['buyer_type' => 'person', 'name' => str_repeat('a', 201), 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1'], 'name');
        $this->assertRefused(['buyer_type' => 'person', 'name' => "Ona\u{202E}", 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1'], 'name');
    }

    public function test_a_second_save_updates_the_same_row_and_renews_the_consent_time(): void
    {
        $this->save(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1']);

        Carbon::setTestNow('2027-03-05 08:00:00');
        $this->save(['buyer_type' => 'company', 'name' => 'UAB Kadras', 'company_code' => '305000000', 'address' => 'Vilnius', 'country' => 'LT', 'terms' => '1']);

        $this->assertSame(1, BillingProfile::query()->count());
        $profile = BillingProfile::query()->findOrFail($this->account->id);
        $this->assertSame('UAB Kadras', $profile->name);
        $this->assertSame('2027-03-05 08:00:00', $profile->terms_accepted_at?->format('Y-m-d H:i:s'));
        $this->assertNull($profile->immediate_start_at, 'The mark of the earlier save does not survive a switch to a company.');
    }

    public function test_a_refused_save_changes_nothing(): void
    {
        $this->save(['buyer_type' => 'person', 'name' => 'Ona', 'country' => 'LT', 'terms' => '1', 'immediate_start' => '1']);

        $this->assertRefused(['buyer_type' => 'person', 'name' => 'Kita', 'country' => 'LV', 'terms' => '1', 'immediate_start' => '1'], 'country');

        $this->assertSame('Ona', BillingProfile::query()->findOrFail($this->account->id)->name);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function save(array $input): BillingProfile
    {
        return app(BillingProfileSaver::class)->save($this->account, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function assertRefused(array $input, string $field): void
    {
        try {
            $this->save($input);
            $this->fail("Expected the field {$field} to be refused.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
