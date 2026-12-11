<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>“{{ $search->query }}” · NewsBird</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2937; }
        .logo { height: 40px; margin-bottom: 14px; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        .meta { color: #6b7280; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 6px 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        td.date { width: 95px; color: #6b7280; white-space: nowrap; }
        a { color: #0e7490; text-decoration: none; }
        .source { color: #6b7280; font-size: 10px; }
    </style>
</head>
<body>
    <img src="{{ public_path('images/logo-pdf.jpg') }}" alt="newsbird" class="logo">
    <h1>“{{ $search->query }}”</h1>
    <p class="meta">
        {{ $search->from_date->format('d.m.Y') }} – {{ $search->to_date->format('d.m.Y') }} · {{ number_format(count($search->results), 0, ',', '.') }} haber · NewsBird
    </p>
    @if ($notice = $search->truncationNotice())
        <p class="meta">{{ $notice }}</p>
    @endif

    @if ($search->articles()->isEmpty())
        <p>Bu aralıkta haber bulunamadı.</p>
    @else
        {{-- DomPDF lays out one long table in quadratic time; 50-row tables keep a 2,000-row search fast and small. --}}
        @foreach ($search->articles()->chunk(50) as $articles)
            <table>
                @foreach ($articles as $article)
                    <tr>
                        <td class="date">{{ $article->published_at->format('d.m.Y H:i') }}</td>
                        <td><a href="{{ $article->url }}">{{ $article->title }}</a> <span class="source">· {{ $article->source_name }}</span></td>
                    </tr>
                @endforeach
            </table>
        @endforeach
    @endif
</body>
</html>
