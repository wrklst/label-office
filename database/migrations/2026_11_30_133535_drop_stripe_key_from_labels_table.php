<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Stripe connection is gone again: the payout accounts Subvert sets
 * up have no API keys, so there was nothing a label's key could read.
 * Dropping the column deletes any key stored in the meantime.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->dropColumn('stripe_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->text('stripe_key')->nullable();
        });
    }
};
