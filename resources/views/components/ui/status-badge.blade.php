@props([
    'status' => '',
    'label' => null,
])

@php
    $normalized = strtoupper(trim((string) $status));
    $tone = match ($normalized) {
        'DISETUJUI', 'DITERIMA', 'SELESAI', 'POSTED', 'AKTIF', 'DISESUAIKAN' => 'sigma-badge-success',
        'DIAJUKAN', 'DIKIRIM', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'DITERIMA_SEBAGIAN', 'MENUNGGU' => 'sigma-badge-warning',
        'DITOLAK', 'BATAL', 'DITUTUP', 'CRITICAL', 'HABIS' => 'sigma-badge-danger',
        default => '',
    };
@endphp

<span {{ $attributes->merge(['class' => trim("sigma-badge {$tone}")]) }}>
    {{ $label ?? ($normalized !== '' ? $normalized : '-') }}
</span>
