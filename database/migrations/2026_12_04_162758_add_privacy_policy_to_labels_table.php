<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The privacy policy of the label's public pages, in the label's own words.
     */
    public function up(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->text('privacy_policy')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->dropColumn('privacy_policy');
        });
    }
};
