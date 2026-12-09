<?php

use App\Models\Source;
use App\Services\SitemapArchive;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHUNK = 1000;

    /**
     * Titles read before site names and section labels were stripped ("... - Sözcü Gazetesi",
     * "... | Türkiye Ekonomisi Haberleri") are cleaned in the index, tracker articles and saved searches.
     */
    public function up(): void
    {
        $sources = Source::all();
        $byId = $sources->keyBy('id');
        $byName = $sources->keyBy('name');

        DB::table('feed_items')->select(['id', 'source_id', 'title'])->where(fn (Builder $query) => $this->withSeparator($query))
            ->chunkById(self::CHUNK, function (Collection $rows) use ($byId): void {
                foreach ($rows as $row) {
                    $this->cleanRow('feed_items', $row, $byId[$row->source_id] ?? null);
                }
            });

        DB::table('articles')->select(['id', 'source_name', 'title'])->where(fn (Builder $query) => $this->withSeparator($query))
            ->chunkById(self::CHUNK, function (Collection $rows) use ($byName): void {
                foreach ($rows as $row) {
                    $this->cleanRow('articles', $row, $byName[$row->source_name] ?? null);
                }
            });

        DB::table('archive_searches')->select(['id', 'results'])->chunkById(self::CHUNK, function (Collection $rows) use ($byName): void {
            foreach ($rows as $row) {
                $results = json_decode((string) $row->results, true) ?: [];
                $cleaned = array_map(fn (array $result): array => isset($byName[$result['source_name'] ?? null])
                    ? [...$result, 'title' => SitemapArchive::withoutSiteName($result['title'], $byName[$result['source_name']])]
                    : $result, $results);

                // Updated directly so saved searches keep their place in the "recent" list.
                if ($cleaned !== $results) {
                    DB::table('archive_searches')->where('id', $row->id)->update(['results' => json_encode($cleaned)]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The stripped endings were noise and are not kept.
    }

    private function withSeparator(Builder $query): void
    {
        foreach (['% - %', '% | %', '% – %', '% — %'] as $pattern) {
            $query->orWhere('title', 'like', $pattern);
        }
    }

    private function cleanRow(string $table, object $row, ?Source $source): void
    {
        $title = $source !== null ? SitemapArchive::withoutSiteName($row->title, $source) : $row->title;

        if ($title !== $row->title && $title !== '') {
            DB::table($table)->where('id', $row->id)->update(['title' => $title]);
        }
    }
};
