<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Viršelio kadras (dizaino etapas 6), tris stulpelius Sergej patvirtino 2026-12-24. Null – rodoma kaip iki šiol.
        Schema::table('albums', function (Blueprint $table) {
            // Kita nuotrauka telefonui; null – ta pati kaip kompiuteryje.
            $table->ulid('cover_phone_photo_id')->nullable();
            // {"mode":"whole"} arba {"mode":"fill","x":0…1,"y":0…1,"zoom":1…2} (App\Support\CoverFrame).
            $table->jsonb('cover_phone_frame')->nullable();
            // {"x":0…1,"y":0…1,"zoom":1…2}
            $table->jsonb('cover_desktop_frame')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn(['cover_phone_photo_id', 'cover_phone_frame', 'cover_desktop_frame']);
        });
    }
};
