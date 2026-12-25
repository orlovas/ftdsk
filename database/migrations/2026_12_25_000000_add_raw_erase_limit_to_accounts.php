<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Riba, už kurios RAW atkūrimas iš šiukšlinės termino (raw_erase_after) nebeatideda (D-413). Null – dar neatidėta nė karto.
        Schema::table('accounts', function (Blueprint $table) {
            $table->timestamp('raw_erase_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('raw_erase_limit');
        });
    }
};
