<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * What a website shows about an artist. Every artist gets an address
     * of its own within its label, made from the name.
     */
    public function up(): void
    {
        Schema::table('artists', function (Blueprint $table) {
            $table->string('slug')->nullable();
            $table->boolean('on_roster')->default(false);
            $table->text('bio')->nullable();
            $table->json('links')->nullable();
            $table->string('booking_contact')->nullable();
            $table->string('booking_email')->nullable();
            $table->string('promo_email')->nullable();
            $table->unique(['label_id', 'slug']);
        });

        $taken = [];

        foreach (DB::table('artists')->orderBy('id')->get(['id', 'label_id', 'name']) as $artist) {
            $base = Str::limit(Str::slug($artist->name), 240, '') ?: 'artist';
            $slug = $base;

            for ($number = 2; isset($taken[$artist->label_id][$slug]); $number++) {
                $slug = "{$base}-{$number}";
            }

            $taken[$artist->label_id][$slug] = true;
            DB::table('artists')->where('id', $artist->id)->update(['slug' => $slug]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artists', function (Blueprint $table) {
            $table->dropUnique(['label_id', 'slug']);
            $table->dropColumn(['slug', 'on_roster', 'bio', 'links', 'booking_contact', 'booking_email', 'promo_email']);
        });
    }
};
