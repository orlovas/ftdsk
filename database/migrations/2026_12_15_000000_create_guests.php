<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Svečiai, jų atranka ir atsisiuntimų žurnalas (D-282, D-438…D-443; docs/favorites.md). Esami duomenys nekeičiami.
        Schema::table('albums', function (Blueprint $table) {
            // „entry“ arba „action“: kada svečio klausiama el. pašto.
            $table->string('guest_email_ask', 8)->default('action');
        });

        // Svečias galerijoje ir vienintelis jo sąrašas (F1). Ištrinama kartu su galerija arba fotografo veiksmu.
        Schema::create('guests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('album_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->unsignedSmallInteger('pick_limit')->nullable();
            $table->string('instruction', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->unique(['album_id', 'email']);
        });

        Schema::create('guest_marks', function (Blueprint $table) {
            $table->foreignUlid('guest_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('photo_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['guest_id', 'photo_id']);
            $table->index('photo_id');
        });

        Schema::create('guest_downloads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('guest_id')->constrained()->cascadeOnDelete();
            // „photo“, „web“, „zip“ arba „raw“.
            $table->string('kind', 8);
            $table->foreignUlid('photo_id')->nullable()->constrained()->cascadeOnDelete();
            // Be išorinio rakto: su juo RAW migracijos nebebūtų galima atšaukti, o raw_files eilutės netrinamos.
            $table->ulid('raw_file_id')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['guest_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_downloads');
        Schema::dropIfExists('guest_marks');
        Schema::dropIfExists('guests');

        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn('guest_email_ask');
        });
    }
};
