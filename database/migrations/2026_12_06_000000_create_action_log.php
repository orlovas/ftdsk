<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bendras veiksmų žurnalas administratoriui, komandoms ir sistemai (ADR-B17, D-205; schemą patvirtino Sergej
        // 2026-12-04). Eilutės tik prirašomos: updated_at nėra, rašo tik App\Services\ActionLog.
        Schema::create('action_log', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('actor_type', 16);
            // Administratoriaus id; komandoms, sistemai ir nepavykusiam prisijungimui – null.
            $table->ulid('actor_id')->nullable();
            $table->string('action', 64);
            $table->string('target_type', 32)->nullable();
            // Šiandien visi taikiniai turi ULID, bet tipas neprimetamas: ateities taikinys su kitokiu raktu neturi kristi.
            $table->string('target_id', 64)->nullable();
            // Tik id ir parametrai: be el. pašto, slaptažodžių, žetonų, maišų, kodų, vardų ir pavadinimų (WP-10).
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');

            $table->index('created_at');
            $table->index(['actor_type', 'actor_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_log');
    }
};
