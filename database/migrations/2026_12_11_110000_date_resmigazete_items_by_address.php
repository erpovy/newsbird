<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Resmî Gazete's list shows no dates, so its first reading dated its links by estimate.
     * The issue day is in each address ("20261208-1.htm"); this sets it on the links read before.
     */
    public function up(): void
    {
        DB::table('feed_items')
            ->whereIn('source_id', DB::table('sources')->where('domain', 'resmigazete.gov.tr')->select('id'))
            ->where('date_is_estimate', true)
            ->select(['id', 'url'])
            ->orderBy('id')
            ->each(function (object $item): void {
                if (preg_match('#/(\d{4})(\d{2})(\d{2})-[^/]*$#', $item->url, $match) !== 1) {
                    return;
                }

                DB::table('feed_items')->where('id', $item->id)->update([
                    'published_at' => CarbonImmutable::create((int) $match[1], (int) $match[2], (int) $match[3]),
                    'date_is_estimate' => false,
                    'needs_details' => false,
                ]);
            });
    }

    public function down(): void
    {
        // The estimated dates were wrong; there is nothing to restore.
    }
};
