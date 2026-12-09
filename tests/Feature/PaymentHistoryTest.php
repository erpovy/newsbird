<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Iyzico\IyzicoGateway;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class PaymentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->pro = tap(Plan::where('slug', 'pro')->sole())->update(['iyzico_pricing_plan_reference' => 'pp-pro']);

        config(['services.iyzico.secret_key' => 'secret', 'services.iyzico.merchant_id' => '12345']);
    }

    public function test_first_charge_is_recorded_when_checkout_completes(): void
    {
        $subscription = Subscription::factory()->pending()->create(['plan_id' => $this->pro->id]);

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('retrieveCheckout')
            ->andReturn(['subscription_reference' => 'sub-1', 'customer_reference' => 'cus-1', 'subscription_status' => 'ACTIVE']));

        $this->post(route('billing.callback'), ['token' => $subscription->checkout_token]);

        $payment = $subscription->user->payments()->sole();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame($this->pro->price_monthly, $payment->amount);
        $this->assertSame($this->pro->name, $payment->plan_name);
        $this->assertNull($payment->iyzico_order_reference);
    }

    public function test_first_order_webhook_claims_the_checkout_payment_instead_of_duplicating_it(): void
    {
        $subscription = Subscription::factory()->create(['plan_id' => $this->pro->id]);
        $subscription->recordPayment(PaymentStatus::Paid);

        $this->sendWebhook($subscription, 'subscription.order.success', 'ord-1')->assertOk();
        $this->sendWebhook($subscription, 'subscription.order.success', 'ord-1')->assertOk();

        $this->assertSame(['ord-1'], $subscription->user->payments()->pluck('iyzico_order_reference')->all());
    }

    public function test_renewals_and_failures_are_recorded_once_per_order(): void
    {
        Notification::fake();
        $subscription = Subscription::factory()->create(['plan_id' => $this->pro->id]);
        Payment::factory()->for($subscription->user)->for($subscription)->create(['iyzico_order_reference' => 'ord-1']);

        $this->sendWebhook($subscription, 'subscription.order.failure', 'ord-2')->assertOk();
        $this->assertSame(PaymentStatus::Failed, Payment::firstWhere('iyzico_order_reference', 'ord-2')->status);

        // iyzico retries the same order; a later success turns the failed row into a paid one.
        $this->sendWebhook($subscription, 'subscription.order.success', 'ord-2')->assertOk();

        $this->assertSame(2, $subscription->user->payments()->count());
        $this->assertSame(PaymentStatus::Paid, Payment::firstWhere('iyzico_order_reference', 'ord-2')->status);
    }

    public function test_plans_page_lists_only_the_users_own_payments(): void
    {
        $user = User::factory()->create();
        $subscription = Subscription::factory()->for($user)->create(['plan_id' => $this->pro->id]);
        Payment::factory()->for($user)->for($subscription)->create(['plan_name' => 'Pro', 'amount' => 14900]);
        Payment::factory()->for($user)->for($subscription)->failed()->create(['plan_name' => 'Pro']);
        Payment::factory()->create(['plan_name' => 'Başkasının planı']);

        $this->actingAs($user)->get(route('plans.index'))
            ->assertOk()
            ->assertSee('Ödeme geçmişi')
            ->assertSee('149 ₺')
            ->assertSee('Alınamadı')
            ->assertDontSee('Başkasının planı');
    }

    public function test_plans_page_hides_history_when_there_are_no_payments(): void
    {
        $this->actingAs(User::factory()->create())->get(route('plans.index'))->assertOk()->assertDontSee('Ödeme geçmişi');
    }

    private function sendWebhook(Subscription $subscription, string $event, string $orderReference): TestResponse
    {
        $payload = [
            'orderReferenceCode' => $orderReference,
            'customerReferenceCode' => (string) $subscription->iyzico_customer_reference,
            'subscriptionReferenceCode' => (string) $subscription->iyzico_subscription_reference,
            'iyziEventType' => $event,
        ];
        $signature = hash_hmac('sha256', '12345secret'.$event.$payload['subscriptionReferenceCode'].$orderReference.$payload['customerReferenceCode'], 'secret');

        return $this->postJson(route('webhooks.iyzico'), $payload, ['X-IYZ-SIGNATURE-V3' => $signature]);
    }
}
