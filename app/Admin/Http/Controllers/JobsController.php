<?php

namespace App\Admin\Http\Controllers;

use App\Admin\PageSize;
use App\Admin\SecretMask;
use App\Support\DisplayTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * C4: sugedusios užduotys ir eilės administravimui (ADR-B17, D-198, D-211). Tik skaito:
 * mygtukų „pakartoti“ ir „ištrinti“ nėra ir nebus. Payload visas nerodomas – tik displayName,
 * klaida – tik pirmoji exception eilutė. Bendras sąrašas per visas paskyras: peržiūros į žurnalą nerašo.
 */
final class JobsController
{
    /** Pirmosios exception eilutės ilgis ekrane (brifo C4): ne daugiau kaip 200 simbolių. */
    private const EXCEPTION_CHARS = 200;

    public function __invoke(): View
    {
        $failed = DB::table('failed_jobs')
            ->select(['id', 'queue', 'payload', 'exception', 'failed_at'])
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->simplePaginate(PageSize::ROWS);

        $rows = [];
        foreach ($failed->items() as $job) {
            $rows[] = [
                (string) $job->id,
                (string) $job->queue,
                $this->jobName((string) $job->payload),
                $this->errorLine((string) $job->exception),
                DisplayTime::format(Carbon::parse((string) $job->failed_at)),
            ];
        }

        // Eilių gylis: kiek užduočių yra kiekvienoje eilėje (visos jobs eilutės, taip pat vykdomos ir atidėtos).
        // Tik skaičiai, be payload.
        $depths = DB::table('jobs')
            ->select(['queue'])
            ->selectRaw('count(*) as depth')
            ->groupBy('queue')
            ->orderBy('queue')
            ->get();

        $queueRows = [];
        foreach ($depths as $queue) {
            $queueRows[] = [(string) $queue->queue, (string) $queue->depth];
        }

        return view('admin.jobs', [
            'columns' => [
                __('admin.jobs.column.id'),
                __('admin.jobs.column.queue'),
                __('admin.jobs.column.job'),
                __('admin.jobs.column.error'),
                __('admin.jobs.column.failed'),
            ],
            'rows' => $rows,
            'paginator' => $failed,
            'queueColumns' => [
                __('admin.jobs.column.queue'),
                __('admin.jobs.column.depth'),
            ],
            'queueRows' => $queueRows,
        ]);
    }

    /** Iš payload – tik klasės vardas (displayName); pats payload į ekraną neina. */
    private function jobName(string $payload): string
    {
        $decoded = json_decode($payload, true);
        $name = is_array($decoded) ? ($decoded['displayName'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : (string) __('admin.table.none');
    }

    /**
     * Pirmoji exception eilutė, apkarpyta iki EXCEPTION_CHARS; stack trace nerodomas. Paslaptys
     * (žetonai, užklausos eilutė, user:pass@) slepiamos prieš apkarpymą: apkarpytas žetonas vis tiek būtų nutekėjimas.
     */
    private function errorLine(string $exception): string
    {
        $line = Str::before($exception, "\n");

        if ($line === '') {
            return (string) __('admin.table.none');
        }

        return mb_substr(SecretMask::apply($line), 0, self::EXCEPTION_CHARS);
    }
}
