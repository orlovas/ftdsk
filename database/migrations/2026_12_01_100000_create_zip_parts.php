<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ZIP dalys (B-02, 0.3 „zip_part“; D-041). Schemą patvirtino Sergej 2026-12-01.
        Schema::create('zip_parts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('album_id')->constrained();
            $table->unsignedSmallInteger('number');
            // SHA-256 dalies sąrašo: vardas archyve, failo SHA-256 ir dydis. Rakte jis irgi yra.
            $table->char('manifest_hash', 64);
            // Neunikalus tyčia: po atšaukimo ta pati sudėtis naudoja tą patį objektą.
            $table->string('key');
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('files');
            $table->unsignedInteger('first_seq');
            $table->unsignedInteger('last_seq');
            // albums.epoch kūrimo metu: atiduodama tik dabartinės epochos dalis (D-129).
            $table->unsignedInteger('epoch');
            $table->string('state', 16);
            $table->timestamps();

            $table->unique(['album_id', 'number', 'manifest_hash', 'epoch']);
            $table->index(['album_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zip_parts');
    }
};
