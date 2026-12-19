<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Išduota sąskaita nesikeičia ir netrinama (D-276, D-480): modelis tai užtikrina per performUpdate / performDeleteOnModel, o čia
 * tikrinama, kad niekas to neapeitų tipiškomis užklausomis (Invoice::…->update, ->invoices()->update, increment/decrement, DB::table). Kintamajame laikoma užklausa neaptinkama – taisyklė gaudo tipines formas, ne visas. Naujas testas; esami nekeičiami (15 taisyklė).
 */
class InvoiceImmutableTest extends TestCase
{
    private const MODEL = 'app/Models/Invoice.php';

    private const BYPASS = '/\bInvoice::(withoutEvents|destroy|truncate|upsert|insert|insertOrIgnore)\(|->(invoices\(\)|newQuery\(\))\s*->(update|delete|forceDelete|upsert|insert|increment|decrement)\(|\bInvoice::[a-zA-Z]+\([^;]*?\)\s*->(update|delete|forceDelete|upsert|insert|increment|decrement)\(|\$[a-zA-Z]*[iI]nvoice->(increment|decrement)(Quietly)?\(|table\(\s*[\'"]invoices[\'"]/s';

    public function test_the_model_guards_updates_and_deletes_itself(): void
    {
        $code = $this->codeWithoutComments(self::MODEL);

        $this->assertMatchesRegularExpression('/function performUpdate\(/', $code);
        $this->assertMatchesRegularExpression('/function performDeleteOnModel\(/', $code);
        $this->assertDoesNotMatchRegularExpression('/SoftDeletes|Prunable/', $code);
    }

    public function test_nothing_bypasses_the_model_guard(): void
    {
        $violations = [];
        foreach ($this->appFiles() as $file) {
            if ($file === self::MODEL) {
                continue;
            }

            foreach ($this->findAll(self::BYPASS, $this->codeWithoutComments($file)) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations, 'invoices keičiama tik per modelio apsaugą: be masinio update/delete ir be DB::table.');
    }

    public function test_the_rule_catches_bypasses(): void
    {
        foreach ([
            "Invoice::query()->where('id', 1)->update(['amount_net' => 1]);",
            "Invoice::where('kind', 'invoice')->delete();",
            'Invoice::withoutEvents(fn () => $x);',
            "DB::table('invoices')->delete();",
            'Invoice::truncate();',
            '$account->invoices()->update(["amount_net" => 1]);',
            '$invoice->increment("amount_net", 5);',
            '$x->newQuery()->delete();',
        ] as $line) {
            $this->assertSame(1, preg_match(self::BYPASS, $line), $line);
        }

        $this->assertSame(0, preg_match(self::BYPASS, "\$invoice->forceFill(['buyer_name' => 'x'])->save(); Invoice::query()->where('id', 1)->first();"));
    }

    /**
     * @return list<string>
     */
    private function appFiles(): array
    {
        $files = [];
        foreach (['app', 'routes'] as $directory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/'.$directory, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $info) {
                if ($info->isFile() && str_ends_with($info->getFilename(), '.php')) {
                    $files[] = ltrim(substr($info->getPathname(), strlen(dirname(__DIR__, 2))), '/');
                }
            }
        }
        sort($files);

        return $files;
    }

    private function codeWithoutComments(string $file): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents(dirname(__DIR__, 2).'/'.$file)) as $token) {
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
    private function findAll(string $pattern, string $code): array
    {
        preg_match_all($pattern, $code, $matches);

        return array_map(fn (string $hit): string => trim(preg_replace('/\s+/', ' ', $hit) ?? $hit), $matches[0]);
    }
}
