@php
    $weekMax = max(1, $studioWeeks->max('count'));
    $queueStatus = $team ? 'ready' : $prepStatus;
@endphp
<section class="summary-reel" aria-labelledby="summary-reel-title">
    <header class="summary-reel-header">
        <div class="studio-page-identity">
            <x-studio-mark icon="i-reels" />
            <h2 id="summary-reel-title">{{ $team ? 'Ritme tayang' : 'Ritme konten' }}</h2>
        </div>
        <nav class="team-period-nav" aria-label="Bulan ringkasan">
            @if ($period > '2000-01')<a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $calendarMonth->subMonth()->format('Y-m')]) }}" aria-label="Ringkasan bulan sebelumnya"><svg aria-hidden="true"><use href="#i-chevron-left"/></svg></a>@endif
            <span>{{ $monthLabel }}</span>
            @if ($period < '2100-12')<a href="{{ route('brands.index', ['tab' => 'overview', 'period' => $calendarMonth->addMonth()->format('Y-m')]) }}" aria-label="Ringkasan bulan berikutnya"><svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>@endif
        </nav>
    </header>
    <div class="summary-reel-body">
        <div class="summary-reel-metrics">
            <div class="summary-reel-total"><strong>{{ $total }}</strong><span>konten terjadwal</span></div>
            <div class="studio-progress-dial" style="--studio-value:{{ $percent }}%" role="progressbar" aria-label="Konten {{ $completeLabel }} bulan ini" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-valuetext="{{ $completed }} dari {{ $total }} konten {{ $completeLabel }}"><span>{{ $percent }}%</span></div>
            <a class="summary-reel-stat" href="{{ route('brands.index', [...$calendarParams, 'status' => $queueStatus]) }}"><i aria-hidden="true"></i>{{ $counts->get($queueStatus, 0) }} {{ mb_strtolower($stages[$queueStatus]) }}</a>
            <a class="summary-reel-stat" href="{{ route('brands.index', [...$calendarParams, 'status' => $completeStatus]) }}"><i aria-hidden="true"></i>{{ $completed }} {{ $completeLabel }}</a>
        </div>
        <div class="summary-reel-chart">
            <div class="summary-chart-heading"><h3>Jadwal per pekan</h3><a href="{{ route('brands.index', $calendarParams) }}">Buka kalender <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a></div>
            <div class="summary-filmstrip" style="--summary-weeks:{{ $studioWeeks->count() }}">
                @foreach ($studioWeeks as $week)
                    @php
                        $start = $calendarMonth->setDay($week['start']);
                        $end = $calendarMonth->setDay($week['end']);
                    @endphp
                    <a href="{{ route('brands.index', [...$calendarParams, 'date' => $start->toDateString()]) }}" class="summary-film-frame" style="--frame-index:{{ $loop->index }};--week-load:{{ $week['count'] / $weekMax }};--week-done:{{ $week['count'] ? $week['completed'] / $week['count'] : 0 }}" aria-label="{{ $week['start'] }} sampai {{ $end->locale('id')->translatedFormat('j F') }}, {{ $week['count'] }} konten terjadwal, {{ $week['completed'] }} {{ $completeLabel }}. Buka tanggal {{ $week['start'] }}">
                        <strong aria-hidden="true">{{ $week['count'] }}</strong>
                        <span class="summary-film-bar" aria-hidden="true"><i></i></span>
                        <small aria-hidden="true">{{ $week['start'] }}–{{ $week['end'] }}</small>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</section>
