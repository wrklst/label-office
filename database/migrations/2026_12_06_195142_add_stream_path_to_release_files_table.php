<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The WebM copy a listening link plays, once it is made: the page reads
     * here whether there is one, without asking the disk for every track.
     */
    public function up(): void
    {
        Schema::table('release_files', function (Blueprint $table) {
            $table->string('stream_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('release_files', function (Blueprint $table) {
            $table->dropColumn('stream_path');
        });
    }
};
