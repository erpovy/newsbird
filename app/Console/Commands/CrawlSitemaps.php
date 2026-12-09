<?php

namespace App\Console\Commands;

use App\Services\SitemapArchive;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('archive:crawl {--files=120 : Most sitemap files read in this run}')]
#[Description('Read the next batch of source sitemaps into the search index (fills the article archive back to '.SitemapArchive::SINCE.')')]
class CrawlSitemaps extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SitemapArchive $archive): int
    {
        $result = $archive->crawl(max(1, (int) $this->option('files')));

        $this->info("{$result['files']} sitemap okundu, {$result['items']} haber bulundu.");

        return self::SUCCESS;
    }
}
