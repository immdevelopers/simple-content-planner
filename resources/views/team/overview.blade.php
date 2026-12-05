@php
    $personal = request('summary') === 'mine';
    $viewer = auth()->user();
    $admin = $viewer->isSuperAdmin();
    $period = $calendarMonth->format('Y-m');
    $counts = $studioPlans->countBy('stage');
    $total = $studioPlans->count();
    $published = $counts->get('published', 0);
    $percent = $total ? round(100 * $published / $total) : 0;
    $monthLabel = $calendarMonth->locale('id')->translatedFormat('F Y');
    $calendarParams = ['tab' => 'calendar', 'period' => $period];
    $todayParams = ['tab' => 'calendar', 'period' => $today->format('Y-m'), 'date' => $today->toDateString()];
    $open = $studioPlans->whereNotIn('stage', ['ready', 'published']);
    $next = $open->where('date', '>=', $today->toDateString())->take(5);
    $late = $studioPlans->where('is_late', true)->count();
    $todayCounts = $studioTodayPlans->countBy('stage');
@endphp
<section class="team-workbench team-overview summary-workbench" aria-labelledby="team-overview-title" data-studio-scroll>
    <header class="team-mast team-page-heading">
        <div>
            <p class="team-overline"><svg aria-hidden="true"><use href="#i-calendar"/></svg>{{ $today->locale('id')->translatedFormat('l, d F Y') }}</p>
            <h1 id="team-overview-title">Halo, <strong>{{ $viewer->name }}.</strong></h1>
        </div>
        <div class="team-mast-controls">
            <nav class="team-segment" aria-label="Cakupan ringkasan">
                <a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $period]) }}" @if (!$personal) aria-current="page" @endif>Tim</a>
                <a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $period, 'summary' => 'mine']) }}" @if ($personal) aria-current="page" @endif>Saya</a>
            </nav>
            @can('create', \App\Models\Brand::class)
                <button class="btn team-add-brand" type="button" data-open-modal="brand-modal" data-new-brand><svg aria-hidden="true"><use href="#i-plus"/></svg>Tambah brand</button>
            @endcan
        </div>
    </header>

    @if ($personal)
        <div class="team-overview-top">
            <section class="team-surface team-personal" aria-labelledby="team-personal-title">
                <h2 id="team-personal-title">Ringkasan tugas saya</h2>
                <div class="team-personal-metrics">
                    @foreach (['active' => 'Perlu tindakan', 'waiting' => 'Menunggu', 'done' => 'Selesai'] as $key => $label)
                        <a href="{{ route('brands.index', ['tab' => 'space', 'tasks' => $key]) }}"><strong>{{ $teamPersonal[$key] }}</strong><span>{{ $label }}</span><svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
                    @endforeach
                </div>
            </section>
            @include('team.overview-focus')
        </div>
    @else
        @include('team.overview-reel')
        <div class="summary-signals">
            <a class="team-surface summary-signal" href="{{ route('brands.index', $todayParams) }}">
                <x-studio-mark icon="i-calendar" class="studio-mark-small" />
                <span><strong>{{ $studioTodayPlans->count() }} terjadwal hari ini</strong><small>{{ $todayCounts->get('ready', 0) }} siap tayang · {{ $todayCounts->get('published', 0) }} sudah tayang</small></span>
                <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
            <a class="team-surface summary-signal" href="{{ route('brands.index', [...$calendarParams, 'status' => 'late', 'view' => 'agenda']) }}" @if ($late) data-attention @endif>
                <x-studio-mark icon="i-timer" class="studio-mark-small" />
                <span><strong>{{ $late }} lewat jadwal tayang</strong><small>Belum dikonfirmasi lengkap · {{ $monthLabel }}</small></span>
                <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
            @if ($admin)
                <a class="team-surface summary-signal" href="{{ route('brands.index', ['tab' => 'space', 'tasks' => 'review']) }}">
                    <x-studio-mark icon="i-flow" class="studio-mark-small" />
                    <span><strong>{{ $teamReviewCount }} perlu ditinjau</strong><small>Penugasan dari semua periode</small></span>
                    <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                </a>
            @else
                <a class="team-surface summary-signal" href="{{ route('brands.index', ['tab' => 'space']) }}">
                    <x-studio-mark icon="i-cut" class="studio-mark-small" />
                    <span><strong>{{ $teamPersonal['active'] }} tugas perlu tindakan</strong><small>Buka tugas dan reminder di My Space</small></span>
                    <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                </a>
            @endif
        </div>

        @if ($admin) @include('team.overview-roster') @endif

        <div class="summary-board">
            @include('team.overview-agenda', ['items' => $studioTodayPlans->take(4), 'isToday' => true])
            @include('team.overview-agenda', ['items' => $next, 'isToday' => false])
        </div>
        <div class="summary-board">
            <section class="team-surface team-pipeline" aria-labelledby="team-pipeline-title">
                <div class="team-card-header"><div><h2 id="team-pipeline-title"><x-studio-mark icon="i-studio-chart" class="studio-mark-small" />Tahapan konten</h2><p>{{ $monthLabel }} · {{ $total }} konten</p></div></div>
                @php
                    $maxStage = max(1, $counts->max() ?? 0);
                @endphp
                <div class="team-pipeline-list">
                    @foreach (\App\Models\TeamWorkflow::LABELS as $key => $label)
                        @php
                            $count = $counts->get($key, 0);
                        @endphp
                        <a class="team-pipeline-row" data-stage="{{ $key }}" href="{{ route('brands.index', [...$calendarParams, 'status' => $key]) }}">
                            <span>{{ $label }}</span><strong>{{ $count }}</strong><i aria-hidden="true"><b style="--team-progress:{{ 100 * $count / $maxStage }}%"></b></i><svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </a>
                    @endforeach
                </div>
            </section>
            @if ($admin)
                @include('team.overview-activity')
            @else
                @include('team.overview-focus')
            @endif
        </div>
    @endif
</section>
