@props(['tabs', 'team', 'activeTab', 'dashboard' => false, 'query' => []])
<header class="studio-topbar">
    <a class="studio-wordmark" href="{{ route('brands.index') }}" aria-label="IMM Content Planner, beranda"><img class="studio-logo-on-dark" src="{{ asset('images/imm-logo-on-dark.png') }}" alt="" width="76" height="43"><img class="studio-logo-on-light" src="{{ asset('images/imm-logo-on-light.png') }}" alt="" width="76" height="43"><span>content<br>planner</span></a>
    <nav class="dashboard-tabs" @if ($dashboard) role="tablist" @endif aria-label="Dashboard">
        @foreach ($tabs as $key => [$label, $icon])
            @php
                $tabQuery = in_array($key, ['drive', 'upload']) ? \Illuminate\Support\Arr::except($query, ['drive_brand', 'drive_folder', 'drive_package', 'drive_q', 'drive_status', 'drive_page', 'drive_view', 'upload_view']) : $query;
                $active = $activeTab === $key;
            @endphp
            <a class="dashboard-tab" href="{{ route('brands.index', array_merge($tabQuery, ['tab' => $key])) }}"
                @if ($dashboard)
                    id="dashboard-{{ $key }}-tab" role="tab" aria-controls="dashboard-{{ $key }}-panel" aria-selected="{{ $active ? 'true' : 'false' }}" tabindex="{{ $active ? '0' : '-1' }}" data-dashboard-tab="{{ $key }}" @if ($team && $key === 'overview') data-dashboard-reload @endif
                @elseif ($active) aria-current="location" @endif
            ><span class="icon" aria-hidden="true"><svg><use href="#{{ $icon }}"/></svg></span>{{ $label }}</a>
        @endforeach
    </nav>
    <div class="studio-account-actions">
        @if ($team) @include('team.notices') @endif
        <x-theme-toggle />
        <details class="studio-account">
            <summary aria-label="Menu akun {{ auth()->user()->name }}"><span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</span></summary>
            <div class="studio-account-menu"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small><small>{{ auth()->user()->roleLabel() }}</small><form method="POST" action="{{ route('logout') }}">@csrf<button class="btn" type="submit">Logout</button></form></div>
        </details>
    </div>
</header>
<button class="studio-scroll-top" type="button" aria-label="Kembali ke atas" title="Kembali ke atas" data-studio-scroll-top hidden>
    <svg aria-hidden="true"><use href="#i-chevron-up"/></svg>
</button>
