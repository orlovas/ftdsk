<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Services\AdminTotp;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * AdminTotp: tuščia paslaptis ar etiketė nepriimama (phpstan 8), kodas tokiam administratoriui neatitinka.
 */
class AdminTotpGuardsTest extends TestCase
{
    public function test_an_empty_secret_or_label_gives_no_provisioning_uri(): void
    {
        $totp = new AdminTotp;

        foreach ([['', 'owner@example.lt'], ['JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', '']] as [$secret, $email]) {
            try {
                $totp->provisioningUri($secret, $email);
                $this->fail('An empty secret or label must be refused.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_administrator_without_a_secret_never_matches_a_code(): void
    {
        $admin = new Admin;
        $admin->totp_secret = '';

        $this->assertFalse((new AdminTotp)->consume($admin, '123456'));
    }
}
