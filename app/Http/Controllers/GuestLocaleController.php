<?php

namespace App\Http\Controllers;

use App\Http\GuestLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Įrašo svečio pasirinktą galerijos kalbą į slapuką ir grąžina į tą patį puslapį (D-062, D-096).
 */
final class GuestLocaleController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $locale = $request->post('locale');
        abort_unless(GuestLocale::isSupported($locale), 422);

        /** @var string $locale */
        $target = $this->safeReturnPath($request);

        return redirect()->to($target)->withCookie(GuestLocale::makeCookie($locale));
    }

    private function safeReturnPath(Request $request): string
    {
        $candidate = $request->post('return');
        if (is_string($candidate)) {
            $safe = $this->extractSafePath($candidate, $request);
            if ($safe !== null) {
                return $safe;
            }
        }

        $referer = $request->headers->get('referer');
        if (is_string($referer) && $referer !== '') {
            $safe = $this->extractSafePath($referer, $request);
            if ($safe !== null) {
                return $safe;
            }
        }

        return route('home');
    }

    private function extractSafePath(string $value, Request $request): ?string
    {
        if ($this->isRelativePath($value)) {
            return $value;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        $parsed = parse_url($value);
        if (! is_array($parsed)) {
            return null;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if (($parsed['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        $path = ($parsed['path'] ?? '/') ?: '/';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return $this->isRelativePath($path.$query) ? $path.$query : null;
    }

    private function isRelativePath(string $path): bool
    {
        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//') || str_starts_with($path, '/\\')) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return false;
        }

        return parse_url($path, PHP_URL_SCHEME) === null && parse_url($path, PHP_URL_HOST) === null;
    }
}
