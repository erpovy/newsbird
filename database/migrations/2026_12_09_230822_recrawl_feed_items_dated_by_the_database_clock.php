<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHUNK = 1000;

    /**
     * Wall-clock span, in the database's UTC clock, in which "ON UPDATE CURRENT_TIMESTAMP" could overwrite dates:
     * from the first sitemap crawl (19:35 Istanbul) until the column was fixed (before 23:08 Istanbul).
     */
    private const OVERWRITE_FROM = '2026-12-09 16:00:00';

    private const OVERWRITE_UNTIL = '2026-12-09 20:10:00';

    /** The database clock (UTC) runs this many hours behind the app's Istanbul clock that wrote created_at. */
    private const CLOCK_GAP_HOURS = 3;

    /**
     * The earlier repair looked for dates after created_at, but the database wrote its UTC clock, three hours behind
     * the Istanbul clock of created_at. An overwritten date falls in the span above and no earlier than created_at
     * minus that gap. Real articles in the same span are dropped too: their sitemaps are queued again with the rest,
     * so the crawler stores every one of them anew with its real date.
     */
    public function up(): void
    {
        $sourceIds = [];

        DB::table('feed_items')->select(['id', 'source_id', 'published_at', 'created_at'])
            ->whereBetween('published_at', [self::OVERWRITE_FROM, self::OVERWRITE_UNTIL])
            ->whereNotNull('created_at')
            ->chunkById(self::CHUNK, function ($rows) use (&$sourceIds): void {
                $overwritten = $rows->filter(fn (object $row): bool => Carbon::parse($row->published_at)
                    ->greaterThanOrEqualTo(Carbon::parse($row->created_at)->subHours(self::CLOCK_GAP_HOURS)));

                if ($overwritten->isNotEmpty()) {
                    DB::table('feed_items')->whereIn('id', $overwritten->pluck('id'))->delete();
                    $sourceIds = [...$sourceIds, ...$overwritten->pluck('source_id')->all()];
                }
            });

        foreach (array_chunk(array_values(array_unique($sourceIds)), self::CHUNK) as $ids) {
            DB::table('sitemap_files')->whereIn('source_id', $ids)->update(['crawled_at' => null, 'failures' => 0]);
        }
    }

    public function down(): void
    {
        //
    }
};
