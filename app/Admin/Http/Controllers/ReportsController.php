<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Admin\ReportTable;
use App\Enums\ReportStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Pranešimų apie turinį sąrašas (D-273). Tik skaito. Pirmiausia nauji, paskui pagal gavimo laiką; ?status= – tik viena būsena
 * (nuoroda iš E1 – naujiems).
 */
final class ReportsController
{
    public function __invoke(Request $request): View
    {
        $status = ReportStatus::tryFrom((string) $request->query('status'));

        $reports = ReportTable::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->orderByRaw('case when status = ? then 0 else 1 end', [ReportStatus::New->value])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(PageSize::ROWS)
            ->withQueryString();

        return view('admin.reports', [
            'columns' => ReportTable::columns(),
            'rows' => ReportTable::rows($reports),
            'paginator' => $reports,
        ]);
    }
}
