<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Atvira registracija (D-316…D-319, G2): el. paštas patvirtinamas nuoroda prieš pirmą įrenginį. Vienintelis naujas laukas;
        // „atėjo su kvietimu“ skaičiuojama iš invites.account_id. Esamų paskyrų laukas lieka null: jos nelaukia patvirtinimo.
        Schema::table('accounts', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('email_verified_at');
        });
    }
};
