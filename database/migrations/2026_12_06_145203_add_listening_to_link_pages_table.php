<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A link page that plays the release: a listening link, for press
     * and DJs before a release is out. Whether its tracks may also be
     * downloaded, and the last day they are played.
     */
    public function up(): void
    {
        Schema::table('link_pages', function (Blueprint $table) {
            $table->boolean('listening')->default(false)->after('entries');
            $table->boolean('downloads')->default(false)->after('listening');
            $table->date('listening_until')->nullable()->after('downloads');
        });
    }

    public function down(): void
    {
        Schema::table('link_pages', function (Blueprint $table) {
            $table->dropColumn(['listening', 'downloads', 'listening_until']);
        });
    }
};
