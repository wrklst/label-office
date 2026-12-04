<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link pages: public pages of a release that list where it is heard
     * and bought, each under a short address of its own.
     */
    public function up(): void
    {
        Schema::create('link_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            // The short part of the address, such as "SDG22HJJ".
            $table->string('code', 16)->unique();
            // What the page is for, such as "Instagram". Only the label sees it.
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            // The colour of the page, as "#rrggbb".
            $table->string('color', 7);
            // The links in their order, each with platform, url and label.
            $table->json('entries');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('link_pages');
    }
};
