<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A deliverable that is a form and not a file: the metadata sheet the
     * payee confirms. The sheet is kept as the text its hash was taken of,
     * not as JSON the database may reorder, so the hash can be checked
     * against it for as long as the row is there.
     */
    public function up(): void
    {
        Schema::table('agreement_deliverables', function (Blueprint $table) {
            $table->string('kind', 20)->default('file')->after('title');
            $table->longText('sheet')->nullable()->after('release_file_id');
            $table->string('sheet_hash', 64)->nullable()->after('sheet');
        });
    }

    public function down(): void
    {
        Schema::table('agreement_deliverables', function (Blueprint $table) {
            $table->dropColumn(['kind', 'sheet', 'sheet_hash']);
        });
    }
};
