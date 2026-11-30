@extends('layouts.app')

@section('content')
@php
    $activeTab = in_array(request()->query('tab'), ['brand', 'calendar', 'upload', 'drive', 'settings'], true) ? request()->query('tab') : 'overview';
@endphp
<div class="wrap dashboard-wrap studio-shell" data-dashboard-tabs data-dashboard-active-tab="{{ $activeTab }}">
    <header class="studio-topbar">
        <a class="studio-wordmark" href="{{ route('brands.index') }}" aria-label="IMM Content Planner, beranda"><img class="studio-logo-on-dark" src="{{ asset('images/imm-logo-on-dark.png') }}" alt="" width="76" height="43"><img class="studio-logo-on-light" src="{{ asset('images/imm-logo-on-light.png') }}" alt="" width="76" height="43"><span>content<br>planner</span></a>
        <nav class="dashboard-tabs" role="tablist" aria-label="Dashboard">
            @foreach (['overview' => ['Ringkasan', 'i-note'], 'brand' => ['Brand', 'i-carousel'], 'calendar' => ['Kalender', 'i-calendar'], 'upload' => ['Upload Konten', 'i-plus'], 'drive' => ['My Drive', 'i-folder'], 'settings' => ['Pengaturan', 'i-settings']] as $key => [$label, $icon])
                @php($tabQuery = in_array($key, ['drive', 'upload']) ? \Illuminate\Support\Arr::except(request()->query(), ['drive_brand', 'drive_folder', 'drive_package', 'drive_q', 'drive_status', 'drive_page', 'drive_view']) : request()->query())
                <a class="dashboard-tab" id="dashboard-{{ $key }}-tab" role="tab" href="{{ route('brands.index', array_merge($tabQuery, ['tab' => $key])) }}" aria-controls="dashboard-{{ $key }}-panel" aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}" tabindex="{{ $activeTab === $key ? '0' : '-1' }}" data-dashboard-tab="{{ $key }}"><span class="icon" aria-hidden="true"><svg><use href="#{{ $icon }}"/></svg></span>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="studio-account-actions">
            <x-theme-toggle />
            <details class="studio-account">
                <summary aria-label="Menu akun {{ auth()->user()->name }}"><span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span></summary>
                <div class="studio-account-menu"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small><small>{{ auth()->user()->roleLabel() }}</small><form method="POST" action="{{ route('logout') }}">@csrf<button class="btn" type="submit">Logout</button></form></div>
            </details>
        </div>
    </header>
    <div class="dashboard-panel" id="dashboard-overview-panel" role="tabpanel" aria-labelledby="dashboard-overview-tab" data-dashboard-panel="overview" @if ($activeTab !== 'overview') hidden @endif>
    <section class="studio-welcome" aria-label="Ringkasan workspace">
        <div><h1><span class="studio-greeting-hello">Halo,</span> <strong class="studio-greeting-user">{{ auth()->user()->name }}</strong><span class="studio-greeting-dot">.</span></h1></div>
        <div class="studio-welcome-actions"><span class="studio-date"><span class="icon"><svg><use href="#i-calendar"/></svg></span>{{ $today->locale('id')->translatedFormat('l, d M Y') }}</span>@can('create', \App\Models\Brand::class)<button class="btn studio-create" type="button" data-open-modal="brand-modal" data-new-brand><span class="icon"><svg><use href="#i-plus"/></svg></span>Tambah brand</button>@endcan</div>
    </section>
        @include('brands.partials.studio-overview')
    </div>
    <div class="dashboard-panel" id="dashboard-brand-panel" role="tabpanel" aria-labelledby="dashboard-brand-tab" data-dashboard-panel="brand" @if ($activeTab !== 'brand') hidden @endif>
        <section class="dashboard-brands" aria-labelledby="brand-workspaces-title">
            <div class="dashboard-section-head"><div><span class="dashboard-eyebrow">WORKSPACES</span><h2 id="brand-workspaces-title">Brand kamu <span>{{ $brands->count() }}</span></h2></div><p>Setiap brand punya ruang untuk ide besarnya.</p></div>
            <div class="brand-grid">
                @foreach ($brands as $brand) @include('brands.partials.brand-card', ['brand' => $brand]) @endforeach
                @can('create', \App\Models\Brand::class)<button class="add-card" type="button" data-open-modal="brand-modal" data-new-brand><span class="add-plus">+</span><strong>Tambah brand</strong><span>Mulai workspace baru</span></button>@endcan
            </div>
        </section>
    </div>
    <div class="dashboard-panel" id="dashboard-calendar-panel" role="tabpanel" aria-labelledby="dashboard-calendar-tab" data-dashboard-panel="calendar" @if ($activeTab !== 'calendar') hidden @endif>
        @include('brands.partials.dashboard-calendar')
    </div>
    <div class="dashboard-panel" id="dashboard-settings-panel" role="tabpanel" aria-labelledby="dashboard-settings-tab" data-dashboard-panel="settings" @if ($activeTab !== 'settings') hidden @endif>
        @include('brands.partials.settings')
    </div>
    <div class="dashboard-panel" id="dashboard-drive-panel" role="tabpanel" aria-labelledby="dashboard-drive-tab" data-dashboard-panel="drive" @if ($activeTab !== 'drive') hidden @endif>
        @if ($activeTab !== 'upload') @include('drive.browser') @endif
    </div>
    <div class="dashboard-panel" id="dashboard-upload-panel" role="tabpanel" aria-labelledby="dashboard-upload-tab" data-dashboard-panel="upload" @if ($activeTab !== 'upload') hidden @endif>
        @if ($activeTab === 'upload') @include('drive.upload') @endif
    </div>
    <footer class="studio-footer"><span>Make room for good ideas.</span></footer>
</div>
@can('create', \App\Models\Brand::class) @include('brands.partials.brand-form-modal') @endcan
@can('manage-accounts') @include('brands.partials.account-form-modal') @endcan
@include('brands.partials.calendar-content-dialog')
@include('drive.dialogs')
@endsection
