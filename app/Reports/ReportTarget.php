<?php

namespace App\Reports;

use App\Models\Account;
use App\Models\Album;
use App\Models\Photo;
use App\Support\Subdomains;

/**
 * Pranešimo adresas (D-273): sutvarkomas vienodam pavidalui ir, jei veda į esamą ftdsk galeriją ar nuotrauką, susiejamas
 * su jos albumu ir nuotrauka. Adresas, kurio nerandame (svetimas domenas, ištrintas albumas, klaida), priimamas vis tiek:
 * operatorius jį pamatys kortelėje.
 *
 * Albumas susiejamas nepriklausomai nuo būsenos (nepaskelbtas, šiukšlinėje): pranešimas – apie turinį, ne apie tai, ar
 * jis šiandien matomas. Kelio dalys tos pačios kaip routes/web.php galerijos maršrutuose.
 */
final class ReportTarget
{
    private const PHOTO_SEGMENT = '/^[0-9a-z]{26}$/';

    /**
     * Mažosios schemos ir domeno raidės, be „#…“ ir be galinio „/“; be schemos – https. Mūsų domeno adresuose dar ir
     * be „?…“ (galerijos jų nenaudoja). Neišskaidomas tekstas grąžinamas tik apkarpytas.
     */
    public static function normalize(string $input): string
    {
        $trimmed = trim($input);
        $withScheme = preg_match('~^[a-z][a-z0-9+.-]*://~i', $trimmed) === 1 ? $trimmed : 'https://'.$trimmed;
        $parts = parse_url($withScheme);

        if ($parts === false || ! isset($parts['host']) || $parts['host'] === '') {
            return $trimmed;
        }

        $host = strtolower($parts['host']);
        $path = rtrim($parts['path'] ?? '', '/');
        $query = isset($parts['query']) && ! self::isOurs($host) ? '?'.$parts['query'] : '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return strtolower($parts['scheme'] ?? 'https').'://'.$host.$port.$path.$query;
    }

    /**
     * @return array{album_id: string|null, photo_id: string|null}
     */
    public static function resolve(string $normalized): array
    {
        $none = ['album_id' => null, 'photo_id' => null];
        $host = parse_url($normalized, PHP_URL_HOST);

        if (! is_string($host) || ! self::isOurs($host)) {
            return $none;
        }

        $segments = array_values(array_filter(explode('/', (string) parse_url($normalized, PHP_URL_PATH)), fn (string $s): bool => $s !== ''));

        // Subdomene (G4) fotografo vardas – serveris, o ne pirma kelio dalis: jonas.ftd.sk/{galerija}/{nuotrauka}.
        $label = Subdomains::label($host);

        if ($label !== null && Subdomains::eligible($label)) {
            array_unshift($segments, $label);
        }

        if (count($segments) < 2) {
            return $none;
        }

        $accountId = Account::query()->where('slug', strtolower($segments[0]))->value('id');
        $albumId = $accountId === null ? null : Album::query()
            ->where('account_id', $accountId)
            ->where('slug', strtolower($segments[1]))
            ->value('id');

        if ($albumId === null) {
            return $none;
        }

        $photoSegment = strtolower($segments[2] ?? '');
        $photoId = preg_match(self::PHOTO_SEGMENT, $photoSegment) === 1
            ? Photo::query()->where('album_id', $albumId)->whereKey($photoSegment)->value('id')
            : null;

        return ['album_id' => (string) $albumId, 'photo_id' => $photoId === null ? null : (string) $photoId];
    }

    /**
     * Ar sutvarkytas adresas veda į ftdsk (pagrindinį ar galerijų domeną). Svetimas adresas į laišką pranešėjui nerašomas: kitaip forma
     * leistų siųsti ftdsk vardu laiškus su bet kokia nuoroda bet kokiam adresui (Sergej 2026-12-08, Q-098).
     */
    public static function pointsHere(string $normalized): bool
    {
        // /u: Unicode tarpai (NBSP, U+2028, U+3000), valdymo ir formatavimo ženklai bei <, >, " – laiške tai sukurtų antrą nuorodą.
        // Netinkamas UTF-8 (preg_match grąžina false) taip pat atmetamas.
        if ($normalized === '' || preg_match('/[\p{Z}\p{C}<>"]/u', $normalized) !== 0) {
            return false;
        }

        $parts = parse_url($normalized);

        if ($parts === false
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return false;
        }

        return self::isOurs($parts['host']);
    }

    private static function isOurs(string $host): bool
    {
        foreach ([Subdomains::mainHost(), Subdomains::root()] as $ours) {
            if ($ours !== '' && in_array(strtolower($host), [$ours, 'www.'.$ours], true)) {
                return true;
            }
        }

        $label = Subdomains::label($host);

        return $label !== null && Subdomains::eligible($label);
    }
}
