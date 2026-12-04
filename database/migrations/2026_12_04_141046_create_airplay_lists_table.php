<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The lists of unmatched plays and works that collecting societies
     * publish, as far as they are linked on the societies' pages now:
     * which file was read when. One file serves every label.
     */
    public function up(): void
    {
        Schema::create('airplay_lists', function (Blueprint $table) {
            $table->id();
            $table->string('society');
            $table->string('title', 500);
            $table->string('url', 2000);
            $table->char('url_hash', 40)->unique();
            $table->unsignedInteger('rows_count')->nullable();
            $table->timestamp('read_at')->nullable();
            // What was looked for at that reading: an unchanged file is read again only for a changed catalog.
            $table->char('catalog_hash', 40)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('airplay_lists');
    }
};
