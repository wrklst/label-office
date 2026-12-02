<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the label's AI service is asked what kind of site a domain
     * is when the airplay research meets it for the first time. Off
     * until the label turns it on.
     */
    public function up(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->boolean('airplay_site_ai')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->dropColumn('airplay_site_ai');
        });
    }
};
