<?php

namespace App\Support;

use App\Enums\Plan;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Straipsnio tekstas: pakaitalai („:trash_days“) iš config/ftdsk.php ir Markdown į HTML. Terminai ir limitai straipsniuose
 * ranka nerašomi. Straipsnio HTML ir nesaugios nuorodos išmetamos.
 */
final class HelpText
{
    private const MARKDOWN = ['html_input' => 'strip', 'allow_unsafe_links' => false];

    /** Dvitaškis po raidės, skaičiaus ar „/“ (adresas, laikas) pakaitalo nepradeda. */
    private const PLACEHOLDER = '/(?<![\p{L}\p{N}_:\/]):([a-z][a-z0-9_]*)/u';

    /**
     * @return array<string, int|float> pakaitalo vardas => reikšmė
     */
    public static function values(): array
    {
        $gigabyte = 1024 ** 3;
        $free = Limits::forPlan(Plan::Free);

        return [
            'trash_days' => (int) config('ftdsk.trash.days'),
            'raw_erase_days' => (int) config('ftdsk.raw.erase_after_days'),
            'free_gb' => (int) $free->quotaShownBytes() / $gigabyte,
            'max_file_mb' => $free->maxFileBytes() / 1024 ** 2,
            'web_px' => (int) config('ftdsk.processing.variants.web.size'),
            'download_link_minutes' => (int) config('ftdsk.download.url_ttl_minutes'),
            'zip_link_hours' => (int) config('ftdsk.zip.link_ttl_hours'),
            'zip_part_gb' => (int) config('ftdsk.zip.max_part_bytes') / $gigabyte,
            'pin_digits' => (int) config('ftdsk.download_pin.digits'),
            'temporary_days' => (int) config('ftdsk.gallery_access.temporary_default_days'),
            'temporary_max_days' => (int) config('ftdsk.gallery_access.temporary_max_days'),
            'login_link_minutes' => (int) config('ftdsk.login.link_ttl_minutes'),
            'invite_days' => (int) config('ftdsk.invite.valid_days'),
            'device_idle_days' => (int) config('ftdsk.device.idle_days'),
            'export_link_days' => (int) config('ftdsk.export.link_days'),
            'withdrawal_days' => (int) config('ftdsk.billing.withdrawal_days'),
        ];
    }

    /** Nežinomas pakaitalas – klaida, kurią pagauna tests/Feature/HelpContentTest. */
    public function fill(string $text, string $locale): string
    {
        $values = self::values();

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $match): string => isset($values[$match[1]])
            ? (string) Number::format($values[$match[1]], maxPrecision: 1, locale: $locale)
            : throw new RuntimeException('Nežinomas pagalbos pakaitalas: '.$match[0]), $text);
    }

    /** Raktas – jau užpildytas tekstas, todėl pakeitus straipsnį, konfigūraciją ar Markdown biblioteką senas HTML nebenaudojamas. */
    public function html(string $markdown, string $locale): HtmlString
    {
        $source = $this->fill($markdown, $locale);

        return new HtmlString(Cache::remember(
            'help.html.'.hash('sha256', InstalledVersions::getVersion('league/commonmark').json_encode(self::MARKDOWN).$source),
            now()->addDays((int) config('ftdsk.help.cache_days')),
            fn (): string => Str::markdown($source, self::MARKDOWN),
        ));
    }
}
