<x-layouts.app :title="$plan->name.' ödeme'">
    <h1 class="text-2xl font-semibold tracking-tight text-white">{{ $plan->name }} aboneliği · {{ $plan->formattedPrice() }} / ay</h1>
    <p class="mt-1 text-sm text-white/55">Kart bilgilerinizi aşağıdaki iyzico formuna girin.</p>

    {{-- iyzico renders its hosted form into this container. Light background keeps the form readable. --}}
    <div class="mt-6 overflow-hidden rounded-3xl bg-white p-2 sm:p-4">
        <div id="iyzipay-checkout-form" class="responsive"></div>
    </div>

    {{-- Script returned by iyzico's API (trusted origin over TLS). --}}
    {!! $checkoutFormContent !!}
</x-layouts.app>
