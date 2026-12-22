<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ftdsk:database-role atvejai, kurie baigiasi nepalietę bazės. Teisės su tikru PostgreSQL – tests/Integration.
 */
class DatabaseRoleCommandTest extends TestCase
{
    public function test_without_a_separate_role_nothing_is_done(): void
    {
        foreach ([null, '', DB::connection()->getConfig('username')] as $username) {
            config(['ftdsk.database_role.username' => $username, 'ftdsk.database_role.password' => 'x']);

            $this->assertSame(0, Artisan::call('ftdsk:database-role'));
            $this->assertStringContainsString('nothing to do', Artisan::output());
        }
    }

    public function test_a_wrong_name_or_an_empty_password_is_refused(): void
    {
        foreach ([['Ftdsk App', 'x'], ['app"; drop table accounts; --', 'x'], ['ftdsk_app', '']] as [$username, $password]) {
            config(['ftdsk.database_role.username' => $username, 'ftdsk.database_role.password' => $password]);

            $this->assertSame(1, Artisan::call('ftdsk:database-role'), $username);
        }
    }
}
