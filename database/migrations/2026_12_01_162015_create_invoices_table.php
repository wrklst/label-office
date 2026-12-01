<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The label's invoices for statements a distributor pays only against
     * one, such as Zebralution's: recorded by hand, or a draft created in
     * Lexware Office, or an invoice there linked to its statements. A draft
     * is recorded before the request, so a lost answer leaves a trace.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->uuid('lexware_id')->nullable()->unique();
            $table->uuid('lexware_contact_id')->nullable();
            $table->string('number', 50)->nullable();
            $table->date('issued_on')->nullable();
            $table->string('recipient')->nullable();
            $table->decimal('net_total', 12, 2);
            // pending, failed, draft, open, paid or voided.
            $table->string('status', 20);
            $table->date('paid_on')->nullable();
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
