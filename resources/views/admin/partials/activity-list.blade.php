@if ($logs->isEmpty())
    <p class="mt-3 text-sm text-white/45">Kayıtlı işlem yok.</p>
@else
    <ul class="mt-3 divide-y divide-white/[0.06] text-sm">
        @foreach ($logs as $log)
            <li class="py-2.5">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="text-white">
                        {{ $log->label() }}
                        @if ($log->status >= 400)<span class="chip chip-paused ml-1 !py-0">başarısız · {{ $log->status }}</span>@endif
                    </span>
                    <time datetime="{{ $log->created_at->toIso8601String() }}" class="text-xs text-white/50">{{ $log->created_at->format('d.m.Y H:i:s') }}</time>
                </div>
                <div class="mt-0.5 text-xs text-white/45">
                    @if ($showUser)
                        @if ($log->user)
                            <a href="{{ route('admin.users.show', $log->user_id) }}" class="text-white/70 hover:text-white">{{ $log->user_email }}</a>
                        @else
                            {{ $log->user_email }} (silinmiş)
                        @endif
                        ·
                    @endif
                    {{ $log->method }} /{{ $log->path }} · {{ $log->ip }}
                </div>
                @if ($log->details)
                    <p class="mt-1 text-xs break-all text-white/55">{{ json_encode($log->details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</p>
                @endif
            </li>
        @endforeach
    </ul>
@endif
