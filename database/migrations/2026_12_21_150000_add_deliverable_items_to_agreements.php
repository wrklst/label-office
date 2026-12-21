<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What an agreement asks to be delivered becomes a list of items, each
 * a file or the metadata sheet as the label chose it. The term was one
 * text of lines, and a line was taken for the sheet when it named the
 * metadata: the lines of an agreement drafted so are kept as that made
 * them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agreements', function (Blueprint $table): void {
            $table->json('deliverable_items')->nullable()->after('terms');
        });

        DB::table('agreements')->whereNotNull('terms')->orderBy('id')->each(function (object $agreement): void {
            $terms = json_decode((string) $agreement->terms, true);

            if (! is_array($terms) || ! array_key_exists('deliverables', $terms)) {
                return;
            }

            $items = array_values(array_filter(array_map(
                fn (string $line): string => Str::limit(trim((string) preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $line)), 990, ''),
                preg_split('/\R/', (string) $terms['deliverables']) ?: [],
            )));
            unset($terms['deliverables']);

            DB::table('agreements')->where('id', $agreement->id)->update([
                'terms' => json_encode($terms),
                'deliverable_items' => $items === [] ? null : json_encode(array_map(fn (string $title): array => [
                    'title' => $title,
                    'kind' => Str::contains($title, 'metadata', ignoreCase: true) ? 'metadata' : 'file',
                ], $items)),
            ]);
        });
    }

    public function down(): void
    {
        DB::table('agreements')->whereNotNull('deliverable_items')->orderBy('id')->each(function (object $agreement): void {
            $terms = json_decode((string) $agreement->terms, true) ?: [];
            $terms['deliverables'] = implode("\n", array_column(json_decode((string) $agreement->deliverable_items, true) ?: [], 'title'));

            DB::table('agreements')->where('id', $agreement->id)->update(['terms' => json_encode($terms)]);
        });

        Schema::table('agreements', function (Blueprint $table): void {
            $table->dropColumn('deliverable_items');
        });
    }
};
