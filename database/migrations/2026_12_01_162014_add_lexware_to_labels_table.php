<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The label's Lexware Office API key, encrypted, and the account it
     * was proven against: company name and whether it invoices without VAT.
     */
    public function up(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            // Encrypted, so it needs room.
            $table->text('lexware_key')->nullable();
            $table->json('lexware_account')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->dropColumn(['lexware_key', 'lexware_account']);
        });
    }
};
