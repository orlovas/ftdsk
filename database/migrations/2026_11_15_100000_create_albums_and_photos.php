<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('albums', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained();
            $table->string('slug', 100);
            $table->string('title', 200);
            $table->date('shot_on')->nullable();
            // Išorinio rakto nėra: albums ir photos rodo viena į kitą, viršelis atsiras su PR 4.
            $table->ulid('cover_photo_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('epoch')->default(0);
            // Numatytasis prieigos režimas nepasirinktas (Q-062), todėl reikšmės pagal nutylėjimą nėra.
            $table->string('access_mode', 16)->nullable();
            $table->string('password_hash')->nullable();
            $table->string('temp_password_hash')->nullable();
            $table->timestamp('temp_password_expires_at')->nullable();
            $table->timestamp('trashed_at')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'slug']);
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('album_id')->constrained();
            $table->string('status', 16);
            $table->string('original_key')->unique();
            $table->string('original_name', 512);
            $table->unsignedBigInteger('bytes_declared');
            $table->unsignedBigInteger('bytes')->nullable();
            $table->char('crc32', 8)->nullable();
            $table->char('sha256', 64)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('avg_color', 7)->nullable();
            $table->unsignedInteger('position')->nullable();
            $table->unsignedInteger('uploaded_seq')->nullable();
            // Kada baigia galioti paskutinė išduota įkėlimo nuoroda; pagal ją dirba šlavėjas (D-027).
            $table->timestamp('upload_expires_at');
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->index(['album_id', 'status']);
            $table->index(['album_id', 'original_name']);
            $table->index(['status', 'upload_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photos');
        Schema::dropIfExists('albums');
    }
};
