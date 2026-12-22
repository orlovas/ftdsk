<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Visų albumų eksportas (D-450…D-452, ToS 7.4), schemą Sergej patvirtino 2026-12-21. Esami duomenys nekeičiami.
        Schema::create('account_exports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            // „regular“, „closure“ arba „termination“.
            $table->string('reason', 16);
            $table->timestamp('requested_at');
            // Null – dar ruošiamas.
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            // JSON su paskyros ir albumų duomenimis originalų saugykloje.
            $table->string('manifest_key')->nullable();
            $table->timestamps();

            $table->index(['account_id', 'requested_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_exports');
    }
};
