<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SubscriptionStatus;
use App\Enums\TrackerInterval;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    /**
     * List plans with their limits and subscriber counts.
     */
    public function index(): View
    {
        return view('admin.plans', [
            'plans' => Plan::query()
                ->withCount(['users', 'subscriptions as active_subscriptions_count' => fn ($query) => $query->where('status', SubscriptionStatus::Active)])
                ->orderBy('sort_order')
                ->get(),
            'intervals' => TrackerInterval::cases(),
            'iyzicoReady' => filled(config('services.iyzico.api_key')) && filled(config('services.iyzico.product_reference')),
        ]);
    }

    /**
     * Change a plan's name, price, limits and features.
     *
     * A new price gets a new iyzico pricing plan: iyzico cannot change the price of an
     * existing one, so current subscribers keep paying the old price.
     */
    public function update(Request $request, Plan $plan, IyzicoGateway $iyzico): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0', 'max:'.($plan->is_default ? 0 : 100000)],
            'max_trackers' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_members' => ['required', 'integer', 'min:1', 'max:500'],
            'min_interval_hours' => ['required', Rule::enum(TrackerInterval::class)],
            'has_archive_search' => ['boolean'],
            'features' => ['nullable', 'string', 'max:1000'],
        ], $plan->is_default ? ['price.max' => 'Varsayılan (ücretsiz) planın fiyatı 0 olmalıdır.'] : []);

        $plan->fill([
            'name' => $data['name'],
            'price_monthly' => (int) round($data['price'] * 100),
            'max_trackers' => $data['max_trackers'],
            'max_members' => $data['max_members'],
            'min_interval_hours' => $data['min_interval_hours'],
            'has_archive_search' => $request->boolean('has_archive_search'),
            'features' => $this->featureLines($data['features'] ?? ''),
        ]);

        if ($plan->isDirty('price_monthly')) {
            try {
                $plan->iyzico_pricing_plan_reference = $this->newPricingPlanReference($plan, $iyzico);
            } catch (IyzicoException $e) {
                return back()->withInput()->withErrors(['price' => 'iyzico fiyat planı oluşturulamadı: '.$e->getMessage()]);
            }
        }

        $plan->save();

        if ($plan->wasChanged(['max_trackers', 'max_members', 'min_interval_hours'])) {
            $this->enforceLimits($plan);
        }

        return back()->with('status', "{$plan->name} planı güncellendi.");
    }

    /**
     * Split the admin's textarea into feature lines: one per line, blanks dropped.
     *
     * @return list<string>
     */
    private function featureLines(string $text): array
    {
        return collect(preg_split('/\R/', $text))
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Create the iyzico pricing plan for the new price, or null when the plan cannot be sold online yet.
     */
    private function newPricingPlanReference(Plan $plan, IyzicoGateway $iyzico): ?string
    {
        $productReference = config('services.iyzico.product_reference');

        if ($plan->price_monthly === 0 || blank($productReference) || blank(config('services.iyzico.api_key'))) {
            return null;
        }

        return $iyzico->createPricingPlan($productReference, $plan);
    }

    /**
     * Bring every user on the plan within its (possibly lowered) limits.
     */
    private function enforceLimits(Plan $plan): void
    {
        User::query()
            ->where('plan_id', $plan->id)
            ->when($plan->is_default, fn ($query) => $query->orWhereNull('plan_id'))
            ->each(fn (User $user) => $user->applyPlan($plan));
    }
}
