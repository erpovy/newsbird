<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\User;
use App\Notifications\BankTransferApproved;
use App\Notifications\BankTransferExpiring;
use App\Notifications\BankTransferOrdered;
use App\Services\PaymentMethods;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BankTransferTest extends TestCase
{
    use RefreshDatabase;

    private Plan $free;

    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->free = Plan::where('slug', 'free')->sole();
        $this->pro = tap(Plan::where('slug', 'pro')->sole())->update(['iyzico_pricing_plan_reference' => 'pp-pro']);
    }

    public function test_admin_turns_payment_methods_on_and_off_and_saves_bank_details(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('admin.settings.payments'), [
            'iyzico_enabled' => '0',
            'bank_transfer_enabled' => '1',
            'bank_name' => 'Ziraat Bankası',
            'bank_account_holder' => 'Artovy Yazılım Ltd. Şti.',
            'bank_iban' => 'tr33 0006 1005 1978 6457 8413 26',
            'bank_note' => 'Açıklamaya referans kodunu yazın.',
        ])->assertRedirect();

        $methods = app(PaymentMethods::class);
        $this->assertFalse($methods->iyzicoEnabled());
        $this->assertTrue($methods->bankTransferEnabled());
        $this->assertSame('TR330006100519786457841326', $methods->bankDetails()['iban']);
    }

    public function test_bank_transfer_needs_a_valid_iban_to_be_switched_on(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.settings.payments'), ['iyzico_enabled' => '1', 'bank_transfer_enabled' => '1', 'bank_iban' => 'TR12 3'])
            ->assertSessionHasErrors(['bank_iban', 'bank_name', 'bank_account_holder']);

        $this->assertFalse(app(PaymentMethods::class)->bankTransferEnabled());
        $this->actingAs(User::factory()->create())->patch(route('admin.settings.payments'), [])->assertForbidden();
    }

    public function test_user_orders_a_plan_by_bank_transfer_and_sees_the_instructions(): void
    {
        $this->enableBankTransfer();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('plans.index'))->assertSee('<select id="months-'.$this->pro->id.'" name="months"', false);
        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 12])->assertRedirect(route('plans.index'));

        $order = $user->subscriptions()->sole();
        $this->assertSame(PaymentMethod::BankTransfer, $order->payment_method);
        $this->assertSame(SubscriptionStatus::Pending, $order->status);
        $this->assertSame(12, $order->months);
        $this->assertSame(12 * 14900, $order->amount);
        $this->assertMatchesRegularExpression('/^NB-[A-Z0-9]{6}$/', $order->bank_reference);
        $this->assertTrue($user->fresh()->currentPlan()->is($this->free));

        $this->actingAs($user)->get(route('plans.index'))
            ->assertSee('TR33 0006 1005 1978 6457 8413 26')
            ->assertSee($order->bank_reference)
            ->assertSee('1.788 ₺');
    }

    public function test_admins_are_emailed_when_a_bank_transfer_order_is_placed(): void
    {
        Notification::fake();
        $this->enableBankTransfer();
        $admins = User::factory()->admin()->count(2)->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 3]);

        $order = $user->subscriptions()->sole();
        Notification::assertSentTo($admins, BankTransferOrdered::class, function (BankTransferOrdered $notification, array $channels, User $admin) use ($order) {
            $mail = $notification->toMail($admin);

            return str_contains($mail->subject, $order->bank_reference) && $mail->actionUrl === route('admin.bank-transfers.index');
        });
        Notification::assertNotSentTo($user, BankTransferOrdered::class);
    }

    public function test_unpaid_orders_are_closed_after_the_payment_window(): void
    {
        $stale = $this->bankOrder();
        $stale->forceFill(['created_at' => now()->subDays(PaymentMethods::BANK_ORDER_VALID_DAYS)->subMinute()])->save();
        $fresh = $this->bankOrder();
        $fresh->user->applyPlan($this->pro);

        $this->artisan('billing:end-canceled')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Ended, $stale->fresh()->status);
        $this->assertSame(SubscriptionStatus::Pending, $fresh->fresh()->status);
        $this->assertTrue($fresh->user->fresh()->plan->is($this->pro));
    }

    public function test_orders_are_refused_when_bank_transfer_is_off_or_months_are_invalid(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 1])->assertSessionHasErrors('payment');

        $this->enableBankTransfer();
        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 2])->assertSessionHasErrors('months');
        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->free), ['months' => 1])->assertSessionHasErrors('payment');

        $this->assertSame(0, $user->subscriptions()->count());
    }

    public function test_a_new_order_replaces_the_previous_unpaid_one_and_can_be_cancelled(): void
    {
        $this->enableBankTransfer();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 1]);
        $first = $user->subscriptions()->sole();
        $this->actingAs($user)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 3]);

        $this->assertSame(SubscriptionStatus::Ended, $first->fresh()->status);
        $second = $user->subscriptions()->where('status', SubscriptionStatus::Pending)->sole();

        $this->actingAs($user)->delete(route('billing.bank-transfer.destroy', $second))->assertRedirect(route('plans.index'));
        $this->assertSame(SubscriptionStatus::Ended, $second->fresh()->status);
        $this->actingAs(User::factory()->create())->delete(route('billing.bank-transfer.destroy', $second))->assertForbidden();
    }

    public function test_admin_approval_activates_the_plan_for_the_paid_months_and_records_the_payment(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $order = $this->bankOrder(months: 3);

        $this->actingAs($admin)->post(route('admin.bank-transfers.approve', $order))->assertRedirect();

        Notification::assertSentTo($order->user, BankTransferApproved::class, function (BankTransferApproved $notification) use ($order) {
            $mail = $notification->toMail($order->user);

            return $mail->subject === 'Havaleniz onaylandı'
                && str_contains(implode(' ', $mail->introLines), now()->addMonths(3)->format('d.m.Y'));
        });

        $order->refresh();
        $this->assertSame(SubscriptionStatus::Active, $order->status);
        $this->assertTrue($order->current_period_end->equalTo(now()->addMonths(3)));
        $this->assertTrue($order->user->fresh()->plan->is($this->pro));

        $payment = $order->payments()->sole();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertSame(3 * 14900, $payment->amount);
    }

    public function test_renewal_before_expiry_extends_from_the_current_period_end(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->admin()->create();
        $current = $this->bankOrder(months: 1);
        $current->update(['status' => SubscriptionStatus::Active, 'current_period_end' => now()->addDays(10)]);
        $renewal = $this->bankOrder(months: 1, user: $current->user);

        $this->actingAs($admin)->post(route('admin.bank-transfers.approve', $renewal));

        $this->assertTrue($renewal->fresh()->current_period_end->equalTo(now()->addDays(10)->addMonth()));
        $this->assertSame(SubscriptionStatus::Ended, $current->fresh()->status);
        $this->assertTrue($current->user->fresh()->plan->is($this->pro));
    }

    public function test_admin_rejects_an_order_and_only_admins_review_transfers(): void
    {
        $admin = User::factory()->admin()->create();
        $order = $this->bankOrder();

        $this->actingAs($order->user)->post(route('admin.bank-transfers.approve', $order))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.bank-transfers.index'))->assertOk()->assertSee($order->bank_reference);
        Notification::fake();
        $this->actingAs($admin)->post(route('admin.bank-transfers.reject', $order))->assertRedirect();
        Notification::assertNothingSent();

        $this->assertSame(SubscriptionStatus::Ended, $order->fresh()->status);
        $this->assertTrue($order->user->fresh()->currentPlan()->is($this->free));
        $this->actingAs($admin)->post(route('admin.bank-transfers.approve', $order))->assertNotFound();
    }

    public function test_expired_bank_transfer_periods_downgrade_the_user(): void
    {
        $order = $this->bankOrder();
        $order->update(['status' => SubscriptionStatus::Active, 'current_period_end' => now()->subMinute()]);
        $order->user->applyPlan($this->pro);

        $this->artisan('billing:end-canceled')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::Ended, $order->fresh()->status);
        $this->assertTrue($order->user->fresh()->currentPlan()->is($this->free));
    }

    public function test_customers_are_reminded_once_a_week_before_their_prepaid_period_ends(): void
    {
        Notification::fake();
        $endingSoon = $this->bankOrder();
        $endingSoon->update(['status' => SubscriptionStatus::Active, 'current_period_end' => now()->addDays(5)]);
        $endingLater = $this->bankOrder();
        $endingLater->update(['status' => SubscriptionStatus::Active, 'current_period_end' => now()->addDays(20)]);
        $alreadyRenewing = $this->bankOrder();
        $alreadyRenewing->update(['status' => SubscriptionStatus::Active, 'current_period_end' => now()->addDays(3)]);
        $this->bankOrder(user: $alreadyRenewing->user);

        $this->artisan('billing:remind-expiring')->assertSuccessful();
        $this->artisan('billing:remind-expiring')->assertSuccessful();

        Notification::assertSentToTimes($endingSoon->user, BankTransferExpiring::class, 1);
        Notification::assertNotSentTo($endingLater->user, BankTransferExpiring::class);
        Notification::assertNotSentTo($alreadyRenewing->user, BankTransferExpiring::class);
        $this->assertNotNull($endingSoon->fresh()->reminded_at);
    }

    public function test_switching_card_payments_off_hides_and_blocks_checkout(): void
    {
        Setting::write(Setting::PAYMENT_IYZICO_ENABLED, '0');
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('billing.checkout', $this->pro))->assertSessionHasErrors('payment');
        $this->actingAs($user)->get(route('plans.index'))->assertDontSee(route('billing.checkout', $this->pro));
    }

    public function test_team_members_and_card_subscribers_cannot_order_by_bank_transfer(): void
    {
        $this->enableBankTransfer();
        $team = Team::factory()->create();
        $member = User::factory()->create();
        $member->joinTeam($team, TeamRole::Member);
        $cardSubscriber = Subscription::factory()->create(['plan_id' => $this->pro->id])->user;

        $this->actingAs($member)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 1])->assertSessionHasErrors('payment');
        $this->actingAs($cardSubscriber)->post(route('billing.bank-transfer.store', $this->pro), ['months' => 1])->assertSessionHasErrors('payment');
    }

    private function enableBankTransfer(): void
    {
        Setting::write(Setting::PAYMENT_BANK_ENABLED, '1');
        Setting::write(Setting::BANK_NAME, 'Ziraat Bankası');
        Setting::write(Setting::BANK_ACCOUNT_HOLDER, 'Artovy Yazılım Ltd. Şti.');
        Setting::write(Setting::BANK_IBAN, 'TR330006100519786457841326');
    }

    private function bankOrder(int $months = 1, ?User $user = null): Subscription
    {
        return Subscription::factory()->bankTransfer($months)->create([
            'plan_id' => $this->pro->id,
            ...($user ? ['user_id' => $user->id] : []),
        ]);
    }
}
