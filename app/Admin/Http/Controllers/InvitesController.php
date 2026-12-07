<?php

namespace App\Admin\Http\Controllers;

use App\Admin\InviteTable;
use App\Admin\PageSize;
use App\Enums\AdminAction;
use App\Models\Admin;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * C1: kvietimų sąrašas administravimui (ADR-B17, D-198). Tik skaito, be žetono. Naujausi viršuje, po 50 eilučių.
 * Owner mato nuorodą į kvietimo išdavimą (W3).
 */
final class InvitesController
{
    public function __invoke(Request $request): View
    {
        $admin = $request->user('admin');

        $invites = InviteTable::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);

        return view('admin.invites', [
            'columns' => InviteTable::columns(),
            'rows' => InviteTable::rows($invites),
            'paginator' => $invites,
            // Tik nuoroda į W3 formą; teisę iš tikrųjų tikrina AuthorizeAdminAction ant POST.
            'canIssue' => $admin instanceof Admin && AdminAction::IssueInvite->allows($admin->role),
        ]);
    }
}
