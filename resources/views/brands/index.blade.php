@extends('layouts.app')

@section('content')
<div class="wrap dashboard-wrap studio-shell" data-dashboard-tabs data-dashboard-active-tab="{{ $activeTab }}">
    <x-studio-header :tabs="$tabs" :team="$team" :active-tab="$activeTab" :dashboard="true" :query="request()->query()" />
    <div class="dashboard-panel" id="dashboard-overview-panel" role="tabpanel" aria-labelledby="dashboard-overview-tab" data-dashboard-panel="overview" @if ($activeTab !== 'overview') hidden @endif>
        @if ($activeTab === 'overview') @include('team.overview') @endif
    </div>
    @if ($team)
        <div class="dashboard-panel" id="dashboard-space-panel" role="tabpanel" aria-labelledby="dashboard-space-tab" data-dashboard-panel="space" @if ($activeTab !== 'space') hidden @endif>
            @if ($activeTab === 'space') @include('team.space') @endif
        </div>
    @endif
    @if (isset($tabs['brand']))
    <div class="dashboard-panel" id="dashboard-brand-panel" role="tabpanel" aria-labelledby="dashboard-brand-tab" data-dashboard-panel="brand" @if ($activeTab !== 'brand') hidden @endif>
        <section class="dashboard-brands team-workbench brand-directory" aria-labelledby="brand-workspaces-title" data-brand-directory data-studio-scroll>
            <header class="team-mast team-page-heading">
                <div class="studio-page-identity">
                    <x-studio-mark icon="i-studio-brand" />
                    <div><h1 id="brand-workspaces-title">Brand</h1><p class="team-mast-sub" data-brand-count aria-live="polite">{{ $brands->count() }} brand</p></div>
                </div>
                <div class="brand-directory-tools">
                    @if ($brands->isNotEmpty())
                        <label class="brand-directory-search" data-brand-search-control hidden><svg aria-hidden="true"><use href="#i-search"/></svg><span class="sr-only">Cari brand</span><input type="search" placeholder="Cari brand" data-brand-search></label>
                    @endif
                    @can('create', \App\Models\Brand::class)<button class="btn primary" type="button" data-open-modal="brand-modal" data-new-brand><svg aria-hidden="true"><use href="#i-plus"/></svg>Tambah brand</button>@endcan
                </div>
            </header>
            @if ($brands->isNotEmpty())
                <div class="brand-grid">
                    @foreach ($brands as $brand) @include('brands.partials.brand-card', ['brand' => $brand]) @endforeach
                </div>
                <p class="team-surface brand-directory-empty" data-brand-no-results hidden>Brand tidak ditemukan. Coba kata kunci lain.</p>
            @else
                <p class="team-surface brand-directory-empty">Belum ada brand di workspace ini.</p>
            @endif
        </section>
    </div>
    @endif
    <div class="dashboard-panel" id="dashboard-calendar-panel" role="tabpanel" aria-labelledby="dashboard-calendar-tab" data-dashboard-panel="calendar" @if ($activeTab !== 'calendar') hidden @endif>
        @if ($activeTab === 'calendar') @include('brands.partials.dashboard-calendar') @endif
    </div>
    @if (isset($tabs['settings']))
    <div class="dashboard-panel" id="dashboard-settings-panel" role="tabpanel" aria-labelledby="dashboard-settings-tab" data-dashboard-panel="settings" @if ($activeTab !== 'settings') hidden @endif>
        @if ($activeTab === 'settings') @include('brands.partials.settings') @endif
    </div>
    @endif
    @if (isset($tabs['drive']))
    <div class="dashboard-panel" id="dashboard-drive-panel" role="tabpanel" aria-labelledby="dashboard-drive-tab" data-dashboard-panel="drive" @if ($activeTab !== 'drive') hidden @endif>
        @if ($activeTab === 'drive') @include('drive.browser') @endif
    </div>
    @endif
    @if (isset($tabs['upload']))
    <div class="dashboard-panel" id="dashboard-upload-panel" role="tabpanel" aria-labelledby="dashboard-upload-tab" data-dashboard-panel="upload" @if ($activeTab !== 'upload') hidden @endif>
        @if ($activeTab === 'upload') @include('drive.upload') @endif
    </div>
    @endif
    <footer class="studio-footer"><span>Make room for good ideas.</span></footer>
</div>
@can('create', \App\Models\Brand::class) @include('brands.partials.brand-form-modal') @endcan
@if ($activeTab === 'settings') @can('manage-accounts') @include('brands.partials.account-form-modal') @endcan @endif
@include('brands.partials.calendar-content-dialog')
@if (in_array($activeTab, ['drive', 'upload'], true)) @include('drive.dialogs') @endif
@endsection
