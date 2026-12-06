<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The day a recording was registered with the society that collects
     * its neighbouring rights. Empty means not registered, or not marked.
     */
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->date('registered_on')->nullable()->after('ai_lyrics');
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropColumn('registered_on');
        });
    }
};
