<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How many copies of a release were pressed, which the profitability
     * report holds the copies sold against.
     */
    public function up(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->unsignedInteger('pressing_quantity')->nullable()->after('preorder_on');
        });
    }

    public function down(): void
    {
        Schema::table('releases', function (Blueprint $table) {
            $table->dropColumn('pressing_quantity');
        });
    }
};
