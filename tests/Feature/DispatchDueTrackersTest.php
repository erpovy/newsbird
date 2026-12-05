<?php

namespace Tests\Feature;

use App\Enums\TrackerInterval;
use App\Jobs\RunTracker;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DispatchDueTrackersTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_only_due_active_trackers_of_verified_users(): void
    {
        Queue::fake();
        $this->freezeTime();

        $due = Tracker::factory()->create(['interval_hours' => TrackerInterval::ThreeHours, 'next_run_at' => now()->subMinute()]);
        $new = Tracker::factory()->create(['next_run_at' => null]);
        $notYet = Tracker::factory()->create(['next_run_at' => now()->addHour()]);
        $paused = Tracker::factory()->create(['is_active' => false]);
        $unverified = Tracker::factory()->for(User::factory()->unverified())->create();

        $this->artisan('trackers:dispatch-due')->assertSuccessful();

        Queue::assertPushed(RunTracker::class, 2);
        Queue::assertPushed(RunTracker::class, fn (RunTracker $job): bool => $job->tracker->is($due));
        Queue::assertPushed(RunTracker::class, fn (RunTracker $job): bool => $job->tracker->is($new));
        $this->assertSame(now()->addHours(3)->getTimestamp(), $due->fresh()->next_run_at->getTimestamp());
        $this->assertNull($paused->fresh()->next_run_at);
        $this->assertNull($unverified->fresh()->next_run_at);
        $this->assertSame(now()->addHour()->getTimestamp(), $notYet->fresh()->next_run_at->getTimestamp());
    }
}
