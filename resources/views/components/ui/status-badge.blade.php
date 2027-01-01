@props([
    'status' => '',
    'label' => null,
])

@php
    $normalized = strtoupper(trim((string) $status));
    $tone = match ($normalized) {
        'DISETUJUI', 'DITERIMA', 'SELESAI', 'POSTED', 'AKTIF', 'DISESUAIKAN', 'TERBUKA' => 'sigma-badge-success',
        'DIAJUKAN',
        'DISIAPKAN',
        'DIKIRIM',
        'DIPESAN',
        'SEBAGIAN_DITERIMA',
        'DITERIMA_SEBAGIAN',
        'MENUNGGU',
        'MENUNGGU_REKONSILIASI',
        'MENUNGGU_VERIFIKASI'
            => 'sigma-badge-warning',
        'DITOLAK', 'BATAL', 'DIBATALKAN', 'DITUTUP', 'CRITICAL', 'HABIS' => 'sigma-badge-danger',
        default => '',
    };
    $defaultLabel = match ($normalized) {
        'POSTED' => 'Selesai',
        'DRAFT' => 'Konsep',
        'MENUNGGU_REKONSILIASI' => 'Menunggu Cek',
        'DIPERIKSA' => 'Sudah Dicek',
        'REVERSED' => 'Dibatalkan (riwayat)',
        'DIBATALKAN' => 'Dibatalkan',
        '' => '-',
        default => str_replace('_', ' ', $normalized),
    };
    $displayLabel = $label ?? $defaultLabel;
@endphp

<span {{ $attributes->merge(['class' => trim("sigma-badge {$tone}")]) }}>
    {{ $displayLabel }}
</span>
