<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('previews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('photo_id')->constrained();
            // Varianto vardas iš config/ftdsk.php („thumb“, „view“ ...): naujam variantui lentelės keisti nereikia.
            $table->string('variant', 32);
            $table->string('key')->unique();
            $table->unsignedBigInteger('bytes');
            $table->timestamps();

            $table->unique(['photo_id', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('previews');
    }
};
