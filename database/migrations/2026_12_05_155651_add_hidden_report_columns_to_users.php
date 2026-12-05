<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which groups of columns of a report a person switched off was kept
     * in the browser, so it was gone on their next device. It is now kept
     * with the account, as the notices they hid are.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('hidden_report_columns')->nullable()->after('hidden_notices');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('hidden_report_columns');
        });
    }
};
