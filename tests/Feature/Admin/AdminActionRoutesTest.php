<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminAction;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthorizeAdminAction;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Baltasis administravimo rašymo maršrutų sąrašas (D-204, D-211): kiekvienas ne GET maršrutas admin.*, išskyrus
 * prisijungimą ir atsijungimą, eina per AuthenticateAdmin (ne atmestą ir anksčiau) ir AuthorizeAdminAction su AdminAction atveju, o kiekvienas
 * atvejis turi ne daugiau kaip vieną maršrutą. Pirmasis tikras toks maršrutas – W3 admin.invites.store; kad patikra nėra
 * tuščia, antras testas paduoda jai blogų maršrutų atskirame rinkinyje. Pati patikra – ChecksAdminActionRoutes.
 */
class AdminActionRoutesTest extends TestCase
{
    use ChecksAdminActionRoutes;

    public function test_every_admin_route_that_writes_goes_through_an_admin_action(): void
    {
        $this->assertSame([], $this->adminActionRouteViolations(Route::getRoutes()->getRoutes()));
    }

    public function test_the_check_catches_routes_outside_the_whitelist(): void
    {
        // Tik šio testo maršrutai: tikri veiksmų maršrutai (W3+) nepridėtų savo vardų prie laukiamų pažeidimų.
        Route::setRoutes(new RouteCollection);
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
        ], $this->adminActionRouteViolations(Route::getRoutes()->getRoutes()));
    }
}
