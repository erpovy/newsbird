<?php

namespace App\Console\Commands;

use App\Jobs\GenerateDailyBrief;
use App\Models\Tracker;
use App\Services\DailyBriefing;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('trackers:generate-briefs')]
#[Description('Queue an AI daily brief for every active tracker that found articles in the last 24 hours')]
class GenerateDailyBriefs extends Command
{
    /**
     * Gap between queued requests. shortcut: fixed spacing for the Gemini free-tier rate limit, lower it on a paid key.
     */
    private const SECONDS_BETWEEN_REQUESTS = 6;

    /**
     * Execute the console command.
     */
    public function handle(DailyBriefing $briefing): int
    {
        if (! $briefing->isEnabled()) {
            $this->warn('GEMINI_API_KEY tanımlı değil, günlük özet atlandı.');

            return self::SUCCESS;
        }

        $count = 0;

        Tracker::query()
            ->where('is_active', true)
            ->whereHas('user', fn (Builder $query) => $query->whereNotNull('email_verified_at')->whereNull('suspended_at'))
            ->whereHas('articles', fn (Builder $query) => $query->where('created_at', '>=', now()->subDay()))
            ->chunkById(100, function (Collection $trackers) use (&$count): void {
                foreach ($trackers as $tracker) {
                    GenerateDailyBrief::dispatch($tracker)->delay(now()->addSeconds($count * self::SECONDS_BETWEEN_REQUESTS));
                    $count++;
                }
            });

        $this->info("{$count} günlük özet kuyruğa alındı.");

        return self::SUCCESS;
    }
}
