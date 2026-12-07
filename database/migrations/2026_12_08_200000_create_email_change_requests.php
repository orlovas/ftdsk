<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paskyros el. pašto keitimas iš administravimo (D-208; schemą patvirtino Sergej 2026-12-07, D-306). Nuoroda
        // vienkartinė, 24 val., siunčiama tik naujam adresui; saugoma tik žetono maiša. Naujas prašymas užgesina ankstesnį
        // (expires_at = dabar). Eilutės senesnės nei 30 d. ištrinamos (ftdsk:prune-email-changes).
        Schema::create('email_change_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained();
            $table->string('new_email', 254);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at');

            $table->index('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_requests');
    }
};
