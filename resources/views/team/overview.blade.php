@php
    $personal = $team && request('summary') === 'mine';
    $viewer = auth()->user();
    $admin = $viewer->isSuperAdmin();
    $period = $calendarMonth->format('Y-m');
    $stages = $team ? \App\Models\TeamWorkflow::LABELS : ['pending' => 'Belum dibuat', 'made' => 'Sudah dibuat'];
    $planStage = fn (array $plan) => $plan['stage'] ?? ($plan['is_made'] ? 'made' : 'pending');
    $counts = $studioPlans->countBy($planStage);
    $total = $studioPlans->count();
    $completeStatus = $team ? 'published' : 'made';
    $completeLabel = mb_strtolower($stages[$completeStatus]);
    $prepStatus = $team ? 'prep' : 'pending';
    $completed = $counts->get($completeStatus, 0);
    $percent = $total ? round(100 * $completed / $total) : 0;
    $monthLabel = $calendarMonth->locale('id')->translatedFormat('F Y');
    $calendarParams = ['tab' => 'calendar', 'period' => $period];
    $todayParams = ['tab' => 'calendar', 'period' => $today->format('Y-m'), 'date' => $today->toDateString()];
    $open = $studioPlans->reject(fn (array $plan) => in_array($planStage($plan), ['ready', $completeStatus], true));
    $next = $open->where('date', '>=', $today->toDateString())->take(5);
    $late = $studioPlans->where('is_late', true)->count();
    $todayCounts = $studioTodayPlans->countBy($planStage);
@endphp
<section class="team-workbench team-overview summary-workbench" aria-labelledby="team-overview-title" data-studio-scroll>
    <header class="team-mast team-page-heading">
        <div>
            <p class="team-overline"><svg aria-hidden="true"><use href="#i-calendar"/></svg>{{ $today->locale('id')->translatedFormat('l, d F Y') }}</p>
            <h1 id="team-overview-title">Halo, <strong>{{ $viewer->name }}.</strong></h1>
        </div>
        <div class="team-mast-controls">
            @if ($team)<nav class="team-segment" aria-label="Cakupan ringkasan">
                <a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $period]) }}" @if (!$personal) aria-current="page" @endif>Tim</a>
                <a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $period, 'summary' => 'mine']) }}" @if ($personal) aria-current="page" @endif>Saya</a>
            </nav>@endif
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
                <span><strong>{{ $studioTodayPlans->count() }} terjadwal hari ini</strong><small>@if ($team){{ $todayCounts->get('ready', 0) }} siap tayang · @endif{{ $todayCounts->get($completeStatus, 0) }} {{ $completeLabel }}</small></span>
                <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
            <a class="team-surface summary-signal" href="{{ route('brands.index', [...$calendarParams, 'status' => $team ? 'late' : $prepStatus, 'view' => 'agenda']) }}" @if ($late) data-attention @endif>
                <x-studio-mark icon="i-timer" class="studio-mark-small" />
                <span><strong>{{ $team ? $late.' lewat jadwal tayang' : $open->count().' belum dibuat' }}</strong><small>{{ $team ? 'Belum dikonfirmasi lengkap · ' : 'Antrean produksi · ' }}{{ $monthLabel }}</small></span>
                <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
            @if (!$team)
                <a class="team-surface summary-signal" href="{{ route('brands.index', ['tab' => 'brand']) }}">
                    <x-studio-mark icon="i-studio-brand" class="studio-mark-small" />
                    <span><strong>{{ $brands->count() }} brand</strong><small>Buka workspace brand</small></span>
                    <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                </a>
            @elseif ($admin)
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
                    @foreach ($stages as $key => $label)
                        @php
                            $count = $counts->get($key, 0);
                        @endphp
                        <a class="team-pipeline-row" data-stage="{{ $key }}" href="{{ route('brands.index', [...$calendarParams, 'status' => $key]) }}">
                            <span>{{ $label }}</span><strong>{{ $count }}</strong><i aria-hidden="true"><b style="--team-progress:{{ 100 * $count / $maxStage }}%"></b></i><svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </a>
                    @endforeach
                </div>
            </section>
            @if (!$team)
                <section class="team-surface team-pipeline" aria-labelledby="summary-brand-title">
                    <div class="team-card-header">
                        <h2 id="summary-brand-title"><x-studio-mark icon="i-studio-brand" class="studio-mark-small" />Brand workspace</h2>
                        <a class="team-text-link" href="{{ route('brands.index', ['tab' => 'brand']) }}">Lihat semua brand <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
                    </div>
                    @forelse ($brands->take(3) as $brand)
                        <a class="summary-person" href="{{ route('brands.workspace', $brand) }}">
                            <span class="studio-brand-initial">@if ($brand->logo_path)<img src="{{ $brand->logoUrl() }}" alt="" loading="lazy">@else{{ $brand->initials() }}@endif</span>
                            <span class="summary-person-info"><strong>{{ $brand->name }}</strong><small>{{ $brand->content_plans_count }} konten total</small></span>
                            <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </a>
                    @empty
                        <p class="team-empty-copy">Belum ada brand di workspace ini.</p>
                    @endforelse
                </section>
            @elseif ($admin)
                @include('team.overview-activity')
            @else
                @include('team.overview-focus')
            @endif
        </div>
    @endif
</section>
