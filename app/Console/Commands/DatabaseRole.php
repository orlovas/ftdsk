<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * Sukuria ar sutvarko PostgreSQL rolę, kuria jungiasi programa: ji skaito ir rašo duomenis, bet nekeičia schemos,
 * nekuria rolių ir bazių. Paleidžia išleidimas po migracijų tuo pačiu savininko prisijungimu (compose.prod.yaml,
 * paslauga „migrate“); pakartotinai paleidus rezultatas tas pats. Rolės vardas ir slaptažodis – DB_APP_USERNAME ir
 * DB_APP_PASSWORD. Kai jie sutampa su prisijungusiu vartotoju ar nenurodyti (vietinė aplinka), nieko nedaro.
 */
class DatabaseRole extends Command
{
    protected $signature = 'ftdsk:database-role';

    protected $description = 'Sukuria programos PostgreSQL rolę be schemos teisių ir suteikia jai teises į duomenis';

    public function handle(): int
    {
        $role = (string) config('ftdsk.database_role.username');
        $password = (string) config('ftdsk.database_role.password');
        $connection = DB::connection();

        if ($role === '' || $role === $connection->getConfig('username')) {
            $this->line('no separate application role: nothing to do');

            return self::SUCCESS;
        }

        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $role) !== 1 || $password === '') {
            $this->error('DB_APP_USERNAME must be a plain lower-case name and DB_APP_PASSWORD must not be empty');

            return self::FAILURE;
        }

        try {
            $connection->transaction(fn () => $this->grant($connection, $role, $password));
        } catch (Throwable $exception) {
            // Klaidos tekste būtų visas SQL sakinys su slaptažodžiu, o išvestis patenka į išleidimo žurnalą.
            $this->error('the application role was not set up: '.$exception::class.' (SQLSTATE '.$exception->getCode().')');

            return self::FAILURE;
        }

        $this->line('application role "'.$role.'" is ready');

        return self::SUCCESS;
    }

    private function grant(Connection $connection, string $role, string $password): void
    {
        $name = '"'.$role.'"';
        $secret = $connection->getPdo()->quote($password, PDO::PARAM_STR);
        $database = '"'.str_replace('"', '""', (string) $connection->getDatabaseName()).'"';

        // Nepavykęs sakinys su slaptažodžiu nepatenka ir į PostgreSQL žurnalą (galioja iki transakcijos galo).
        $connection->statement("set local log_min_error_statement = 'panic'");

        if ($connection->selectOne('select 1 from pg_roles where rolname = ?', [$role]) === null) {
            $connection->statement("create role {$name}");
        }

        $connection->statement("alter role {$name} with login nosuperuser nocreatedb nocreaterole noreplication nobypassrls password {$secret}");
        $connection->statement('revoke create on schema public from public');
        $connection->statement("revoke create on schema public from {$name}");
        $connection->statement("grant connect on database {$database} to {$name}");
        $connection->statement("grant usage on schema public to {$name}");
        $connection->statement("grant select, insert, update, delete on all tables in schema public to {$name}");
        $connection->statement("grant usage, select, update on all sequences in schema public to {$name}");
        // Lentelės, kurias sukurs vėlesnės šio savininko migracijos.
        $connection->statement("alter default privileges in schema public grant select, insert, update, delete on tables to {$name}");
        $connection->statement("alter default privileges in schema public grant usage, select, update on sequences to {$name}");
        // Migracijų sąrašą programa tik skaito.
        $connection->statement("revoke insert, update, delete on migrations from {$name}");
    }
}
