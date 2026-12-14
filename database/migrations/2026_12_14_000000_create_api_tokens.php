<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lightroom įskiepio tokenai (L6, L7; schema Q-135). Esami duomenys nekeičiami.
        Schema::create('api_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained();
            $table->string('name', 60);
            // SHA-256; pats tokenas nesaugomas.
            $table->char('token_hash', 64)->unique();
            $table->timestamp('last_used_at')->nullable();
            // Atšauktas tokenas nebeveikia; eilutė lieka.
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['account_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
    }
};
