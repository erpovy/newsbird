<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('iyzico:sync-plans')]
#[Description('Create iyzico pricing plans for paid plans that do not have one yet')]
class SyncIyzicoPlans extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(IyzicoGateway $iyzico): int
    {
        try {
            $productReference = config('services.iyzico.product_reference')
                ?: $iyzico->createProduct(config('app.name').' Abonelik');

            if (! config('services.iyzico.product_reference')) {
                $this->warn("Yeni iyzico ürünü oluşturuldu. .env dosyasına ekleyin: IYZICO_PRODUCT_REFERENCE={$productReference}");
            }

            $plans = Plan::query()->where('price_monthly', '>', 0)->whereNull('iyzico_pricing_plan_reference')->get();

            foreach ($plans as $plan) {
                $plan->update(['iyzico_pricing_plan_reference' => $iyzico->createPricingPlan($productReference, $plan)]);
                $this->info("{$plan->name}: {$plan->iyzico_pricing_plan_reference}");
            }
        } catch (IyzicoException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info($plans->isEmpty() ? 'Tüm ücretli planlar zaten iyzico ile eşleşmiş.' : 'Planlar eşitlendi.');

        return self::SUCCESS;
    }
}
