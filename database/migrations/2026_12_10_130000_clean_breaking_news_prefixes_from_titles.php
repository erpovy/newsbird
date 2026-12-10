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
     * Feed and Bing titles were stored as the sites sent them ("SON DAKİKA | ...", "... - Yeni Şafak",
     * "... - VİDEO İZLE"); they are cleaned like page titles in the index, tracker articles and saved searches.
     */
    public function up(): void
    {
        $sources = Source::all();
        $byId = $sources->keyBy('id');
        $byName = $sources->keyBy('name');

        DB::table('feed_items')->select(['id', 'source_id', 'title'])->where(fn (Builder $query) => $this->withNoise($query))
            ->chunkById(self::CHUNK, function (Collection $rows) use ($byId): void {
                foreach ($rows as $row) {
                    $this->cleanRow('feed_items', $row, $byId[$row->source_id] ?? null);
                }
            });

        DB::table('articles')->select(['id', 'source_name', 'title'])->where(fn (Builder $query) => $this->withNoise($query))
            ->chunkById(self::CHUNK, function (Collection $rows) use ($byName): void {
                foreach ($rows as $row) {
                    $this->cleanRow('articles', $row, $byName[$row->source_name] ?? null);
                }
            });

        DB::table('archive_searches')->select(['id', 'results'])->chunkById(self::CHUNK, function (Collection $rows) use ($byName): void {
            foreach ($rows as $row) {
                $results = json_decode((string) $row->results, true) ?: [];
                $cleaned = array_map(fn (array $result): array => isset($byName[$result['source_name'] ?? null])
                    ? [...$result, 'title' => SitemapArchive::cleanTitle($result['title'], $byName[$result['source_name']])]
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
        // The stripped prefixes and endings were noise and are not kept.
    }

    private function withNoise(Builder $query): void
    {
        foreach (['son dak%', '% - %', '% | %', '% – %', '% — %'] as $pattern) {
            $query->orWhere('title', 'like', $pattern);
        }
    }

    private function cleanRow(string $table, object $row, ?Source $source): void
    {
        $title = $source !== null ? SitemapArchive::cleanTitle($row->title, $source) : $row->title;

        if ($title !== $row->title && $title !== '') {
            DB::table($table)->where('id', $row->id)->update(['title' => $title]);
        }
    }
};
