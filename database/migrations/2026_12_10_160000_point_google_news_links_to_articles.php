<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tracker articles found through Google News before it was dropped link to Google, not the news site.
     * Each gets the article's own address from the index, found by its exact title; one the tracker already holds is removed.
     */
    public function up(): void
    {
        DB::table('articles')
            ->select(['id', 'tracker_id', 'title'])
            ->where('url', 'like', 'https://news.google.com/%')
            ->orderBy('id')
            ->each(function (object $article): void {
                $url = DB::table('feed_items')->where('title', $article->title)->orderByDesc('published_at')->value('url');

                if ($url === null) {
                    return;
                }

                $isKnown = DB::table('articles')
                    ->where('tracker_id', $article->tracker_id)
                    ->where('url_hash', sha1($url))
                    ->exists();

                $isKnown
                    ? DB::table('articles')->where('id', $article->id)->delete()
                    : DB::table('articles')->where('id', $article->id)->update(['url' => $url, 'url_hash' => sha1($url)]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Google News links are not restored.
    }
};
