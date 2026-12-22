<?php

namespace App\Support;

use RuntimeException;
use SensitiveParameter;

/**
 * Vietinis dažniausių slaptažodžių sąrašas (resources/passwords/common.txt), tikrinamas be išorinių paslaugų ir be
 * didžiųjų/mažųjų raidžių skirtumo. Sąrašas įkeliamas kartą per procesą.
 */
final class CommonPasswords
{
    /** @var array<string, true>|null */
    private static ?array $entries = null;

    public static function path(): string
    {
        return resource_path('passwords/common.txt');
    }

    public static function contains(#[SensitiveParameter] string $password): bool
    {
        return isset(self::entries()[mb_strtolower(trim($password), 'UTF-8')]);
    }

    /**
     * @return array<string, true>
     */
    private static function entries(): array
    {
        if (self::$entries !== null) {
            return self::$entries;
        }

        $path = self::path();

        if (! is_file($path)) {
            throw new RuntimeException('Common password list is missing: '.$path);
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            throw new RuntimeException('Failed to read common password list: '.$path);
        }

        $entries = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $entries[mb_strtolower($trimmed, 'UTF-8')] = true;
        }

        self::$entries = $entries;

        return self::$entries;
    }
}
