<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // PIN atsisiuntimui (D-446…D-449), schemą Sergej patvirtino 2026-12-21. Esamose galerijose PIN išjungtas (P4).
        Schema::table('albums', function (Blueprint $table) {
            // 4 skaitmenys, užšifruoti programos raktu: fotografas PIN mato kabinete, todėl maišos neužtenka.
            $table->text('download_pin_encrypted')->nullable();
            // Pavienės nuotraukos be PIN.
            $table->boolean('pin_singles_free')->default(false);
            // Web dydis be PIN, originalai su PIN.
            $table->boolean('pin_web_free')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn(['download_pin_encrypted', 'pin_singles_free', 'pin_web_free']);
        });
    }
};
