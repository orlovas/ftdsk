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

    /** Ekranai, kurie žurnalą tik skaito. */
    private const READERS = 'app/Admin/';

    public function test_the_table_is_reached_only_through_its_model(): void
    {
        // DB::table('action_log'), žalias SQL ar kitas modelis su ta pačia lentele apeitų visas kitas patikras.
        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database']) as $file) {
            if ($file === self::MODEL || str_ends_with($file, '_create_action_log.php')) {
                continue;
            }
            if (preg_match('/[\'"]action_log[\'"]/', $this->codeWithoutComments($file)) === 1) {
                $violations[] = $file;
            }
        }

        $this->assertSame([], $violations, 'action_log pasiekiama tik per '.self::MODEL.'.');
    }

    public function test_only_the_writer_writes_and_nobody_updates_or_deletes(): void
    {
        $write = '/->(save|saveQuietly|update|updateQuietly|delete|deleteQuietly|forceDelete|insert|upsert|fill|forceFill|increment|decrement|touch|push)\(|::(create|forceCreate|insert|upsert|destroy|truncate|query\(\)->(update|delete))\(/';
        $change = '/->(update|updateQuietly|delete|deleteQuietly|forceDelete|upsert|increment|decrement|touch|truncate)\(|::(destroy|truncate)\(/';

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database']) as $file) {
            $code = $this->codeWithoutComments($file);

            if ($file === self::MODEL || preg_match('/\bActionLogEntry\b/', $code) !== 1) {
                continue;
            }

            if ($file === self::WRITER) {
                foreach ($this->findAll($change, $code) as $hit) {
                    $violations[] = "$file: $hit";
                }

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

        $this->assertSame([], $violations, 'Į action_log rašo tik '.self::WRITER.', ir tik naujas eilutes.');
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
