<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Notifications\SubscriptionPaymentFailed;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class IyzicoWebhookController extends Controller
{
    /**
     * Handle iyzico subscription notifications (recurring charge success/failure).
     */
    public function __invoke(Request $request, IyzicoGateway $iyzico): Response
    {
        $payload = $request->json()->all();

        if (! $iyzico->hasValidWebhookSignature($payload, (string) $request->header('X-IYZ-SIGNATURE-V3'))) {
            Log::warning('iyzico webhook rejected: bad signature', ['ip' => $request->ip()]);

            return response('invalid signature', 403);
        }

        $subscription = Subscription::query()
            ->where('iyzico_subscription_reference', (string) ($payload['subscriptionReferenceCode'] ?? ''))
            ->first();

        // Unknown subscriptions (e.g. the first charge arriving before our callback) are acknowledged and ignored.
        if ($subscription === null) {
            return response('ignored');
        }

        $orderReference = (string) ($payload['orderReferenceCode'] ?? '') ?: null;

        match ($payload['iyziEventType'] ?? null) {
            'subscription.order.success' => $this->handleSuccess($subscription, $orderReference),
            'subscription.order.failure' => $this->handleFailure($subscription, $orderReference),
            default => null,
        };

        return response('ok');
    }

    private function handleSuccess(Subscription $subscription, ?string $orderReference): void
    {
        $subscription->recordPayment(PaymentStatus::Paid, $orderReference);

        if (in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::Unpaid], true)) {
            $subscription->markPaid();
        }
    }

    private function handleFailure(Subscription $subscription, ?string $orderReference): void
    {
        $subscription->recordPayment(PaymentStatus::Failed, $orderReference);

        if ($subscription->status === SubscriptionStatus::Active) {
            $subscription->markUnpaid();
            $subscription->user->notify(new SubscriptionPaymentFailed($subscription));
        }
    }
}
