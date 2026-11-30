@php
    $total = $calendarStats['total'];
    $made = $calendarStats['made'];
    $remaining = $calendarStats['remaining'];
    $progress = $total ? (int) round($made / $total * 100) : 0;
    $maxWeek = max(1, $studioWeeks->max('count'));
    $period = $calendarMonth->format('Y-m');
    $periodLabel = $calendarMonth->locale('id')->translatedFormat('F Y');
    $todayPlans = $studioTodayPlans;
    $calendarUrl = route('brands.index', ['tab' => 'calendar', 'period' => $period]);
@endphp
<div class="studio-overview-layout">
    <section class="studio-bento studio-workflow-grid" aria-label="Workspace dan agenda">
    <article class="studio-widget studio-brand-widget">
        <div class="studio-widget-head"><h2>Brand workspace</h2><a class="studio-widget-action" href="{{ route('brands.index', ['tab' => 'brand']) }}" data-dashboard-open="brand" aria-label="Lihat semua brand"><span class="icon"><svg><use href="#i-open"/></svg></span></a></div>
        <div class="studio-brand-list">
            @forelse ($brands->take(3) as $brand)
                <a href="{{ route('brands.workspace', $brand) }}"><span class="studio-brand-initial">@if ($brand->logo_path)<img src="{{ $brand->logoUrl() }}" alt="" loading="lazy">@else{{ $brand->initials() }}@endif</span><span><strong>{{ $brand->name }}</strong><small>{{ $brand->content_plans_count }} konten total</small></span><span class="icon"><svg><use href="#i-open"/></svg></span></a>
            @empty
                <div class="studio-widget-empty"><p>Brand pertamamu<br>dimulai dari sini.</p><button class="btn" type="button" data-open-modal="brand-modal" data-new-brand>Tambah brand</button></div>
            @endforelse
        </div>
        @if ($brands->count() > 3)<a class="studio-subtle-link" href="{{ route('brands.index', ['tab' => 'brand']) }}" data-dashboard-open="brand">Lihat {{ $brands->count() }} brand</a>@endif
    </article>
    <article class="studio-widget studio-agenda-widget">
        <div class="studio-widget-head"><div><h2>Agenda konten</h2><p>{{ $periodLabel }} <span>·</span> Semua brand</p></div><a class="studio-widget-action" href="{{ $calendarUrl }}" data-dashboard-open="calendar" aria-label="Buka semua agenda"><span class="icon"><svg><use href="#i-open"/></svg></span></a></div>
        <div class="studio-agenda-list">
            @forelse ($studioPlans->take(3) as $plan)
                <a href="{{ $plan['preview_url'] }}" class="studio-agenda-row"><span class="studio-agenda-date"><strong>{{ (int) substr($plan['date'], 8, 2) }}</strong><small>{{ \Carbon\CarbonImmutable::parse($plan['date'])->locale('id')->translatedFormat('D') }}</small></span><span class="studio-agenda-row-content"><small>{{ $plan['brand'] }} <i>·</i> {{ $plan['time'] ? $plan['time'].' WIB' : 'Tanpa jam' }}</small><strong>{{ $plan['headline'] }}</strong></span><span class="studio-state {{ $plan['is_made'] ? 'is-ready' : '' }}">{{ $plan['is_made'] ? 'Sudah dibuat' : 'Belum dibuat' }}</span></a>
            @empty
                <div class="studio-widget-empty"><span class="icon"><svg><use href="#i-calendar"/></svg></span><p>Halaman baru untuk ide-ide baru.</p><a class="studio-subtle-link" href="{{ route('brands.index', ['tab' => 'brand']) }}" data-dashboard-open="brand">Mulai dari workspace brand</a></div>
            @endforelse
        </div>
        <a class="studio-agenda-bottom" href="{{ $calendarUrl }}" data-dashboard-open="calendar"><span>{{ $total }} konten pada periode ini</span><span>Buka kalender <span class="icon"><svg><use href="#i-open"/></svg></span></span></a>
    </article>
    <article class="studio-widget studio-today-widget">
        <div class="studio-widget-head"><h2>Hari ini</h2><span class="studio-day-pill">{{ $today->locale('id')->translatedFormat('d M') }}</span></div>
        @if ($todayPlans->isNotEmpty())
            <strong class="studio-today-count">{{ $todayPlans->count() }}<span>konten terjadwal</span></strong>
            @foreach ($todayPlans->take(2) as $plan)<a class="studio-today-item" href="{{ $plan['preview_url'] }}"><time>{{ $plan['time'] ?: '—' }}</time><span>{{ $plan['headline'] }}</span></a>@endforeach
        @else
            <div class="studio-today-empty"><h3>Ruang untuk<br>langkah berikutnya.</h3><p>Belum ada jadwal hari ini.<br>Waktunya menyiapkan ide baru.</p></div>
        @endif
        <a class="studio-today-link" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $today->format('Y-m'), 'date' => $today->toDateString()]) }}">Lihat hari ini<span class="icon"><svg><use href="#i-open"/></svg></span></a>
    </article>
    </section>
    <section class="studio-analytics" aria-labelledby="studio-analytics-title">
        <header class="studio-analytics-heading"><div><span class="dashboard-eyebrow">PERFORMA WORKSPACE</span><h2 id="studio-analytics-title">Analitik konten</h2></div><span class="studio-analytics-period">{{ $periodLabel }}</span></header>
        <div class="studio-bento studio-analytics-grid">
    <article class="studio-widget studio-rhythm">
        <div class="studio-widget-head"><div><h2>Ritme konten</h2><p>{{ $periodLabel }}</p></div><a class="studio-widget-action" href="{{ $calendarUrl }}" aria-label="Buka kalender ritme konten"><span class="icon"><svg><use href="#i-open"/></svg></span></a></div>
        <div class="studio-rhythm-total"><strong>{{ $total }}</strong><span>konten terjadwal</span></div>
        <div class="studio-chart" aria-label="Jumlah konten per pekan">
            @foreach ($studioWeeks as $week)
                <a class="studio-chart-column" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $period, 'date' => $calendarMonth->day($week['start'])->toDateString()]) }}" title="Tanggal {{ $week['start'] }}–{{ $week['end'] }}: {{ $week['count'] }} konten"><strong>{{ $week['count'] }}</strong><span class="studio-chart-bar {{ $loop->index === 1 ? 'is-accent' : '' }}" style="--bar-size:{{ $week['count'] ? max(14, round($week['count'] / $maxWeek * 100)) : 3 }}%"></span><small>{{ $week['start'] }}–{{ $week['end'] }}</small></a>
            @endforeach
        </div>
    </article>
    <article class="studio-widget studio-production">
        <div class="studio-widget-head"><h2>Progres produksi</h2><a class="studio-widget-action" href="{{ $calendarUrl }}" aria-label="Buka kalender progres produksi"><span class="icon"><svg><use href="#i-open"/></svg></span></a></div>
        <div class="studio-progress-ring" style="--progress:{{ $progress }}%" role="img" aria-label="{{ $progress }} persen konten sudah dibuat"><div><strong>{{ $progress }}<small>%</small></strong><span>Sudah dibuat</span></div></div>
        <p class="studio-production-caption"><strong>{{ $made }}</strong> dari {{ $total }} konten sudah dibuat.</p>
    </article>
    <article class="studio-widget studio-pending">
        <div class="studio-widget-head"><h2>Perlu dibuat</h2><span class="studio-pending-indicator" aria-hidden="true"></span></div>
        <strong class="studio-pending-number">{{ $remaining }}</strong><p>Ide yang menunggu<br>jadi karya.</p>
        <a href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $period, 'status' => 'pending', 'view' => 'agenda']) }}">Lihat konten<span class="icon"><svg><use href="#i-open"/></svg></span></a>
    </article>
        </div>
    </section>
</div>
