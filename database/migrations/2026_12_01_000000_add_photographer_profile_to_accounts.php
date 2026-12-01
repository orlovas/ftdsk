<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fotografo duomenys, kuriuos mato svečiai (D-121). Visi neprivalomi: senoms paskyroms niekas neįrašoma.
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('display_name', 100)->nullable();
            $table->string('website_url')->nullable();
            $table->string('instagram', 30)->nullable();
            $table->string('booking_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'website_url', 'instagram', 'booking_url']);
        });
    }
};
