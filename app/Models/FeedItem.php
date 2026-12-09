<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An article read from a source's RSS feed or sitemap, kept so searches run against our own index.
 * Sitemap entries start with a title guessed from the URL (needs_details) until a search reads the page.
 * A date_is_estimate entry only knows its month until its page is read (archive:fill-dates).
 */
#[Fillable(['source_id', 'title', 'url', 'url_hash', 'search_text', 'published_at', 'needs_details', 'date_is_estimate'])]
class FeedItem extends Model
{
    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published_at' => 'immutable_datetime',
            'needs_details' => 'boolean',
            'date_is_estimate' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
