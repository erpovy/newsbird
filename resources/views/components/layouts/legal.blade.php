@props(['title'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body>
    @include('partials.aurora')
    <main class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <a href="{{ route('home') }}" class="mb-8 inline-block">@include('partials.logo')</a>
        <article class="glass p-7 sm:p-10 text-sm leading-relaxed text-white/75 [&_h2]:mt-8 [&_h2]:mb-2 [&_h2]:text-base [&_h2]:font-semibold [&_h2]:text-white [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5 [&_p]:mt-3 [&_a]:font-semibold [&_a]:text-white [&_a]:underline">
            <h1 class="text-2xl font-semibold tracking-tight text-white">{{ $title }}</h1>
            <p class="!mt-1 text-xs text-white/45">Son güncelleme: {{ config('legal.updated_at') }}</p>
            {{ $slot }}
        </article>
    </main>
</body>
</html>
