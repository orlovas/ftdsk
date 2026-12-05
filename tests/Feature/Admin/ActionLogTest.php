<?php

namespace Tests\Feature\Admin;

use App\Enums\ActorType;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Models\Admin;
use App\Services\ActionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * W1a: žurnalas action_log – rašytojas, meta ir komandos (D-205, WP-10).
 */
class ActionLogTest extends TestCase
{
    use CreatesAdmins;
    use RefreshDatabase;

    public function test_admin_commands_are_logged_as_cli_with_the_admin_as_target(): void
    {
        $this->artisan('ftdsk:admin-create', ['email' => 'help@example.lt', '--role' => 'support'])
            ->expectsQuestion('password', self::ADMIN_PASSWORD)
            ->expectsQuestion('password again', self::ADMIN_PASSWORD)
            ->assertSuccessful();
        $this->artisan('ftdsk:admin-reset-totp', ['email' => 'help@example.lt'])->assertSuccessful();
        $this->artisan('ftdsk:admin-disable', ['email' => 'help@example.lt'])->assertSuccessful();

        $admin = Admin::query()->sole();
        $entries = ActionLogEntry::query()->orderBy('id')->get();

        $this->assertSame(['admin_created', 'admin_totp_reset', 'admin_disabled'], $entries->pluck('action')->all());
        foreach ($entries as $entry) {
            $this->assertSame(ActorType::Cli, $entry->actor_type);
            $this->assertNull($entry->actor_id);
            $this->assertSame('admin', $entry->target_type);
            $this->assertSame($admin->id, $entry->target_id);
            $this->assertNull($entry->ip);
        }
        $this->assertSame(['role' => 'support'], $entries[0]->meta);
        $this->assertNoSecretsInTheLog('help@example.lt');
    }

    public function test_meta_takes_only_listed_keys_with_ids_and_parameters(): void
    {
        $log = app(ActionLog::class);

        $log->cli(LoggedAction::AdminCreated, null, ['role' => 'support', 'locked' => true]);
        $log->cli(LoggedAction::AdminCreated, null, ['role' => '01JZ0000000000000000000000']);
        $this->assertSame(
            [['role' => 'support', 'locked' => true], ['role' => '01JZ0000000000000000000000']],
            ActionLogEntry::query()->orderBy('id')->pluck('meta')->all(),
        );

        foreach ([
            ['email' => 'x'],
            ['password' => 'x'],
            ['token' => 'x'],
            ['code' => 123456],
            ['otp' => '123456'],
            ['sum' => 'x'],
            ['slug' => 'viktorija-foto'],
            ['album' => 'Wedding'],
            ['owner' => 'Viktorija'],
            ['role' => 'owner@example.lt'],
            ['role' => 'Mūsų vestuvės'],
            ['role' => 'Wedding'],
            ['role' => hash('sha256', 'x')],
            ['role' => ['a' => 1]],
            [0 => 'x'],
        ] as $meta) {
            try {
                $log->cli(LoggedAction::AdminCreated, null, $meta);
                $this->fail('meta accepted: '.json_encode($meta));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2, ActionLogEntry::query()->count());
    }

    public function test_rows_cannot_be_changed_or_deleted_even_quietly(): void
    {
        app(ActionLog::class)->cli(LoggedAction::AdminDisabled);

        foreach ([
            fn (ActionLogEntry $entry) => $entry->save(),
            fn (ActionLogEntry $entry) => $entry->saveQuietly(),
            fn (ActionLogEntry $entry) => $entry->delete(),
            fn (ActionLogEntry $entry) => $entry->deleteQuietly(),
        ] as $i => $change) {
            $entry = ActionLogEntry::query()->sole();
            $entry->action = 'login';

            try {
                $change($entry);
                $this->fail("change $i went through");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('admin_disabled', DB::table('action_log')->value('action'));
        $this->assertSame(1, DB::table('action_log')->count());
    }

    private function assertNoSecretsInTheLog(string $email = self::ADMIN_EMAIL): void
    {
        $raw = json_encode(DB::table('action_log')->get(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString($email, $raw);
        $this->assertStringNotContainsString(hash('sha256', $email), $raw);
        $this->assertStringNotContainsString(self::ADMIN_PASSWORD, $raw);
    }
}
