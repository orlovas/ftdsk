<?php

namespace App\Storage;

use App\Models\AccountExport;

/**
 * Eksporto duomenų failo (JSON) raktas: visada „e/“, todėl writeExport() nei originalo („o/“), nei ZIP dalies („z/“)
 * perrašyti negali (1 invariantas). Vienam eksportui – vienas pastovus raktas (5 invariantas): faile yra svečių adresai, ir
 * pakartojus po klaidos neturi likti failo, kurio niekas neberastų.
 */
final readonly class ExportKey
{
    public string $value;

    public function __construct(AccountExport $export)
    {
        $this->value = 'e/'.$export->account_id.'/'.$export->id.'.json';
    }
}
