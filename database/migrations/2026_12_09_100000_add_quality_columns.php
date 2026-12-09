<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kokybės plano schema (D-325, M0): visi nauji laukai viena migracija, be elgsenos – juos skaitys vėlesni PR (Limits,
        // pasibaigimas, kalbos, failų tipai). Visi laukai nullable arba su numatyta reikšme, todėl esami duomenys ir kodas nesikeičia.
        Schema::table('accounts', function (Blueprint $table) {
            // Kabineto ir laiškų kalba (D-331); null = numatytoji kalba.
            $table->string('locale', 8)->nullable();
            // Iki kada galioja tarifas (D-327); null = neterminuotai.
            $table->timestamp('plan_until')->nullable();
            // Ypatingos sąlygos (D-326): tuščia = kaip tarifo; į tarifus „Plan“ naujų nededame.
            $table->unsignedBigInteger('quota_bytes')->nullable();
            $table->unsignedBigInteger('max_file_bytes')->nullable();
            $table->unsignedSmallInteger('max_devices')->nullable();
            // Kodėl perrašyta: matoma tik administravime, be asmens duomenų.
            $table->string('limits_note', 200)->nullable();
        });

        Schema::table('invites', function (Blueprint $table) {
            // Aktyvuojant perkeliama į paskyrą (D-328).
            $table->timestamp('plan_until')->nullable();
        });

        Schema::table('photos', function (Blueprint $table) {
            // Failo tipas ir trukmė (D-329, D-330): esamos eilutės – paveikslėliai. Modelio „Photo“ nekeičiame.
            $table->string('kind', 16)->default('image');
            $table->unsignedInteger('duration_ms')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn(['kind', 'duration_ms']);
        });

        Schema::table('invites', function (Blueprint $table) {
            $table->dropColumn('plan_until');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['locale', 'plan_until', 'quota_bytes', 'max_file_bytes', 'max_devices', 'limits_note']);
        });
    }
};
