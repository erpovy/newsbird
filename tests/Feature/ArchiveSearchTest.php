<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArchiveSearchTest extends TestCase
{
    use RefreshDatabase;

    private function userOnPlan(int $priceMonthly): User
    {
        return User::factory()->create(['plan_id' => Plan::factory()->create(['price_monthly' => $priceMonthly])->id]);
    }

    public function test_free_users_see_the_upsell_and_trigger_no_search(): void
    {
        Http::fake();

        $this->actingAs($this->userOnPlan(0))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('Planları incele');

        Http::assertNothingSent();
    }

    public function test_premium_users_get_articles_within_the_date_range(): void
    {
        Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => null]);

        Http::fake([
            'news.google.com/*' => Http::response($this->rss([
                ['Ocak faiz kararı - AA', 'https://www.aa.com.tr/ocak', 'Mon, 15 Jan 2024 10:00:00 +0300'],
                ['Şubat faiz kararı - AA', 'https://www.aa.com.tr/subat', 'Thu, 15 Feb 2024 10:00:00 +0300'],
            ])),
        ]);

        $this->actingAs($this->userOnPlan(14900))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('Ocak faiz kararı')
            ->assertDontSee('Şubat faiz kararı');

        Http::assertSent(fn (Request $request): bool => str_contains(urldecode($request->url()), 'faiz after:2023-12-31 before:2024-02-01'));
    }

    public function test_invalid_date_ranges_are_rejected(): void
    {
        Http::fake();

        $this->actingAs($this->userOnPlan(14900))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-02-01', 'to' => '2024-01-01']))
            ->assertSessionHasErrors('from');

        Http::assertNothingSent();
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $items
     */
    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0"?><rss><channel>';

        foreach ($items as [$title, $url, $date]) {
            $xml .= "<item><title>{$title}</title><link>{$url}</link><pubDate>{$date}</pubDate><source url=\"https://www.aa.com.tr\">AA</source></item>";
        }

        return $xml.'</channel></rss>';
    }
}
