{{-- Escapes first, then wraps only the matched substring in <mark>. --}}
@foreach (\App\Support\SearchHighlight::segments((string) ($value ?? ''), (string) ($query ?? '')) as $segment)
    @if ($segment['match'])
        <mark class="sa-search-match">{{ $segment['text'] }}</mark>@else{{ $segment['text'] }}
    @endif
@endforeach
