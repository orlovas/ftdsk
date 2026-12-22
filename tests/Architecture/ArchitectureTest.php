<?php

namespace Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Taisyklės iš CLAUDE.md ir 08-AI-CODING-RULES, kurias galima patikrinti mašina.
 * Sergej nebeskaito kodo ieškodamas šių pažeidimų: čia jie krenta į raudoną.
 *
 * Testo nekeisk, kad praeitų (taisyklė 15). Jei taisyklė pasenusi – sustok ir paklausk.
 */
class ArchitectureTest extends TestCase
{
    /** Vienintelė vieta, kur keičiama nuotraukos būsena ir deleted_at (7 invariantas). */
    private const PHOTO_STATE_OWNER = 'app/Services/PhotoTransitions.php';

    /**
     * Kitų modelių „status“ (ne nuotraukos) savininkai: juose tikrinami tik deleted_at ir archived_at. Sutarta su Sergej
     * 2026-12-08 (Q-097): taisyklė saugo nuotraukos būseną, o pranešimo apie turinį būsena keičiama savo vienoje vietoje.
     *
     * @var list<string>
     */
    private const OTHER_STATUS_OWNERS = [
        'app/Http/Controllers/ReportController.php', // naujas pranešimas: status = new (R1)
        'app/Services/AlbumBlocker.php', // pranešimo sprendimas (R2)
    ];

    /**
     * RAW failo deleted_at keičia tik RawTransitions (Q-118, dėl Q-106). Šiame faile netikrinamas tik deleted_at;
     * „status“ ir „archived_at“ jam draudžiami kaip visiems, o kad jis neliestų nuotraukų, tikrina RawStateTest.
     */
    private const RAW_STATE_OWNER = 'app/Services/RawTransitions.php';

    /** Saugyklos, kurių erase() įgyvendinime yra tikras trynimo kvietimas (D-364). */
    private const ERASING_STORES = [
        'app/Storage/S3OriginalStore.php',
        'app/Storage/FolderPreviewStore.php',
    ];

    /** Nuotraukų formatai, kurių repozitorijoje būti negali (37 taisyklė). */
    private const FORBIDDEN_IMAGE_EXTENSIONS = [
        'jpg', 'jpeg', 'heic', 'heif', 'webp', 'tif', 'tiff', 'cr2', 'cr3', 'arw', 'nef', 'dng',
    ];

    /** Pradinio puslapio ir maketo nuotraukos (Unsplash licencija, Sergej sprendimas PR #81). */
    private const ALLOWED_IMAGE_PREFIXES = [
        'docs/landing/mockup/img/',
        'public/img/landing/',
    ];

    public function test_storage_sdks_are_reachable_only_through_the_store_classes(): void
    {
        // 6 invariantas ir 9 taisyklė: S3 / Storage fasadas tik app/Storage viduje.
        $pattern = '/\bAws\\\\|Facades\\\\Storage\b|\bStorage::|\bS3Client\b|->disk\(/';

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes']) as $file) {
            if (str_starts_with($file, 'app/Storage/')) {
                continue;
            }
            foreach ($this->findAll($pattern, $this->codeWithoutComments($file)) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations, 'Saugykla pasiekiama tik per OriginalStore / ArchiveStore / PreviewStore.');
    }

    public function test_photo_status_and_deleted_at_change_in_one_place_only(): void
    {
        // 7 invariantas ir 10 taisyklė; archived_at – 3 invariantas (rašomas tik po patikrintos kopijos).
        $patterns = [
            '/->(status|deleted_at|archived_at)\s*=(?!=)/',
            '/->(update|forceFill|fill|create|updateOrCreate)\(\s*\[[^\]]*[\'"](status|deleted_at|archived_at)[\'"]\s*=>/s',
        ];

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes']) as $file) {
            if ($file === self::PHOTO_STATE_OWNER) {
                continue;
            }
            $checked = in_array($file, self::OTHER_STATUS_OWNERS, true)
                ? array_map(fn (string $pattern): string => str_replace('status|', '', $pattern), $patterns)
                : $patterns;
            if ($file === self::RAW_STATE_OWNER) {
                $checked = array_map(fn (string $pattern): string => str_replace('deleted_at|', '', $pattern), $checked);
            }
            foreach ($checked as $pattern) {
                foreach ($this->findAll($pattern, $this->codeWithoutComments($file)) as $hit) {
                    $violations[] = "$file: $hit";
                }
            }
        }

