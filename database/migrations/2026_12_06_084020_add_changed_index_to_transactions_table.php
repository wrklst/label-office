<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When a line of a label was last changed is asked with every report
     * that says what is still owed, to know whether what is kept of the
     * lines still holds. With this index that is read without the lines.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->index(['label_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['label_id', 'updated_at']);
        });
    }
};
