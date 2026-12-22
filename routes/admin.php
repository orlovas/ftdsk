<?php

// Administravimo ekranai (ADR-B17). Šis failas įjungiamas iš routes/web.php jau su AuthenticateAdmin ir priešdėliu
// /admin, vardai su „admin.“. Čia – GET (D-198, D-211) ir veiksmų POST maršrutai (W3+, D-204), kiekvienas vienoje eilutėje su
// AuthorizeAdminAction::for(AdminAction::...) – tai tikrina tests/Architecture ir AdminActionRoutesTest.

use App\Admin\Http\Controllers\AccountController;
use App\Admin\Http\Controllers\AccountingController;
use App\Admin\Http\Controllers\AccountsController;
use App\Admin\Http\Controllers\ActionLogController;
use App\Admin\Http\Controllers\AlbumController;
use App\Admin\Http\Controllers\AlbumsController;
use App\Admin\Http\Controllers\BlockAlbumController;
use App\Admin\Http\Controllers\ChangeAccountTermsController;
use App\Admin\Http\Controllers\ClearDisputeController;
use App\Admin\Http\Controllers\HomeController;
use App\Admin\Http\Controllers\InvitesController;
use App\Admin\Http\Controllers\IssueInviteController;
use App\Admin\Http\Controllers\JobsController;
use App\Admin\Http\Controllers\PhotosController;
use App\Admin\Http\Controllers\ReportController;
use App\Admin\Http\Controllers\ReportsController;
use App\Admin\Http\Controllers\RequestEmailChangeController;
use App\Admin\Http\Controllers\RequestExportController;
use App\Admin\Http\Controllers\SendLoginLinkController;
use App\Admin\Http\Controllers\UnblockAlbumController;
use App\Admin\Http\Controllers\ZipPartsController;
use App\Enums\AdminAction;
use App\Http\Middleware\AuthorizeAdminAction;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/accounts', AccountsController::class)->name('accounts');
Route::get('/accounts/{id}', AccountController::class)->name('accounts.show');
Route::post('/accounts/{id}/login-link', SendLoginLinkController::class)->middleware(AuthorizeAdminAction::for(AdminAction::SendLoginLink))->name('accounts.login-link');
Route::post('/accounts/{id}/email-change', RequestEmailChangeController::class)->middleware(AuthorizeAdminAction::for(AdminAction::ChangeEmail))->name('accounts.email-change');
Route::post('/accounts/{id}/terms', ChangeAccountTermsController::class)->middleware(AuthorizeAdminAction::for(AdminAction::ChangeTerms))->name('accounts.terms');
Route::post('/accounts/{id}/dispute/clear', ClearDisputeController::class)->middleware(AuthorizeAdminAction::for(AdminAction::ClearDispute))->name('accounts.dispute.clear');
Route::post('/accounts/{id}/export', RequestExportController::class)->middleware(AuthorizeAdminAction::for(AdminAction::RequestExport))->name('accounts.export');
Route::get('/invites', InvitesController::class)->name('invites');
Route::get('/invites/new', [IssueInviteController::class, 'create'])->name('invites.create');
Route::post('/invites', [IssueInviteController::class, 'store'])->middleware(AuthorizeAdminAction::for(AdminAction::IssueInvite))->name('invites.store');
Route::get('/albums', AlbumsController::class)->name('albums');
Route::get('/albums/{id}', AlbumController::class)->name('albums.show');
Route::post('/albums/{id}/block', BlockAlbumController::class)->middleware(AuthorizeAdminAction::for(AdminAction::BlockAlbum))->name('albums.block');
Route::post('/albums/{id}/unblock', UnblockAlbumController::class)->middleware(AuthorizeAdminAction::for(AdminAction::UnblockAlbum))->name('albums.unblock');
Route::get('/jobs', JobsController::class)->name('jobs');
Route::get('/photos', PhotosController::class)->name('photos');
Route::get('/zip-parts', ZipPartsController::class)->name('zip-parts');
Route::get('/accounting', [AccountingController::class, 'show'])->name('accounting');
Route::post('/accounting', [AccountingController::class, 'export'])->middleware(AuthorizeAdminAction::for(AdminAction::ExportAccounting))->name('accounting.export');
Route::get('/log', ActionLogController::class)->name('log');
Route::get('/reports', ReportsController::class)->name('reports');
Route::get('/reports/{id}', ReportController::class)->name('reports.show');
