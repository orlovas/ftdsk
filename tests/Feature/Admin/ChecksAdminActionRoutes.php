<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminAction;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use Illuminate\Routing\Route as RoutingRoute;

/**
 * Baltojo rašymo maršrutų sąrašo patikra (D-204, D-211), bendra AdminActionRoutesTest ir AdminLoginTest: pastarasis
 * leidžia rašyti tik prisijungimui, atsijungimui ir maršrutams, kurie šią patikrą praeina (Sergej, 2026-12-07: taisyklė,
 * ne sąrašas).
 */
trait ChecksAdminActionRoutes
{
    private const LOGIN_AND_LOGOUT = ['admin.login.store', 'admin.logout'];

    /**
     * @param  array<int, RoutingRoute>  $routes
     * @return list<string>
     */
    private function adminActionRouteViolations(array $routes): array
    {
        $violations = [];
        $routesByAction = [];

        foreach ($routes as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'admin.')
                || array_diff($route->methods(), ['GET', 'HEAD']) === []
                || in_array($name, self::LOGIN_AND_LOGOUT, true)) {
                continue;
            }

            // gatherMiddleware() neatmeta withoutMiddleware(): atmestas AuthenticateAdmin laikomas nesančiu.
            $middleware = array_values(array_diff(array_filter($route->gatherMiddleware(), 'is_string'), $route->excludedMiddleware()));
            $actions = [];
            $actionAt = null;
            foreach ($middleware as $position => $entry) {
                if (str_starts_with($entry, AuthorizeAdminAction::class.':')) {
                    $actions[] = AdminAction::tryFrom(substr($entry, strlen(AuthorizeAdminAction::class) + 1));
                    $actionAt = $position;
                }
            }

            if (count($actions) !== 1 || $actions[0] === null) {
                $violations[] = "$name: no AdminAction";

                continue;
            }

            $authenticateAt = array_search(AuthenticateAdmin::class, $middleware, true);

            if ($authenticateAt === false) {
                $violations[] = "$name: without AuthenticateAdmin";
            } elseif ($authenticateAt > $actionAt) {
                // Kitaip veiksmas paleidžiamas be sesijos ribų patikros (neveiklumas, absoliutus terminas, išjungtas).
                $violations[] = "$name: AuthenticateAdmin after AuthorizeAdminAction";
            }

            $routesByAction[$actions[0]->value][] = $name;
        }

        foreach ($routesByAction as $action => $names) {
            if (count($names) > 1) {
                sort($names);
                $violations[] = "$action: more than one route (".implode(', ', $names).')';
            }
        }

        sort($violations);

        return $violations;
    }
}