        $this->assertSame([], $violations, 'Būsena, deleted_at ir archived_at keičiami tik '.self::PHOTO_STATE_OWNER.'.');
    }

    public function test_nothing_is_physically_deleted_from_storage(): void
    {
        // 2 invariantas: tik deleted_at / trashed_at. Išimtis (D-364) – saugyklų erase(), žr. testą žemiau.
        $pattern = '/\b(deleteObjects?|forceDelete|unlink|rmdir|deleteDirectory)\s*\(/';

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes']) as $file) {
            if (in_array($file, self::ERASING_STORES, true)) {
                continue;
            }
            foreach ($this->findAll($pattern, $this->codeWithoutComments($file)) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations, 'Fizinis trynimas – tik saugyklų erase(), kurį kviečia TrashPurger.');
    }

    public function test_only_the_trash_purger_erases_from_storage(): void
    {
        // D-364: fiziškai trina tik šiukšlinės komandos paslauga. FolderPreviewStore ir kitos saugyklos tik įgyvendina.
        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes']) as $file) {
            if ($file === 'app/Services/TrashPurger.php' || str_starts_with($file, 'app/Storage/')) {
                continue;
            }
            foreach ($this->findAll('/(->|::)erase\w*\s*\(/', $this->codeWithoutComments($file)) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations, 'erase() kviečia tik app/Services/TrashPurger.php.');
    }

    public function test_errors_are_not_silenced(): void
    {
        // 14 taisyklė: nėra @ ir tuščio catch.
        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database']) as $file) {
            $tokens = token_get_all(file_get_contents($this->repoPath($file)));
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];

                if ($token === '@') {
                    $violations[] = "$file: @ klaidų nutildymas";

                    continue;
                }

                if (is_array($token) && $token[0] === T_CATCH) {
                    $j = $i;
                    while ($j < $count && $tokens[$j] !== '{') {
                        $j++;
                    }
                    $j++;
                    while ($j < $count && is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        $j++;
                    }
                    if (($tokens[$j] ?? null) === '}') {
                        $violations[] = "$file:{$token[2]}: tuščias catch";
                    }
                }
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_static_analysis_and_tests_are_not_weakened(): void
    {
        // 16 taisyklė: neišjungiamos patikros, kad būtų žalia.
        $pattern = '/@phpstan-ignore|@psalm-suppress|ignoreErrors|baseline/';

        $violations = [];
        foreach ($this->repoPhpFiles(['app', 'routes', 'database', 'tests']) as $file) {
            if ($file === 'tests/Architecture/ArchitectureTest.php') {
                continue;
            }
            foreach ($this->findAll($pattern, file_get_contents($this->repoPath($file))) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $phpstan = file_get_contents($this->repoPath('phpstan.neon'));
        foreach ($this->findAll($pattern, $phpstan) as $hit) {
            $violations[] = "phpstan.neon: $hit";
        }

        $this->assertSame([], $violations);

        $this->assertSame(1, preg_match('/^\s*level:\s*(\d+|max)\s*$/m', $phpstan, $level), 'phpstan.neon turi nurodyti lygį.');
        $this->assertTrue(
            $level[1] === 'max' || (int) $level[1] >= 6,
            'Larastan lygis negali būti mažesnis nei 6 (dabar '.$level[1].').',
        );

        $skips = [];
        foreach ($this->repoPhpFiles(['tests']) as $file) {
            if ($file === 'tests/Architecture/ArchitectureTest.php') {
                continue;
            }
            foreach ($this->findAll('/markTestSkipped|markTestIncomplete/', file_get_contents($this->repoPath($file))) as $hit) {
                $skips[] = "$file: $hit";
            }
        }
        $this->assertSame([], $skips, 'Testas, kuris praleidžiamas, taisomas arba trinamas (34 taisyklė).');
    }

    public function test_every_migration_is_reversible(): void
    {
        // 28 taisyklė.
        $irreversible = [];
        foreach ($this->repoPhpFiles(['database/migrations']) as $file) {
            if (preg_match('/function\s+down\s*\(/', file_get_contents($this->repoPath($file))) !== 1) {
                $irreversible[] = $file;
            }
        }

        $this->assertSame([], $irreversible, 'Migracija be down(): nekeičiama migracija galima tik su aiškiu Sergej sutikimu.');
    }

    public function test_interface_text_lives_in_language_files_only(): void
    {
        // 38 taisyklė: šablonuose – tik __('...'), jokio įrašyto teksto.
        $violations = [];
        foreach ($this->repoBladeFiles() as $file) {
            $source = file_get_contents($this->repoPath($file));

            foreach ($this->findAll('/\b(?:placeholder|title|alt|aria-label)\s*=\s*"([^"{]*\p{L}{2,}[^"{]*)"/u', $source) as $hit) {
                $violations[] = "$file: atributas su tekstu: $hit";
            }

            foreach ($this->visibleBladeText($source) as $text) {
                $violations[] = "$file: tekstas šablone: $text";
            }
        }

        $this->assertSame([], $violations, 'Sąsajos tekstai – tik lang/lt/*.php.');
    }

    public function test_admin_screens_only_read_and_write_only_through_admin_actions(): void
    {
        // D-198, D-211: routes/admin.php – GET ekranai. Taisyklė, ne sąrašas (Sergej, 2026-12-07, W3): post( leidžiamas tik
        // eilutėje su AuthorizeAdminAction::for( – rašymo veiksmas (D-204); kiti metodai ir withoutMiddleware – niekada.
        // Ar tas middleware tikrai veikia (AuthenticateAdmin anksčiau, vienas maršrutas veiksmui), tikrina AdminActionRoutesTest.
        $this->assertSame(
            [],
            $this->adminRouteWriteViolations((string) file_get_contents($this->repoPath('routes/admin.php'))),
            'routes/admin.php: GET ir post() tik su AuthorizeAdminAction::for(), be withoutMiddleware.',
        );
    }

    public function test_the_admin_route_rule_catches_writes_outside_admin_actions(): void
    {
        // Kad patikra nėra tuščia: jai paduodamos blogos eilutės.
        $source = implode("\n", [
            "Route::get('/a', A::class)->name('a');",
            "Route::post('/b', B::class)->middleware(AuthorizeAdminAction::for(AdminAction::IssueInvite))->name('b');",
            "Route::post('/c', C::class)->name('c');",
            "Route::delete('/d', D::class)->middleware(AuthorizeAdminAction::for(AdminAction::ChangeEmail));",
            "Route::post('/e', E::class)->middleware(AuthorizeAdminAction::for(AdminAction::ChangeEmail))->withoutMiddleware(X::class);",
            "Route::match(['post'], '/f', F::class);",
        ]);

        $this->assertSame([
            'line 3: post(',
            'line 4: delete(',
            'line 5: withoutMiddleware(',
            'line 6: match(',
        ], $this->adminRouteWriteViolations($source));
    }

    /**
     * @return list<string>
     */
    private function adminRouteWriteViolations(string $source): array
    {
        $violations = [];
        foreach (explode("\n", $source) as $number => $line) {
            foreach ($this->findAll('/\b(post|put|patch|delete|options|any|match|resource|apiResource|withoutMiddleware)\s*\(/i', $line) as $hit) {
                if (preg_match('/^post\b/i', $hit) === 1 && str_contains($line, 'AuthorizeAdminAction::for(')) {
                    continue;
                }

                $violations[] = 'line '.($number + 1).": $hit";
            }
        }

        return $violations;
    }

    public function test_admin_code_sees_no_storage_and_no_secrets(): void
    {
        // D-207: administravimas nemato failų; D-211: jokių maišų, žetonų ir TOTP paslapčių ekranuose; D-506: ir PIN.
        $violations = [];
        $files = array_merge(
            $this->repoPhpFiles(['app/Admin']),
            $this->repoFiles(['resources/views/admin'], 'php'),
            ['app/Http/Controllers/AdminLoginController.php', 'app/Http/Middleware/AuthenticateAdmin.php', 'routes/admin.php'],
        );

        foreach ($files as $file) {
            $source = file_get_contents($this->repoPath($file));

            if (preg_match('/App\\\\Storage\\\\/', $source) === 1) {
                $violations[] = "$file: App\\Storage";
            }

            foreach ($this->findAll('/\b(token_hash|password_hash|temp_password_hash|totp_secret|download_pin_encrypted)\b/', $source) as $hit) {
                $violations[] = "$file: $hit";
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_no_photographs_are_committed(): void
    {
        // 37 taisyklė: svetimų nuotraukų (ir vestuvių archyvo) repozitorijoje nėra.
        $found = [];
        $skip = ['vendor', 'node_modules', '.git', 'storage'];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->repoPath(''), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $info) {
            $relative = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
            if (in_array(explode('/', $relative)[0], $skip, true)) {
                continue;
            }
            if (array_any(self::ALLOWED_IMAGE_PREFIXES, fn (string $prefix): bool => str_starts_with($relative, $prefix))) {
                continue;
            }
            if ($info->isFile() && in_array(strtolower($info->getExtension()), self::FORBIDDEN_IMAGE_EXTENSIONS, true)) {
                $found[] = $relative;
            }
        }

        $this->assertSame([], $found, 'Testams – sugeneruoti vaizdai, ne tikros nuotraukos.');
    }

    private function repoPath(string $relative): string
    {
        return rtrim(dirname(__DIR__, 2).'/'.$relative, '/').($relative === '' ? '/' : '');
    }

    /**
     * @param  list<string>  $directories
     * @return list<string> keliai nuo repozitorijos šaknies
     */
    private function repoPhpFiles(array $directories): array
    {
        return $this->repoFiles($directories, 'php');
    }

    /**
     * @return list<string>
     */
    private function repoBladeFiles(): array
    {
        return $this->repoFiles(['resources/views'], 'blade.php');
    }

    /**
     * @param  list<string>  $directories
     * @return list<string>
     */
    private function repoFiles(array $directories, string $suffix): array
    {
        $files = [];
        foreach ($directories as $directory) {
            if (! is_dir($this->repoPath($directory))) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->repoPath($directory), FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $info) {
                if ($info->isFile() && str_ends_with($info->getFilename(), '.'.$suffix)) {
                    $files[] = ltrim(substr($info->getPathname(), strlen($this->repoPath(''))), '/');
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * PHP failo kodas be komentarų: kad paaiškinimas „čia nėra ->status = ...“ nesukeltų klaidingo pavojaus.
     */
    private function codeWithoutComments(string $file): string
    {
        $code = '';
        foreach (token_get_all(file_get_contents($this->repoPath($file))) as $token) {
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

    /**
     * Matomas tekstas Blade šablone, išmetus Blade, HTML, <script> ir <style>.
     *
     * @return list<string>
     */
    private function visibleBladeText(string $source): array
    {
        $source = preg_replace([
            '/\{\{--.*?--\}\}/s',
            '/<!--.*?-->/s',
            '/<(script|style)\b.*?<\/\1>/is',
            '/@php\b.*?@endphp/s',
            '/\{!!.*?!!\}/s',
            '/\{\{.*?\}\}/s',
            '/@[A-Za-z]+\s*(\((?:[^()]|(?1))*\))?/',
            '/<[^>]*>/s',
        ], ' ', $source) ?? '';

        $texts = [];
        foreach (preg_split('/\R/', $source) ?: [] as $line) {
            $line = trim($line);
            if (preg_match('/\p{L}{2,}/u', $line) === 1) {
                $texts[] = $line;
            }
        }

        return $texts;
    }
}
