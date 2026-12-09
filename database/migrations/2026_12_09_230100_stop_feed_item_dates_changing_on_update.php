<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHUNK = 1000;

    /** Feeds may date items a little ahead of the moment we read them; a later date than that was written by an update. */
    private const TOLERANCE_MINUTES = 10;

    /**
     * With explicit_defaults_for_timestamp off, MySQL/MariaDB give the first NOT NULL TIMESTAMP column
     * "ON UPDATE CURRENT_TIMESTAMP", so saving a feed item's title reset its publish date to that moment.
     * The columns get an explicit default instead, and items dated after they were stored are dropped and
     * their sources' sitemaps queued again, so the crawler stores them anew with their real dates.
     */
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE feed_items MODIFY published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
            DB::statement('ALTER TABLE team_invitations MODIFY expires_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
        }

        $sourceIds = [];

        DB::table('feed_items')->select(['id', 'source_id', 'published_at', 'created_at'])
            ->whereNotNull('created_at')
            ->whereColumn('published_at', '>', 'created_at')
            ->chunkById(self::CHUNK, function ($rows) use (&$sourceIds): void {
                $damaged = $rows->filter(fn (object $row): bool => Carbon::parse($row->published_at)
                    ->greaterThan(Carbon::parse($row->created_at)->addMinutes(self::TOLERANCE_MINUTES)));

                if ($damaged->isNotEmpty()) {
                    DB::table('feed_items')->whereIn('id', $damaged->pluck('id'))->delete();
                    $sourceIds = [...$sourceIds, ...$damaged->pluck('source_id')->all()];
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
