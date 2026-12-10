<?php

namespace App\Console\Commands;

use App\Services\ListingPages;
use App\Services\NewsSearch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:ingest')]
#[Description('Read every active source feed and news list page and store new articles in the search index')]
class IngestFeeds extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(NewsSearch $search, ListingPages $listings): int
    {
        $this->info(($search->ingestFeeds() + $listings->ingest()).' yeni haber kaydedildi.');

        return self::SUCCESS;
    }
}
