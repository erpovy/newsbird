<x-mail::message>
# “{{ $tracker->query }}” için yeni haberler

Takip ettiğiniz arama için güvenilir kaynaklarda **{{ $articles->count() + $remaining }}** yeni haber bulundu.

@foreach ($articles as $article)
**[{{ $article->title }}]({{ $article->url }})**<br>
<small>{{ $article->source_name }} · {{ $article->published_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</small>

@endforeach
@if ($remaining > 0)
…ve {{ $remaining }} haber daha.
@endif

<x-mail::button :url="$url">
Tüm haberleri gör
</x-mail::button>

Bu bildirimi görev ayarlarından kapatabilirsiniz.<br>
{{ config('app.name') }}
</x-mail::message>
