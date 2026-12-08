<?php

namespace App\Admin;

use App\Models\ContentReport;
use App\Support\DisplayTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Pranešimų apie turinį lentelė administravimui (D-273). Sąraše – tik id, kategorija, būsena ir laikas: pranešėjo duomenys
 * ir paaiškinimas matomi tik kortelėje (ReportController), kur atidarymas įrašomas į žurnalą.
 */
final class ReportTable
{
    /**
     * @return list<string>
     */
    public static function columns(): array
    {
        return [
            __('admin.reports.column.received'),
            __('admin.reports.column.category'),
            __('admin.reports.column.status'),
            __('admin.reports.column.album'),
            __('admin.reports.column.open'),
        ];
    }

    /**
     * @param  iterable<ContentReport>  $reports
     * @return list<list<string|HtmlString>>
     */
    public static function rows(iterable $reports): array
    {
        $none = (string) __('admin.table.none');

        $rows = [];
        foreach ($reports as $report) {
            $rows[] = [
                DisplayTime::format($report->created_at) ?? $none,
                $report->category->value,
                $report->status->value,
                $report->album_id ?? $none,
                new HtmlString('<a class="link" href="'.e(route('admin.reports.show', ['id' => $report->id])).'">'.e($report->id).'</a>'),
            ];
        }

        return $rows;
    }

    /**
     * @return Builder<ContentReport>
     */
    public static function query(): Builder
    {
        return ContentReport::query()->select(['id', 'album_id', 'category', 'status', 'created_at']);
    }
}
