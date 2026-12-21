<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // What a label asks one payee to deliver for a release, before the agreement is drafted.
        Schema::create('release_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('label_id')->constrained()->cascadeOnDelete();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payee_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('open');
            $table->text('note')->nullable();
            // The kinds of item the label asked for, so accepting the tracklist opens only the per-track items that were asked.
            $table->json('asked');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('agreement_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['release_id', 'payee_id']);
        });

        Schema::create('release_intake_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_intake_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->foreignId('track_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 1000);
            $table->string('status')->default('open');
            // What the payee confirmed, as the text its hash was taken of: text and not JSON, as a JSON column may rewrite it.
            $table->longText('payload')->nullable();
            $table->string('payload_hash', 64)->nullable();
            $table->foreignId('release_file_id')->nullable()->constrained()->nullOnDelete();
            $table->text('returned_note')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('release_intake_items');
        Schema::dropIfExists('release_intakes');
    }
};
