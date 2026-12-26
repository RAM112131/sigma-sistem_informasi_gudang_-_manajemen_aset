@extends('layouts.app')

@section('title', $menu['label'] . ' — ' . config('app.name', 'SIGMA'))
@section('mobile_title', $menu['group_key'] === 'admin_gu_rekap' ? 'Rekap GU' : 'Administrasi GU')

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header :title="$menu['label']" :subtitle="$content['description']" :badge="$menu['group_label']" />

        <x-ui.card title="Cakupan menu">
            <p class="text-sm leading-relaxed text-slate-700">{{ $content['scope'] }}</p>
        </x-ui.card>

        <x-ui.alert type="info" title="Menu aktif">
            {{ $content['note'] }}
        </x-ui.alert>

        <div>
            <a href="{{ route('unit-bisnis.admin-gu.dashboard') }}" class="sigma-btn sigma-btn-secondary">
                Kembali ke Dashboard GU
            </a>
        </div>
    </div>
@endsection
