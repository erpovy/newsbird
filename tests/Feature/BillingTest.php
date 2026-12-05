<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Enums\TrackerInterval;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tracker;
use App\Models\User;
use App\Notifications\SubscriptionPaymentFailed;
use App\Services\Iyzico\IyzicoGateway;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Plan $free;

    private Plan $pro;

    private Plan $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->free = Plan::where('slug', 'free')->sole();
        $this->pro = tap(Plan::where('slug', 'pro')->sole())->update(['iyzico_pricing_plan_reference' => 'pp-pro']);
        $this->business = tap(Plan::where('slug', 'business')->sole())->update(['iyzico_pricing_plan_reference' => 'pp-biz']);

        config(['services.iyzico.secret_key' => 'secret', 'services.iyzico.merchant_id' => '12345']);
    }

    /**
     * @return array<string, string>
     */
    private function billingInput(array $overrides = []): array
    {
        return [
            'name' => 'Ayşe', 'surname' => 'Yılmaz', 'identity_number' => '11111111111',
            'gsm_number' => '0532 111 22 33', 'city' => 'İstanbul', 'address' => 'Moda Cad. No:1 Kadıköy',
            ...$overrides,
        ];
    }

    public function test_checkout_page_requires_a_purchasable_plan(): void
    {
        $user = User::factory()->create(['plan_id' => $this->free->id]);

        $this->actingAs($user)->get(route('billing.checkout', $this->pro))->assertOk()->assertSee('Fatura bilgileri');
        $this->actingAs($user)->get(route('billing.checkout', $this->free))->assertRedirect(route('plans.index'));
    }

    public function test_starting_checkout_opens_iyzico_form_and_records_pending_subscription(): void
    {
        $user = User::factory()->create(['plan_id' => $this->free->id]);

        $this->mock(IyzicoGateway::class, function (MockInterface $mock) use ($user) {
            $mock->shouldReceive('initializeCheckout')
                ->withArgs(fn (Plan $plan, $billing) => $plan->is($this->pro)
                    && $billing->gsmNumber === '+905321112233'
                    && $billing->email === $user->email)
                ->once()
                ->andReturn(['token' => 'tok-1', 'content' => '<script>iyzicoForm()</script>']);
        });

        $this->actingAs($user)
            ->post(route('billing.start', $this->pro), $this->billingInput())
            ->assertOk()
            ->assertSee('<script>iyzicoForm()</script>', false);

        $subscription = $user->subscriptions()->sole();
        $this->assertSame(SubscriptionStatus::Pending, $subscription->status);
        $this->assertSame('tok-1', $subscription->checkout_token);
        $this->assertTrue($user->fresh()->plan->is($this->free));
    }

    public function test_invalid_billing_details_are_rejected_before_calling_iyzico(): void
    {
        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('initializeCheckout'));

        $this->actingAs(User::factory()->create())
            ->post(route('billing.start', $this->pro), $this->billingInput(['identity_number' => '123', 'gsm_number' => '212 000']))
            ->assertSessionHasErrors(['identity_number', 'gsm_number']);
    }

    public function test_successful_callback_activates_subscription_without_a_session(): void
    {
        $subscription = Subscription::factory()->pending()->create(['plan_id' => $this->pro->id]);

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('retrieveCheckout')
            ->with($subscription->checkout_token)
            ->andReturn(['subscription_reference' => 'sub-1', 'customer_reference' => 'cus-1', 'subscription_status' => 'ACTIVE']));

        $this->post(route('billing.callback'), ['token' => $subscription->checkout_token])
            ->assertRedirect(route('plans.index'));

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame('sub-1', $subscription->iyzico_subscription_reference);
        $this->assertNull($subscription->checkout_token);
        $this->assertTrue($subscription->current_period_end->isAfter(now()->addMonth()));
        $this->assertTrue($subscription->user->fresh()->plan->is($this->pro));
    }

    public function test_unapproved_or_unknown_callbacks_do_not_grant_a_plan(): void
    {
        $subscription = Subscription::factory()->pending()->create(['plan_id' => $this->pro->id]);
        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('retrieveCheckout')
            ->andReturn(['subscription_reference' => '', 'customer_reference' => '', 'subscription_status' => 'UNPAID']));

        $this->post(route('billing.callback'), ['token' => $subscription->checkout_token])->assertSessionHasErrors('payment');
        $this->post(route('billing.callback'), ['token' => 'forged'])->assertSessionHasErrors('payment');

        $this->assertSame(SubscriptionStatus::Ended, $subscription->fresh()->status);
        $this->assertNull($subscription->user->fresh()->plan_id);
    }

    public function test_cancel_keeps_plan_until_period_end_then_downgrades(): void
    {
        $user = User::factory()->create(['plan_id' => $this->pro->id]);
        $subscription = Subscription::factory()->for($user)->create(['plan_id' => $this->pro->id, 'current_period_end' => now()->addDays(10)]);
        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('cancel')->with($subscription->iyzico_subscription_reference)->once());

        $this->actingAs($user)->post(route('billing.cancel'))->assertRedirect(route('plans.index'));

        $this->assertSame(SubscriptionStatus::Canceled, $subscription->fresh()->status);
        $this->artisan('billing:end-canceled');
        $this->assertTrue($user->fresh()->plan->is($this->pro));

        $this->travel(11)->days();
        $this->artisan('billing:end-canceled');
        $this->assertSame(SubscriptionStatus::Ended, $subscription->fresh()->status);
        $this->assertTrue($user->fresh()->plan->is($this->free));
    }

    public function test_upgrade_switches_iyzico_plan_and_user_plan(): void
    {
        $user = User::factory()->create(['plan_id' => $this->pro->id]);
        $subscription = Subscription::factory()->for($user)->create(['plan_id' => $this->pro->id]);
        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('upgrade')
            ->withArgs(fn (string $ref, Plan $plan) => $ref === $subscription->iyzico_subscription_reference && $plan->is($this->business))
            ->once());

        $this->actingAs($user)->post(route('billing.upgrade', $this->business))->assertRedirect(route('plans.index'));

        $this->assertTrue($subscription->fresh()->plan->is($this->business));
        $this->assertTrue($user->fresh()->plan->is($this->business));
    }

    public function test_webhook_rejects_bad_signatures(): void
    {
        $subscription = Subscription::factory()->create(['plan_id' => $this->pro->id]);

        $this->postJson(route('webhooks.iyzico'), $this->webhookPayload($subscription, 'subscription.order.failure'), ['X-IYZ-SIGNATURE-V3' => 'nope'])
            ->assertForbidden();

        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
    }

    public function test_failed_renewal_downgrades_and_successful_retry_restores(): void
    {
        Notification::fake();
        $user = User::factory()->create(['plan_id' => $this->pro->id]);
        $subscription = Subscription::factory()->for($user)->create(['plan_id' => $this->pro->id]);

        $this->sendWebhook($subscription, 'subscription.order.failure')->assertOk();
        $this->assertSame(SubscriptionStatus::Unpaid, $subscription->fresh()->status);
        $this->assertTrue($user->fresh()->plan->is($this->free));
        Notification::assertSentTo($user, SubscriptionPaymentFailed::class);

        $this->sendWebhook($subscription, 'subscription.order.success')->assertOk();
        $this->assertSame(SubscriptionStatus::Active, $subscription->fresh()->status);
        $this->assertTrue($user->fresh()->plan->is($this->pro));
    }

    public function test_downgrade_pauses_trackers_over_limit_and_slows_fast_ones(): void
    {
        $user = User::factory()->create(['plan_id' => $this->business->id]);
        $trackers = Tracker::factory()->for($user)->count(3)->create(['interval_hours' => TrackerInterval::OneHour]);

        $user->applyPlan($this->free);

        $this->assertSame([true, true, false], $trackers->map(fn ($t) => $t->fresh()->is_active)->all());
        $this->assertSame([12, 12, 12], $trackers->map(fn ($t) => $t->fresh()->interval_hours->value)->all());
    }

    public function test_webhook_signature_matches_iyzico_documented_formula(): void
    {
        $payload = ['iyziEventType' => 'subscription.order.success', 'subscriptionReferenceCode' => 's', 'orderReferenceCode' => 'o', 'customerReferenceCode' => 'c'];
        $expected = bin2hex(hash_hmac('sha256', '12345secretsubscription.order.successsoc', 'secret', true));

        $this->assertTrue(app(IyzicoGateway::class)->hasValidWebhookSignature($payload, $expected));
        $this->assertFalse(app(IyzicoGateway::class)->hasValidWebhookSignature($payload, str_repeat('0', 64)));
    }

    /**
     * @return array<string, string|int>
     */
    private function webhookPayload(Subscription $subscription, string $event): array
    {
        return [
            'orderReferenceCode' => 'ord-'.uniqid(),
            'customerReferenceCode' => (string) $subscription->iyzico_customer_reference,
            'subscriptionReferenceCode' => (string) $subscription->iyzico_subscription_reference,
            'iyziReferenceCode' => 'iyz-1',
            'iyziEventType' => $event,
            'iyziEventTime' => 1758704403161,
        ];
    }

    private function sendWebhook(Subscription $subscription, string $event): TestResponse
    {
        $payload = $this->webhookPayload($subscription, $event);
        $signature = hash_hmac('sha256', '12345secret'.$event.$payload['subscriptionReferenceCode'].$payload['orderReferenceCode'].$payload['customerReferenceCode'], 'secret');

        return $this->postJson(route('webhooks.iyzico'), $payload, ['X-IYZ-SIGNATURE-V3' => $signature]);
    }
}
