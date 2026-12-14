@props([
    'items' => [],
    'cols' => 3,
])

@php
    $colsClass = match ((int) $cols) {
        2 => 'cols-2',
        4 => 'cols-4',
        default => 'cols-3',
    };
@endphp

<dl {{ $attributes->merge(['class' => "sigma-detail-grid {$colsClass}"]) }}>
    @foreach ($items as $item)
        <div class="min-w-0">
            <dt class="sigma-detail-label">{{ $item['label'] }}</dt>
            <dd class="sigma-detail-value">{{ $item['value'] ?? '-' }}</dd>
        </div>
    @endforeach
    {{ $slot }}
</dl>
