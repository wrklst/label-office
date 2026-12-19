<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * What a society paid for is read from a Rightz Audio statement since
     * now, also where Gramex and PPL name it. The lines imported before
     * are kept as the file had them, so they are given it here.
     */
    public function up(): void
    {
        DB::table('transactions')->where('source', 'Rightz Audio')->whereNull('usage_type')->whereNotNull('raw_data')
            ->select(['id', 'raw_data'])->chunkById(500, function (Collection $lines): void {
                foreach ($lines as $line) {
                    $attributes = json_decode((string) (json_decode($line->raw_data, true)['Source Attributes'] ?? ''), true);
                    $use = $attributes['accounting_text'] ?? $attributes['revenue_source_level_4'] ?? null;

                    if (is_string($use) && trim($use) !== '') {
                        DB::table('transactions')->where('id', $line->id)->update(['usage_type' => mb_substr(trim($use), 0, 255), 'updated_at' => now()]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The use stays: it is what the statement says.
    }
};
