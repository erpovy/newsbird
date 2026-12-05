{{-- Expects: $selected (int), $allowedIntervals (list<TrackerInterval>) --}}
@php($allowedValues = array_map(fn ($i) => $i->value, $allowedIntervals))
<fieldset>
    <legend class="field-label">Tarama sıklığı</legend>
    <div class="segmented">
        @foreach (\App\Enums\TrackerInterval::cases() as $interval)
            @php($isAllowed = in_array($interval->value, $allowedValues, true))
            <label @unless ($isAllowed) title="Bu sıklık için planınızı yükseltin" @endunless>
                <input type="radio" name="interval_hours" value="{{ $interval->value }}" @checked((int) $selected === $interval->value) @disabled(! $isAllowed)>
                <span>{{ $interval->value }} sa</span>
                @unless ($isAllowed)
                    <svg class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-label="kilitli"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"/></svg>
                @endunless
            </label>
        @endforeach
    </div>
    @error('interval_hours')<p class="field-error">{{ $message }}</p>@enderror
</fieldset>
