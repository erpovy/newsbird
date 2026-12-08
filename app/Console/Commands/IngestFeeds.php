<?php

namespace App\Console\Commands;

use App\Services\NewsSearch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:ingest')]
#[Description('Read every active source feed and store new articles in the search index')]
class IngestFeeds extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(NewsSearch $search): int
    {
        $this->info($search->ingestFeeds().' yeni haber kaydedildi.');

        return self::SUCCESS;
    }
}
