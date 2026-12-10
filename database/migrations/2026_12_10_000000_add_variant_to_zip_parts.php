<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // WS2 (D-307): ta pati albumo dalis gali būti dviejų rūšių, originalų ir web dydžio. Esamos eilutės – originalai,
        // jų raktai nesikeičia (5 invariantas). Unikalumas dabar ir pagal rūšį: tas pats numeris ir ta pati sudėties maiša
        // gali egzistuoti kaip originalas ir kaip web.
        Schema::table('zip_parts', function (Blueprint $table) {
            $table->string('variant', 16)->default('original')->after('album_id');
        });

        Schema::table('zip_parts', function (Blueprint $table) {
            $table->dropUnique(['album_id', 'number', 'manifest_hash', 'epoch']);
            $table->unique(['album_id', 'variant', 'number', 'manifest_hash', 'epoch']);
        });
    }

    public function down(): void
    {
        Schema::table('zip_parts', function (Blueprint $table) {
            $table->dropUnique(['album_id', 'variant', 'number', 'manifest_hash', 'epoch']);
        });

        // Web dalių senoje schemoje nėra: jos dingsta, kad senas unikalumas vėl galiotų. Tik eilutės: objektai „z/…-web.zip“
        // saugykloje lieka (programa fiziškai nieko netrina, 2 invariantas), jų nuoroda į duomenų bazę prarandama.
        DB::table('zip_parts')->where('variant', '!=', 'original')->delete();

        Schema::table('zip_parts', function (Blueprint $table) {
            $table->unique(['album_id', 'number', 'manifest_hash', 'epoch']);
        });

        Schema::table('zip_parts', function (Blueprint $table) {
            $table->dropColumn('variant');
        });
    }
};
