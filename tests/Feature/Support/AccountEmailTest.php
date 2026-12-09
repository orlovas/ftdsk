<?php

namespace Tests\Feature\Support;

use App\Support\AccountEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * T3: AccountEmail tvarkymas, ilgio ir RFC ribos, unikalumas ir lauko vardas.
 */
class AccountEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_email_is_normalized_and_accepted_up_to_254_chars(): void
    {
        $this->assertSame('jonas@example.lt', AccountEmail::validate('  Jonas@Example.LT  '));

        $local = str_repeat('a', 64);
        $domain = str_repeat('b', 61).'.'.str_repeat('c', 61).'.'.str_repeat('d', 62).'.lt';
        $exact254 = $local.'@'.$domain;
        $this->assertSame(254, strlen($exact254));
        $this->assertSame($exact254, AccountEmail::validate($exact254));
    }

    public function test_invalid_inputs_and_too_long_email_fail_on_given_field(): void
    {
        $over254 = str_repeat('a', 64).'@'.str_repeat('b', 61).'.'.str_repeat('c', 61).'.'.str_repeat('d', 63).'.lt';
        $this->assertSame(255, strlen($over254));

        foreach ([null, '', '   ', 123, ['a@b.lt'], 'not-an-email', '@example.lt', 'a@.lt', $over254] as $bad) {
            try {
                AccountEmail::validate($bad, 'new_email');
                $this->fail('Expected ValidationException for invalid email.');
            } catch (ValidationException $e) {
                $this->assertSame([__('ftdsk.email.invalid')], $e->errors()['new_email'] ?? null);
            }
        }
    }

    public function test_taken_email_fails_case_insensitively(): void
    {
        $device = $this->signIn();
        $account = $this->accountOf($device);
        $account->email = 'jonas@example.lt';
        $account->save();

        try {
            AccountEmail::validate(' JONAS@EXAMPLE.LT ');
            $this->fail('Expected ValidationException for taken email.');
        } catch (ValidationException $e) {
            $this->assertSame([__('ftdsk.email.taken')], $e->errors()['email'] ?? null);
        }
    }
}
