<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pranešimai apie neteisėtą turinį pagal DSA 16 str. (D-273; schemą patvirtino Sergej 2026-12-07, D-304).
        // IP nesaugomas: jis naudojamas tik užklausų ribai (talpykloje). Eilutė ištrinama po reports.keep_years nuo
        // sprendimo (be sprendimo – nuo sukūrimo): ftdsk:prune-reports.
        Schema::create('content_reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('url', 2048);
            // Susiejama, jei adresas veda į esamą galeriją ar nuotrauką; kitaip – null (pranešimą priimame vis tiek).
            $table->foreignUlid('album_id')->nullable()->constrained();
            $table->foreignUlid('photo_id')->nullable()->constrained();
            $table->string('category', 32);
            $table->text('explanation');
            $table->string('reporter_name', 200)->nullable();
            // Privalomas, išskyrus csam (DSA 16 str. 2 d. c p.).
            $table->string('reporter_email', 254)->nullable();
            $table->timestamp('good_faith_at');
            $table->string('status', 16);
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('decided_by_admin_id')->nullable()->constrained('admins');
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('album_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
    }
};
