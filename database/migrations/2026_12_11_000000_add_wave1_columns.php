<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Galerijos pagrindas (D-360), viena migracija visai bangai. Tik nauji stulpeliai, esami duomenys nekeičiami.
        // Rankinė nuotraukų tvarka naudoja jau esantį photos.position.
        Schema::table('photos', function (Blueprint $table) {
            // F4 (D-367): fotoaparato laikas iš EXIF be laiko juostos; null – EXIF nėra arba dar neperskaitytas.
            $table->dateTime('taken_at')->nullable();
            // F3 (D-358): kada objektai fiziškai ištrinti iš visų saugyklų; null – dar yra.
            $table->timestamp('purged_at')->nullable();
            $table->index('deleted_at');
        });

        Schema::table('albums', function (Blueprint $table) {
            // F4 (D-367): „time“, „name“ arba „manual“.
            $table->string('sort_mode', 16)->default('time');
            // F4/F5 (D-367): rankinė skyrių tvarka – aplankų vardų sąrašas; null – pagal vardą.
            $table->json('section_order')->nullable();
            // F3 (D-358): kada ištrinti galerijos objektai. Eilutė lieka.
            $table->timestamp('purged_at')->nullable();
            $table->index('trashed_at');
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropIndex(['deleted_at']);
        });

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn(['taken_at', 'purged_at']);
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->dropIndex(['trashed_at']);
        });

        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn(['sort_mode', 'section_order', 'purged_at']);
        });
    }
};
