<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a statement paid against an invoice counts only once its
     * invoice is paid, on by default; until then its transactions have
     * no paid date, so they are in no period and nothing of them is payable.
     */
    public function up(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->boolean('hold_until_invoice_paid')->default(true);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->date('paid_timestamp')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('labels', function (Blueprint $table) {
            $table->dropColumn('hold_until_invoice_paid');
        });
    }
};
