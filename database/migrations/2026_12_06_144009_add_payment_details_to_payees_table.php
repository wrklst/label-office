<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a payee is paid, encrypted, with the details that were there
     * before a change the payee made until the label has checked it, and
     * the day the payee last confirmed their own details.
     */
    public function up(): void
    {
        Schema::table('payees', function (Blueprint $table) {
            $table->text('payment_details')->nullable()->after('vat_id');
            $table->text('previous_payment_details')->nullable()->after('payment_details');
            $table->timestamp('payment_details_changed_at')->nullable()->after('previous_payment_details');
            $table->timestamp('details_confirmed_at')->nullable()->after('payment_details_changed_at');
        });
    }

    public function down(): void
    {
        Schema::table('payees', function (Blueprint $table) {
            $table->dropColumn(['payment_details', 'previous_payment_details', 'payment_details_changed_at', 'details_confirmed_at']);
        });
    }
};
