<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Žurnalas action_log tik prirašomas (D-205): niekas jo eilučių nekeičia ir netrina, rašo vienas servisas.
 * Pagalbiniai metodai kaip ArchitectureTest (testams kopija leidžiama, 7 taisyklė); jo paties nekeičiame (15 taisyklė).
 */
class ActionLogTest extends TestCase
{
    private const WRITER = 'app/Services/ActionLog.php';

    private const MODEL = 'app/Models/ActionLogEntry.php';

    private const MIGRATION = 'database/migrations/2026_12_06_000000_create_action_log.php';

    /** Ekranai, kurie žurnalą tik skaito. */
    private const READERS = 'app/Admin/';

    public function test_the_table_is_reached_only_through_its_model(): void
    {
        // DB::table('action_log'), DB::delete('delete from action_log ...') ar kitas modelis su ta pačia lentele apeitų
        // visas kitas patikras: lentelės vardas kode leidžiamas tik modelyje, migracijoje ir rašytojo klaidų tekstuose.
        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database']) as $file) {
            if (in_array($file, [self::MODEL, self::MIGRATION, self::WRITER], true)) {
                continue;
            }
            if (preg_match('/action_log\b/', $this->codeWithoutComments($file)) === 1) {
                $violations[] = $file;
            }
        }

        $writer = $this->codeWithoutComments(self::WRITER);
        foreach ($this->findAll('/\bDB::|->(saveQuietly|withoutEvents|update|updateQuietly|delete|deleteQuietly|forceDelete|upsert|increment|decrement|touch|truncate)\(|::(withoutEvents|destroy|truncate)\(/', $writer) as $hit) {
            $violations[] = self::WRITER.": $hit";
        }

        foreach ($this->findAll('/Prunable|SoftDeletes/', $this->codeWithoutComments(self::MODEL)) as $hit) {
            $violations[] = self::MODEL.": $hit";
        }

        $this->assertSame([], $violations, 'action_log pasiekiama tik per '.self::MODEL.', rašytojas tik prideda eilutes.');
    }

    public function test_only_the_writer_and_the_screens_use_the_model_and_screens_only_read(): void
    {
        $write = '/->(save|saveQuietly|update|updateQuietly|delete|deleteQuietly|forceDelete|insert|insertOrIgnore|upsert|fill|forceFill|increment|decrement|touch|push|withoutEvents)\(|::(create|forceCreate|insert|upsert|destroy|truncate|withoutEvents)\(/';

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database']) as $file) {
            $code = $this->codeWithoutComments($file);

            if (in_array($file, [self::MODEL, self::WRITER], true) || preg_match('/\bActionLogEntry\b/', $code) !== 1) {
                continue;
            }

            if (! str_starts_with($file, self::READERS)) {
                $violations[] = "$file: ActionLogEntry naudojamas ne rašytojo ir ne ekrano faile";

                continue;
            }

            foreach ($this->findAll($write, $code) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations, 'Į action_log rašo tik '.self::WRITER.', ekranai tik skaito.');
    }

    private function repoPath(string $relative): string
    {
        return dirname(__DIR__, 2).'/'.$relative;
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function repoPhpFiles(array $directories): array
    {
        $files = [];
        foreach ($directories as $directory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->repoPath($directory), FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $info) {
                if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                    $files[] = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
                }
            }
        }
        sort($files);

        return $files;
    }

    private function codeWithoutComments(string $file): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents($this->repoPath($file))) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $token[1];
            } else {
                $code .= $token;
            }
        }

        return $code;
    }

    /**
     * @return list<string>
     */
    private function findAll(string $pattern, string $subject): array
    {
        preg_match_all($pattern, $subject, $found);

        return array_map(trim(...), $found[0]);
    }
}
