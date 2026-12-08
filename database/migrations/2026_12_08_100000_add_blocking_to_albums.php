<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Operatoriaus blokavimas pagal pagrįstą pranešimą (D-272; schemą patvirtino Sergej 2026-12-07, D-305). Galerija
        // svečiams neprieinama, niekas netrinama; fotografas nuimti negali. Nuėmimas – laukai į null, istorija – action_log.
        Schema::table('albums', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable();
            // Matomas fotografui kabinete ir įrašomas į laišką pagal DSA 17 str.
            $table->text('blocked_reason')->nullable();
            // Pranešimas po 3 m. ištrinamas (ftdsk:prune-reports, D-304): ryšys tampa null, blokavimas lieka, istorija – action_log.
            $table->foreignUlid('blocked_report_id')->nullable()->constrained('content_reports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('albums', function (Blueprint $table) {
            $table->dropConstrainedForeignId('blocked_report_id');
            $table->dropColumn(['blocked_at', 'blocked_reason']);
        });
    }
};
