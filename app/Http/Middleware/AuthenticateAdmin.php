<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Įleidžia į /admin tik prisijungusį ir neišjungtą administratorių (ADR-B17, D-202).
 * Sesija baigiasi po admin.idle_minutes be veiksmų ir po admin.absolute_hours nuo prisijungimo.
 * Administratorius įkeliamas iš bazės kiekvienoje užklausoje, todėl ftdsk:admin-disable nutraukia ir atviras sesijas.
 */
class AuthenticateAdmin
{
    private const LOGGED_IN_AT = 'admin.logged_in_at';

    private const SEEN_AT = 'admin.seen_at';

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('admin')->check()) {
            // Svetimos sesijos (pvz., fotografo ar svečio su atrakinta galerija) neliečiame.
            return redirect()->route('admin.login');
        }

        if (! $this->stillValid($request)) {
            self::end($request);

            return redirect()->route('admin.login');
        }

        $request->session()->put(self::SEEN_AT, now()->getTimestamp());

        $response = $next($request);

        // Administratoriaus puslapiai neturi likti naršyklės ar tarpinių serverių talpykloje ir paieškoje.
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /**
     * Kviečiama iš karto po sėkmingo prisijungimo (po session()->regenerate()).
     */
    public static function startSession(Request $request): void
    {
        $now = now()->getTimestamp();
        $request->session()->put(self::LOGGED_IN_AT, $now);
        $request->session()->put(self::SEEN_AT, $now);
    }

    public static function end(Request $request): void
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function stillValid(Request $request): bool
    {
        $admin = Auth::guard('admin')->user();

        if (! $admin instanceof Admin || $admin->disabled_at !== null) {
            return false;
        }

        $now = now()->getTimestamp();
        $loggedInAt = (int) $request->session()->get(self::LOGGED_IN_AT, 0);
        $seenAt = (int) $request->session()->get(self::SEEN_AT, 0);

        return $now - $loggedInAt < 3600 * (int) config('ftdsk.admin.absolute_hours')
            && $now - $seenAt < 60 * (int) config('ftdsk.admin.idle_minutes');
    }
}
