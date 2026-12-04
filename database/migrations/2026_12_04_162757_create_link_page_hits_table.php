<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How often a link page was opened and each of its links followed,
     * as one number per day. Nothing about a visitor is kept: no address,
     * no browser, no time of day.
     */
    public function up(): void
    {
        Schema::create('link_page_hits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('link_page_id')->constrained()->cascadeOnDelete();
            $table->date('counted_on');
            // The name of the link that was followed; empty for the page being opened.
            $table->string('link_name', 100)->default('');
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['link_page_id', 'counted_on', 'link_name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('link_page_hits');
    }
};
