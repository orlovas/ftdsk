<?php

namespace Tests\Feature;

use App\Enums\Plan;
use App\Models\Account;
use App\Support\AccountEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Paskyros el. pašto patikra (AccountEmail): RFC forma, domene privalomas taškas, ilgis ir unikalumas.
 */
class AccountEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_normal_address_is_accepted_and_tidied(): void
    {
        $this->assertSame('vardas@example.lt', AccountEmail::validate('  Vardas@Example.LT '));
    }

    #[DataProvider('addressesWithoutADottedDomain')]
    public function test_an_address_without_a_dot_in_the_domain_is_refused(string $address): void
    {
        try {
            AccountEmail::validate($address);
            $this->fail('Adresas be taško domene turėjo būti atmestas.');
        } catch (ValidationException $e) {
            $this->assertSame([__('ftdsk.email.invalid')], $e->errors()['email']);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function addressesWithoutADottedDomain(): array
    {
        return [
            'a@b' => ['a@b'],
            'localhost' => ['vardas@localhost'],
        ];
    }

    #[DataProvider('validAddresses')]
    public function test_ordinary_addresses_still_pass(string $address): void
    {
        $this->assertSame($address, AccountEmail::validate($address));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validAddresses(): array
    {
        return [
            'plain' => ['vardas@example.lt'],
            'subdomain' => ['vardas@mail.example.co.uk'],
            'plus tag' => ['vardas+foto@example.lt'],
            'punycode' => ['vardas@xn--mnchen-3ya.de'],
        ];
    }

    public function test_the_registration_rules_refuse_it_too(): void
    {
        $validator = validator(['email' => 'a@b'], ['email' => AccountEmail::rules()], AccountEmail::messages());

        $this->assertTrue($validator->fails());
        $this->assertSame([__('ftdsk.email.invalid')], $validator->errors()->get('email'));
    }

    public function test_an_address_taken_by_another_account_is_refused_with_the_same_wording_as_always(): void
    {
        $taken = new Account(['plan' => Plan::Free]);
        $taken->slug = 'uzimtas';
        $taken->email = 'uzimtas@example.lt';
        $taken->save();

        try {
            AccountEmail::validate('uzimtas@example.lt');
            $this->fail('Užimtas adresas turėjo būti atmestas.');
        } catch (ValidationException $e) {
            $this->assertSame([__('ftdsk.email.taken')], $e->errors()['email']);
        }
    }
}
