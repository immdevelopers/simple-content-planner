@php
    $period = $calendarMonth->format('Y-m');
    $selectedDate = $today->format('Y-m') === $period ? $today : $calendarMonth;
@endphp
<section class="overview-calendar" data-overview-calendar data-calendar-view="{{ request('view') === 'agenda' ? 'agenda' : 'month' }}" aria-labelledby="overview-title">
    <script type="application/json" data-overview-data>{!! json_encode(['plans' => $calendarPlans->values(), 'period' => $period, 'today' => $today->toDateString(), 'selected' => $selectedDate->toDateString(), 'next_plans' => $nextCalendarPlans->values(), 'holidays' => $calendarHolidays], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <div class="overview-heading">
        <div class="overview-title-group">
            <x-studio-mark icon="i-calendar" class="overview-calendar-icon" />
            <div><span class="dashboard-eyebrow">LINTAS BRAND</span><h2 id="overview-title">Kalender konten</h2></div>
        </div>
        <div class="overview-summary" aria-label="Ringkasan bulan terpilih" aria-live="polite">
            <span><strong data-overview-total>{{ $calendarStats['total'] }}</strong> konten</span>
            <span class="summary-made"><span class="summary-status-mark" aria-hidden="true">✓</span><strong data-overview-made>{{ $calendarStats['made'] }}</strong> {{ $team ? 'sudah tayang' : 'sudah dibuat' }}</span>
            <span><span class="summary-pending-mark" aria-hidden="true"></span><strong data-overview-remaining>{{ $calendarStats['remaining'] }}</strong> {{ $team ? 'belum tayang' : 'belum dibuat' }}</span>
        </div>
    </div>
    <div class="overview-toolbar">
        <div class="overview-month-navigation">
            <div class="overview-nav-pair">
                <a class="overview-icon-button" data-period-link href="{{ route('brands.index', ['period' => $calendarMonth->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya" @if ($period === '2000-01') aria-disabled="true" tabindex="-1" @endif><span class="icon"><svg><use href="#i-chevron-left"/></svg></span></a>
                <a class="overview-icon-button" data-period-link href="{{ route('brands.index', ['period' => $calendarMonth->addMonth()->format('Y-m')]) }}" aria-label="Bulan berikutnya" @if ($period === '2100-12') aria-disabled="true" tabindex="-1" @endif><span class="icon"><svg><use href="#i-chevron-right"/></svg></span></a>
            </div>
            <h3>{{ $calendarMonth->locale('id')->translatedFormat('F') }} <span>{{ $calendarMonth->year }}</span></h3>
            <a class="overview-today" data-period-link href="{{ route('brands.index', ['period' => $today->format('Y-m'), 'date' => $today->toDateString()]) }}">Hari ini</a>
            <label class="overview-period-picker" title="Pilih bulan"><span class="sr-only">Pilih bulan kalender</span><input type="month" min="2000-01" max="2100-12" value="{{ $period }}" data-overview-period aria-label="Pilih bulan kalender"></label>
        </div>
        <div class="overview-view-switch" role="group" aria-label="Tampilan kalender">
            <button type="button" class="is-active" data-overview-view="month" aria-pressed="true"><svg viewBox="0 0 20 20" aria-hidden="true"><rect x="3" y="3" width="14" height="14" rx="2"/><path d="M3 8h14M8 8v9m5-9v9"/></svg>Bulan</button>
            <button type="button" data-overview-view="agenda" aria-pressed="false"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M7 5h10M7 10h10M7 15h10M3 5h.1M3 10h.1M3 15h.1"/></svg>Agenda</button>
        </div>
    </div>
    <div class="overview-filters calendar-filter-bar">
        <div class="calendar-brand-filter">
            <button type="button" class="brand-picker-trigger" popovertarget="calendar-brand-picker" aria-controls="calendar-brand-picker" aria-expanded="false" data-brand-picker-trigger>
                <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M3 5h14M5 10h10M7 15h6"/></svg>
                <span data-brand-picker-label>Semua brand</span><span class="brand-picker-count" data-brand-picker-count>{{ $brands->count() }}</span>
                <svg class="brand-picker-chevron" viewBox="0 0 20 20" aria-hidden="true"><path d="m6 8 4 4 4-4"/></svg>
            </button>
            <div id="calendar-brand-picker" class="brand-picker" popover="auto" role="dialog" aria-label="Filter brand" data-brand-picker>
                <div class="brand-picker-heading"><strong>Tampilkan brand</strong><span>Pilih satu atau beberapa brand.</span></div>
                <label class="brand-picker-search"><svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg><input type="search" placeholder="Cari brand…" aria-label="Cari pilihan brand" data-brand-picker-search></label>
                <div class="brand-picker-options" role="group" aria-label="Pilihan brand">
                    <button type="button" class="brand-picker-option is-active" data-overview-brand="all" aria-pressed="true"><span class="brand-picker-all-icon" aria-hidden="true">◈</span><span class="brand-picker-option-name">Semua brand</span><span class="brand-picker-check" aria-hidden="true">✓</span></button>
                    @foreach ($brands->sortBy('id') as $brand)
                        <button type="button" class="brand-picker-option" data-overview-brand="{{ $brand->id }}" data-brand-name="{{ $brand->name }}" aria-pressed="false"><span class="overview-brand-avatar" aria-hidden="true">@if ($brand->logo_path)<img src="{{ $brand->logoUrl() }}" alt="" width="24" height="24" loading="lazy">@else{{ $brand->initials() }}@endif</span><span class="brand-picker-option-name">{{ $brand->name }}</span><span class="brand-picker-check" aria-hidden="true">✓</span></button>
                    @endforeach
                    <p class="brand-picker-empty" data-brand-picker-empty hidden>Brand tidak ditemukan.</p>
                </div>
                <div class="brand-picker-footer"><span data-brand-picker-summary aria-live="polite">Semua brand ditampilkan</span><button type="button" popovertarget="calendar-brand-picker" popovertargetaction="hide">Selesai</button></div>
            </div>
        </div>
        <div class="overview-filter-tools">
            <label class="overview-search"><svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg><input type="search" placeholder="Cari konten…" aria-label="Cari konten atau brand" data-overview-search></label>
            <label class="overview-status"><span class="sr-only">Filter status konten</span><select data-overview-status aria-label="Filter status konten"><option value="all">Semua status</option>@if ($team) <option value="late">Lewat jadwal tayang</option><option value="prep">Perlu disiapkan</option> @foreach (\App\Models\TeamWorkflow::LABELS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach @else <option value="pending">Belum dibuat</option><option value="made">Sudah dibuat</option> @endif</select></label>
            @if ($team) <label class="team-mine"><input type="checkbox" data-overview-mine> Tugas saya</label> @endif
        </div>
    </div>
    <div class="overview-body">
        <div class="overview-calendar-main">
            <div data-overview-month>
                <div class="overview-weekdays" aria-hidden="true">@foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday)<span>{{ $weekday }}</span>@endforeach</div>
                <div class="overview-grid" style="--calendar-weeks:{{ (int) ceil($calendarDays->count() / 7) }}" aria-label="Kalender {{ $calendarMonth->locale('id')->translatedFormat('F Y') }}">
                    @foreach ($calendarDays as $day)
                        @php($date = $day['date'])
                        @php($holidayName = $calendarHolidays[$date->toDateString()] ?? null)
                        <div class="overview-day {{ $date->isSunday() ? 'is-sunday' : '' }} {{ $holidayName ? 'is-holiday' : '' }} {{ $date->format('Y-m') !== $period ? 'is-outside' : '' }} {{ $date->isSameDay($today) ? 'is-today' : '' }} {{ $date->isSameDay($selectedDate) ? 'is-selected' : '' }}" data-overview-cell="{{ $date->toDateString() }}">
                            <button type="button" class="overview-day-select" data-overview-day="{{ $date->toDateString() }}" aria-label="{{ $date->locale('id')->translatedFormat('l, j F Y') }}{{ $holidayName ? ', libur nasional: '.$holidayName : '' }}" aria-pressed="{{ $date->isSameDay($selectedDate) ? 'true' : 'false' }}" tabindex="{{ $date->isSameDay($selectedDate) ? '0' : '-1' }}"><span>{{ $date->day }}</span><small data-day-count>{{ $day['plans']->count() ?: '' }}</small></button>
                            @if ($holidayName)<span class="overview-holiday-name" title="Libur nasional: {{ $holidayName }}">{{ $holidayName }}</span>@endif
                            <div class="overview-day-events" data-overview-events>
                                @foreach ($day['plans']->take(3) as $plan)
                                    @include('brands.partials.calendar-list-entry')
                                @endforeach
                                @if ($day['plans']->count() > 3)<button class="overview-more" type="button" data-overview-day="{{ $date->toDateString() }}">+{{ $day['plans']->count() - 3 }}<span class="sr-only"> konten lainnya</span></button>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="overview-agenda" data-overview-agenda data-studio-scroll hidden></div>
            <div class="overview-calendar-footer"><span><i class="overview-today-key"></i>Hari ini <span class="overview-footer-separator">·</span> WIB <span class="overview-marker-help">· Klik konten untuk detail, + untuk semua konten</span></span><span data-overview-result aria-live="polite">{{ $calendarStats['total'] }} konten bulan ini</span></div>
            <div class="calendar-holiday-key"><span><i></i>Minggu / libur nasional</span>@if ($holidaySource)<a href="{{ $holidaySource }}" target="_blank" rel="noopener noreferrer">Libur nasional {{ $calendarMonth->year }} · SKB 3 Menteri</a>@else<span>Data libur nasional {{ $calendarMonth->year }} belum tersedia.</span>@endif</div>
        </div>
        <aside class="overview-inspector" aria-label="Detail agenda">
            @include('brands.partials.next-month-calendar')
            <div class="overview-inspector-head"><span class="dashboard-eyebrow studio-agenda-label"><svg aria-hidden="true"><use href="#i-timer"/></svg>AGENDA HARIAN</span><span class="overview-live-label">WIB</span></div>
            <div data-overview-day-detail aria-live="polite"></div>
            <div class="overview-month-progress">
                <div class="overview-inspector-head"><h3>Progres bulan ini</h3><strong data-overview-progress-label>{{ $calendarStats['total'] ? round($calendarStats['made'] / $calendarStats['total'] * 100) : 0 }}%</strong></div>
                <div class="overview-progress-track"><span data-overview-progress style="width:{{ $calendarStats['total'] ? round($calendarStats['made'] / $calendarStats['total'] * 100) : 0 }}%"></span></div>
                <p><span data-overview-progress-copy>{{ $calendarStats['made'] }} dari {{ $calendarStats['total'] }} konten</span> {{ $team ? 'sudah tayang.' : 'sudah dibuat.' }}</p>
            </div>
            <div class="overview-month-schedule"><h3>Jadwal bulan ini</h3><div data-overview-month-schedule></div></div>
        </aside>
    </div>
    <noscript><p class="overview-no-script">Aktifkan JavaScript untuk menggunakan filter, pilihan tanggal, dan tampilan agenda. Klik konten di kalender untuk membuka detail.</p></noscript>
</section>
