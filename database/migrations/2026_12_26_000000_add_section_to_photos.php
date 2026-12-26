<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Skyrius, į kurį fotografas perkėlė nuotrauką (Sergej patvirtino 2026-12-26). Null – kaip iki šiol: pirmas
        // original_name aplankas. Tuščias – be skyriaus. Ilgis kaip original_name: skyriumi gali būti bet koks aplankas.
        Schema::table('photos', function (Blueprint $table) {
            $table->string('section', 512)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('section');
        });
    }
};
