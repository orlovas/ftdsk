<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminAction;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Baltasis administravimo rašymo maršrutų sąrašas (D-204, D-211): kiekvienas ne GET maršrutas admin.*, išskyrus
 * prisijungimą ir atsijungimą, eina per AuthenticateAdmin (ne atmestą ir anksčiau) ir AuthorizeAdminAction su AdminAction atveju, o kiekvienas
 * atvejis turi ne daugiau kaip vieną maršrutą. W2 tokių maršrutų dar nėra (AdminLoginTest „rašo tik login ir logout“
 * lieka žalias); kad patikra nėra tuščia, antras testas paduoda jai blogų maršrutų.
 */
class AdminActionRoutesTest extends TestCase
{
    private const LOGIN_AND_LOGOUT = ['admin.login.store', 'admin.logout'];

    public function test_every_admin_route_that_writes_goes_through_an_admin_action(): void
    {
        $this->assertSame([], $this->violations(Route::getRoutes()->getRoutes()));
    }

    public function test_the_check_catches_routes_outside_the_whitelist(): void
    {
        Route::middleware('web')->prefix('admin')->name('admin.')->group(function () {
            Route::middleware(AuthenticateAdmin::class)->group(function () {
                Route::post('/x/plain', fn () => 'x')->name('bad.plain');
                Route::delete('/x/delete', fn () => 'x')->name('bad.delete');
                Route::post('/x/unknown', fn () => 'x')->middleware(AuthorizeAdminAction::class.':drop_everything')->name('bad.unknown');
                Route::post('/x/one', fn () => 'x')->middleware(AuthorizeAdminAction::for(AdminAction::IssueInvite))->name('bad.one');
                Route::post('/x/two', fn () => 'x')->middleware(AuthorizeAdminAction::for(AdminAction::IssueInvite))->name('bad.two');
                Route::post('/x/good', fn () => 'x')->middleware(AuthorizeAdminAction::for(AdminAction::ChangeEmail))->name('good');
                Route::get('/x/read', fn () => 'x')->name('read');
            });
            Route::post('/x/open', fn () => 'x')->middleware(AuthorizeAdminAction::for(AdminAction::SendLoginLink))->name('bad.open');
            Route::middleware(AuthenticateAdmin::class)->group(function () {
                Route::post('/x/excluded', fn () => 'x')->middleware(AuthorizeAdminAction::for(AdminAction::SendLoginLink))
                    ->withoutMiddleware(AuthenticateAdmin::class)->name('bad.excluded');
            });
            Route::post('/x/order', fn () => 'x')
                ->middleware([AuthorizeAdminAction::for(AdminAction::SendLoginLink), AuthenticateAdmin::class])->name('bad.order');
        });
        Route::getRoutes()->refreshNameLookups();

        $this->assertSame([
            'admin.bad.delete: no AdminAction',
            'admin.bad.excluded: without AuthenticateAdmin',
            'admin.bad.open: without AuthenticateAdmin',
            'admin.bad.order: AuthenticateAdmin after AuthorizeAdminAction',
            'admin.bad.plain: no AdminAction',
            'admin.bad.unknown: no AdminAction',
            'issue_invite: more than one route (admin.bad.one, admin.bad.two)',
            'send_login_link: more than one route (admin.bad.excluded, admin.bad.open, admin.bad.order)',
        ], $this->violations(Route::getRoutes()->getRoutes()));
    }

    /**
     * @param  array<int, RoutingRoute>  $routes
     * @return list<string>
     */
    private function violations(array $routes): array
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
