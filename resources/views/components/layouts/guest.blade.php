@props(['title' => null, 'heading' => null, 'subheading' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
    @include('partials.aurora')
    <main class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <div class="mb-8">@include('partials.logo')</div>

        <section class="glass w-full max-w-md p-7 sm:p-9" aria-labelledby="auth-heading">
            @if ($heading)
                <h1 id="auth-heading" class="text-2xl font-semibold tracking-tight text-white">{{ $heading }}</h1>
            @endif
            @if ($subheading)
                <p class="mt-2 text-sm text-white/60">{{ $subheading }}</p>
            @endif
            <div class="mt-7">
                @include('partials.flash')
                {{ $slot }}
            </div>
        </section>

        @isset($footer)
            <p class="mt-6 text-sm text-white/60">{{ $footer }}</p>
        @endisset
    </main>
</body>
</html>
