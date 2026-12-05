<?php

namespace App\Services\Iyzico;

use App\Models\Plan;
use Iyzipay\IyzipayResource;
use Iyzipay\Model\Customer;
use Iyzipay\Model\Locale;
use Iyzipay\Model\Subscription\RetrieveSubscriptionCheckoutForm;
use Iyzipay\Model\Subscription\SubscriptionCancel;
use Iyzipay\Model\Subscription\SubscriptionCreateCheckoutForm;
use Iyzipay\Model\Subscription\SubscriptionPricingPlan;
use Iyzipay\Model\Subscription\SubscriptionProduct;
use Iyzipay\Model\Subscription\SubscriptionUpgrade;
use Iyzipay\Options;
use Iyzipay\Request\Subscription\RetrieveSubscriptionCreateCheckoutFormRequest;
use Iyzipay\Request\Subscription\SubscriptionCancelRequest;
use Iyzipay\Request\Subscription\SubscriptionCreateCheckoutFormRequest;
use Iyzipay\Request\Subscription\SubscriptionCreatePricingPlanRequest;
use Iyzipay\Request\Subscription\SubscriptionCreateProductRequest;
use Iyzipay\Request\Subscription\SubscriptionUpgradeRequest;
use Throwable;

/**
 * Thin adapter over the iyzico Subscription API so the rest of the app never touches the SDK.
 */
class IyzicoGateway
{
    private const COUNTRY = 'Turkey';

    /**
     * Open a hosted subscription checkout form.
     *
     * @return array{token: string, content: string}
     */
    public function initializeCheckout(Plan $plan, BillingDetails $billing, string $callbackUrl, string $conversationId): array
    {
        $customer = new Customer;
        $customer->setName($billing->name);
        $customer->setSurname($billing->surname);
        $customer->setIdentityNumber($billing->identityNumber);
        $customer->setEmail($billing->email);
        $customer->setGsmNumber($billing->gsmNumber);
        foreach (['Billing', 'Shipping'] as $kind) {
            $customer->{"set{$kind}ContactName"}("{$billing->name} {$billing->surname}");
            $customer->{"set{$kind}City"}($billing->city);
            $customer->{"set{$kind}Country"}(self::COUNTRY);
            $customer->{"set{$kind}Address"}($billing->address);
        }

        $request = new SubscriptionCreateCheckoutFormRequest;
        $request->setLocale(Locale::TR);
        $request->setConversationId($conversationId);
        $request->setPricingPlanReferenceCode($plan->iyzico_pricing_plan_reference);
        $request->setSubscriptionInitialStatus('ACTIVE');
        $request->setCallbackUrl($callbackUrl);
        $request->setCustomer($customer);

        $form = $this->call(fn () => SubscriptionCreateCheckoutForm::create($request, $this->options()));

        return ['token' => (string) $form->getToken(), 'content' => (string) $form->getCheckoutFormContent()];
    }

    /**
     * Read the result of a completed checkout form.
     *
     * @return array{subscription_reference: string, customer_reference: string, subscription_status: string}
     */
    public function retrieveCheckout(string $token): array
    {
        $request = new RetrieveSubscriptionCreateCheckoutFormRequest;
        $request->setCheckoutFormToken($token);

        $result = $this->call(fn () => RetrieveSubscriptionCheckoutForm::retrieve($request, $this->options()));

        return [
            'subscription_reference' => (string) $result->getReferenceCode(),
            'customer_reference' => (string) $result->getCustomerReferenceCode(),
            'subscription_status' => (string) $result->getSubscriptionStatus(),
        ];
    }

    /**
     * Stop future charges of a subscription.
     */
    public function cancel(string $subscriptionReference): void
    {
        $request = new SubscriptionCancelRequest;
        $request->setSubscriptionReferenceCode($subscriptionReference);

        $this->call(fn () => SubscriptionCancel::cancel($request, $this->options()));
    }

    /**
     * Move a subscription to another pricing plan immediately.
     */
    public function upgrade(string $subscriptionReference, Plan $plan): void
    {
        $request = new SubscriptionUpgradeRequest;
        $request->setSubscriptionReferenceCode($subscriptionReference);
        $request->setNewPricingPlanReferenceCode($plan->iyzico_pricing_plan_reference);
        $request->setUpgradePeriod('NOW');
        $request->setResetRecurrenceCount(true);

        $this->call(fn () => SubscriptionUpgrade::update($request, $this->options()));
    }

    /**
     * Create the product that groups all pricing plans; returns its reference code.
     */
    public function createProduct(string $name): string
    {
        $request = new SubscriptionCreateProductRequest;
        $request->setLocale(Locale::TR);
        $request->setName($name);

        return (string) $this->call(fn () => SubscriptionProduct::create($request, $this->options()))->getReferenceCode();
    }

    /**
     * Create a monthly recurring TRY pricing plan; returns its reference code.
     */
    public function createPricingPlan(string $productReference, Plan $plan): string
    {
        $request = new SubscriptionCreatePricingPlanRequest;
        $request->setLocale(Locale::TR);
        $request->setProductReferenceCode($productReference);
        $request->setName("{$plan->name} (aylık)");
        $request->setPrice(number_format($plan->price_monthly / 100, 2, '.', ''));
        $request->setCurrencyCode('TRY');
        $request->setPaymentInterval('MONTHLY');
        $request->setPaymentIntervalCount(1);
        $request->setPlanPaymentType('RECURRING');

        return (string) $this->call(fn () => SubscriptionPricingPlan::create($request, $this->options()))->getReferenceCode();
    }

    /**
     * Whether a webhook's X-IYZ-SIGNATURE-V3 header matches its payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hasValidWebhookSignature(array $payload, string $signature): bool
    {
        $secret = (string) config('services.iyzico.secret_key');

        $message = config('services.iyzico.merchant_id')
            .$secret
            .($payload['iyziEventType'] ?? '')
            .($payload['subscriptionReferenceCode'] ?? '')
            .($payload['orderReferenceCode'] ?? '')
            .($payload['customerReferenceCode'] ?? '');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $message, $secret), strtolower($signature));
    }

    /**
     * Run an SDK call and turn failures into IyzicoException.
     *
     * @template T of IyzipayResource
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function call(callable $callback): IyzipayResource
    {
        try {
            $result = $callback();
        } catch (Throwable $e) {
            throw new IyzicoException('iyzico bağlantı hatası: '.$e->getMessage(), previous: $e);
        }

        if ($result->getStatus() !== 'success') {
            throw new IyzicoException(trim($result->getErrorMessage().' ('.$result->getErrorCode().')'));
        }

        return $result;
    }

    private function options(): Options
    {
        $options = new Options;
        $options->setApiKey((string) config('services.iyzico.api_key'));
        $options->setSecretKey((string) config('services.iyzico.secret_key'));
        $options->setBaseUrl((string) config('services.iyzico.base_url'));

        return $options;
    }
}
