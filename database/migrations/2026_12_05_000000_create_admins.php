<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paslaugos savininko administratoriai (ADR-B17, D-201; schemą patvirtino Sergej 2026-12-04).
        // Atskira lentelė, ne fotografų paskyros: administratorių kuria tik komanda, sąsajos registracijos nėra.
        Schema::create('admins', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('email')->unique();
            $table->string('password_hash');
            // Šifruojama APP_KEY (cast „encrypted“): be .env iš duomenų bazės paslapties neatkursi.
            $table->text('totp_secret');
            // Paskutinis priimtas TOTP žingsnis: tas pats kodas antrą kartą nepriimamas (D-202, D-203).
            $table->unsignedBigInteger('totp_last_step')->nullable();
            $table->string('role', 16);
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
