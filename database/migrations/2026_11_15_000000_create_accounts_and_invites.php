<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('slug', 63)->nullable()->unique();
            $table->string('email')->nullable()->unique();
            $table->string('plan', 16);
            $table->unsignedBigInteger('bytes_originals')->default(0);
            $table->timestamps();
        });

        Schema::create('invites', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('token_hash', 64)->unique();
            $table->string('plan', 16);
            $table->foreignUlid('account_id')->nullable()->constrained();
            $table->unsignedSmallInteger('max_devices');
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('device_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained();
            $table->foreignUlid('invite_id')->nullable()->constrained();
            $table->char('token_hash', 64)->unique();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('login_tokens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_tokens');
        Schema::dropIfExists('device_sessions');
        Schema::dropIfExists('invites');
        Schema::dropIfExists('accounts');
    }
};
