<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Enums\LoggedAction;
use App\Models\ActionLogEntry;
use App\Support\DisplayTime;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Veiksmų žurnalas /admin/log (D-198, D-205): naujausi įrašai viršuje, filtras pagal veiksmą. Tik skaito.
 * Naršyklės eilutė (user_agent) nerodoma: ilga, o atskirti įrašus užtenka laiko ir IP.
 */
final class ActionLogController
{
    public function __invoke(Request $request): View
    {
        // ?action[]=... ar nežinomas veiksmas – kaip be filtro, ne klaida.
        $filter = $request->query('action');
        $action = is_string($filter) ? LoggedAction::tryFrom($filter) : null;

        $entries = ActionLogEntry::query()
            ->select(['id', 'created_at', 'actor_type', 'actor_id', 'action', 'target_type', 'target_id', 'meta', 'ip'])
            ->when($action !== null, fn ($query) => $query->where('action', $action?->value))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(PageSize::ROWS)
            ->withQueryString();

        return view('admin.log', [
            'actions' => array_map(fn (LoggedAction $case): string => $case->value, LoggedAction::cases()),
            'current' => $action?->value,
            'columns' => array_map(fn (string $column): string => (string) __('admin.log.columns.'.$column), ['time', 'actor', 'action', 'target', 'meta', 'ip']),
            'rows' => array_map(fn (ActionLogEntry $entry): array => [
                DisplayTime::format($entry->created_at),
                trim($entry->actor_type->value.' '.$entry->actor_id),
                $entry->action,
                trim($entry->target_type.' '.$entry->target_id),
                $entry->meta !== null ? (string) json_encode($entry->meta, JSON_UNESCAPED_SLASHES) : '',
                $entry->ip ?? '',
            ], $entries->items()),
            'paginator' => $entries,
        ]);
    }
}
