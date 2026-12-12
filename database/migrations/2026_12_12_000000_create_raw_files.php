<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // RAW (D-352…D-355, schema Q-101): atskira lentelė, ne photos.kind – nuotraukų užklausos (peržiūros, galerija,
        // ZIP, antra kopija, kvota) RAW failų nemato. Esami duomenys nekeičiami.
        Schema::create('raw_files', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('album_id')->constrained();
            // r/{paskyra}/{albumas}/{id}: niekada nekeičiamas.
            $table->string('original_key')->unique();
            $table->string('original_name', 512);
            $table->unsignedBigInteger('bytes_declared');
            // Objekto dydis po patikros saugykloje.
            $table->unsignedBigInteger('bytes')->nullable();
            // Skaičiuojama fone.
            $table->char('sha256', 64)->nullable();
            $table->timestamp('upload_expires_at');
            // null – „Keliama“, kitaip „Paruošta“.
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->index(['album_id', 'deleted_at']);
        });

        Schema::table('accounts', function (Blueprint $table) {
            // Sutarta RAW kvota (kaip quota_bytes, D-326); null – tarifo.
            $table->unsignedBigInteger('raw_quota_bytes')->nullable();
            // Kada ištrinti RAW po ftdsk+ pabaigos (D-354); null – netrinama.
            $table->timestamp('raw_erase_after')->nullable();
        });

        Schema::table('albums', function (Blueprint $table) {
            // D-374: ar galerijos svečiai gali atsisiųsti RAW.
            $table->boolean('raw_for_guests')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropColumn('raw_for_guests');
        });

        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['raw_quota_bytes', 'raw_erase_after']);
        });

        Schema::dropIfExists('raw_files');
    }
};
