<?php

namespace App\Models;

use App\Services\NewsSearch;
use Database\Factories\ArchiveSearchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A saved date-range search with the articles it found, so results can be reopened without searching again.
 */
#[Fillable(['query', 'from_date', 'to_date', 'results', 'is_truncated'])]
class ArchiveSearch extends Model
{
    /** @use HasFactory<ArchiveSearchFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'results' => 'array',
            'is_truncated' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The saved results as unsaved Article models, ready for the article row partial.
     *
     * @return Collection<int, Article>
     */
    public function articles(): Collection
    {
        return collect($this->results)->map(fn (array $item): Article => new Article($item));
    }

    /**
     * Tells the reader the list stops at the result limit and where, so a cut list is not taken as complete.
     */
    public function truncationNotice(): ?string
    {
        $oldest = $this->articles()->last();

        if (! $this->is_truncated || $oldest === null) {
            return null;
        }

        return 'En yeni '.number_format(NewsSearch::MAX_INDEX_RESULTS, 0, ',', '.').' haber gösteriliyor; en eskisi '
            .$oldest->published_at->format('d.m.Y H:i').'. Tamamı için tarih aralığını daraltın.';
    }
}
