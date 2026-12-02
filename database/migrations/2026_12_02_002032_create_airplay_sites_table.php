<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What kind of site a domain is, per label: the airplay research
     * lists findings on radio and mix sites and ignores the others.
     */
    public function up(): void
    {
        Schema::create('airplay_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->string('category', 16);
            $table->string('decided_by', 8);
            $table->timestamps();

            $table->unique(['label_id', 'domain']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('airplay_sites');
    }
};
