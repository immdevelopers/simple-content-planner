@extends('layouts.app')

@section('title', "Content Planner {$brand->name}")

@section('content')
<div class="wrap workspace-wrap studio-shell brand-workspace">
    <x-studio-header :tabs="$tabs" :team="$team" active-tab="brand" :query="['period' => $selectedMonth->format('Y-m')]" />
    <div class="brand-workspace-body" data-studio-scroll>
        <header class="workspace-hero">
            <div class="workspace-hero-copy">
                <a class="workspace-back" href="{{ route('brands.index', ['tab' => 'brand']) }}"><svg aria-hidden="true"><use href="#i-arrow-left"/></svg>Semua brand</a>
                <div class="workspace-identity">
                    <span class="brand-logo-frame" aria-hidden="true">
                        @if ($brand->logo_path)
                            <span class="logo has-image"><img src="{{ $brand->logoUrl() }}" alt="" width="56" height="56" decoding="async"></span>
                        @else
                            <span class="logo">{{ $brand->initials() }}</span>
                        @endif
                    </span>
                    <div>
                        <p>Content Planner · {{ $selectedMonth->locale('id')->translatedFormat('F Y') }}</p>
                        <h1 id="workspace-title">{{ $brand->name }}</h1>
                    </div>
                </div>
            </div>
            <div class="workspace-hero-actions">
                @if (auth()->user()->isSuperAdmin())
                    <a class="btn" href="{{ route('contents.archive', $brand) }}">Arsip jadwal</a>
                @endif
                <a class="workspace-calendar-link" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $selectedMonth->format('Y-m'), 'brands' => $brand->id]) }}"><svg aria-hidden="true"><use href="#i-calendar"/></svg>Lihat kalender brand</a>
                @can('create', [\App\Models\ContentPlan::class, $brand])
                    <button class="btn workspace-create" type="button" data-open-modal="content-modal" data-new-content><svg aria-hidden="true"><use href="#i-plus"/></svg>Tambah konten</button>
                @endcan
            </div>
        </header>

        <div class="planner-shell">
            <main class="main workspace-content" aria-labelledby="workspace-content-title">
                <div class="workspace-toolbar">
                    <div class="workspace-toolbar-head">
                        <div><h2 id="workspace-content-title">{{ $view === 'timeline' ? 'Timeline konten' : 'Feed konten' }}</h2><p>{{ $plans->count() }} dari {{ $stats['total'] }} konten bulan ini</p></div>
                        <nav class="view-tabs" aria-label="Tampilan planner">
                            @foreach (['timeline' => ['Timeline', 'i-flow'], 'feed' => ['Feed', 'i-studio-library']] as $value => [$label, $icon])
                                <a class="view-tab {{ $view === $value ? 'active' : '' }}" @if ($view === $value) aria-current="page" @endif
                                   href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => $type, 'status' => $status, 'view' => $value]) }}"><svg aria-hidden="true"><use href="#{{ $icon }}"/></svg>{{ $label }}</a>
                            @endforeach
                        </nav>
                    </div>
                    <a class="workspace-jump" href="#workspace-schedule-title"><svg aria-hidden="true"><use href="#i-calendar"/></svg>Jadwal bulan ini</a>
                    <nav class="filters" aria-label="Filter format konten">
                        <a class="chip {{ $type === 'semua' ? 'active' : '' }}" @if ($type === 'semua') aria-current="page" @endif
                           href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => 'semua', 'status' => $status, 'view' => $view]) }}">Semua <span>{{ $stats['total'] }}</span></a>
                        @foreach ($stats['types'] as $contentType)
                            <a class="chip {{ $type === $contentType['slug'] ? 'active' : '' }}" @if ($type === $contentType['slug']) aria-current="page" @endif
                               href="{{ route('brands.workspace', ['brand' => $brand, 'year' => $year, 'month' => $month, 'type' => $contentType['slug'], 'status' => $status, 'view' => $view]) }}">{{ $contentType['name'] }} <span>{{ $contentType['count'] }}</span></a>
                        @endforeach
                        @if ($status !== 'semua')
                            <span class="filter-state">Status: {{ $status === 'dibuat' ? 'Sudah dibuat' : 'Belum dibuat' }}</span>
                        @endif
                    </nav>
                </div>
                @include("workspace.partials.{$view}")
            </main>
            @include('workspace.partials.sidebar')
        </div>
    </div>
</div>
@can('create', [\App\Models\ContentPlan::class, $brand]) @include('workspace.partials.content-form-modal') @endcan
@endsection
