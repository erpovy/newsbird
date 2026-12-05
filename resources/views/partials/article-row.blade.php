{{-- @var \App\Models\Article $article --}}
<li>
    <a href="{{ $article->url }}" target="_blank" rel="noopener noreferrer nofollow"
       class="group flex items-start gap-4 rounded-2xl px-4 py-3.5 transition hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-aurora-cyan">
        <span class="mt-1 grid size-8 shrink-0 place-items-center rounded-xl bg-white/[0.07] text-[11px] font-bold text-white/70 ring-1 ring-white/10" aria-hidden="true">
            {{ mb_strtoupper(mb_substr($article->source_name ?? '?', 0, 2)) }}
        </span>
        <span class="min-w-0 flex-1">
            <span class="block text-sm leading-snug font-medium text-white group-hover:text-cyan-100">{{ $article->title }}</span>
            <span class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-white/50">
                <span class="font-medium text-white/70">{{ $article->source_name }}</span>
                <span aria-hidden="true">·</span>
                <time datetime="{{ $article->published_at?->toIso8601String() }}" title="{{ $article->published_at?->format('d.m.Y H:i') }}">{{ $article->published_at?->diffForHumans() }}</time>
                @if (($showTracker ?? false) && $article->tracker)
                    <span class="chip !py-0.5">“{{ $article->tracker->query }}”</span>
                @endif
            </span>
        </span>
        <svg class="mt-1.5 size-4 shrink-0 text-white/30 transition group-hover:translate-x-0.5 group-hover:text-white/70" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M11 3a1 1 0 1 0 0 2h2.59l-6.3 6.3a1 1 0 1 0 1.42 1.4L15 6.42V9a1 1 0 1 0 2 0V4a1 1 0 0 0-1-1h-5Z"/><path d="M5 5a2 2 0 0 0-2 2v8c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2v-3a1 1 0 1 0-2 0v3H5V7h3a1 1 0 0 0 0-2H5Z"/></svg>
    </a>
</li>
