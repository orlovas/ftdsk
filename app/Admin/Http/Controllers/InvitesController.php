<?php

namespace App\Admin\Http\Controllers;

use App\Admin\InviteTable;
use App\Admin\PageSize;
use Illuminate\Contracts\View\View;

/**
 * C1: kvietimų sąrašas administravimui (ADR-B17, D-198). Tik skaito, be žetono. Naujausi viršuje, po 50 eilučių.
 */
final class InvitesController
{
    public function __invoke(): View
    {
        $invites = InviteTable::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);

        return view('admin.invites', [
            'columns' => InviteTable::columns(),
            'rows' => InviteTable::rows($invites),
            'paginator' => $invites,
        ]);
    }
}
