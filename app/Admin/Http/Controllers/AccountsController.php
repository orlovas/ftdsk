<?php

namespace App\Admin\Http\Controllers;

use App\Admin\AccountTable;
use App\Admin\PageSize;
use Illuminate\Contracts\View\View;

/**
 * C1: paskyrų sąrašas administravimui (ADR-B17, D-198). Tik skaito. Naujausi viršuje, po 50 eilučių.
 */
final class AccountsController
{
    public function __invoke(): View
    {
        $accounts = AccountTable::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS);

        return view('admin.accounts', [
            'columns' => AccountTable::columns(),
            'rows' => AccountTable::rows($accounts),
            'paginator' => $accounts,
        ]);
    }
}
