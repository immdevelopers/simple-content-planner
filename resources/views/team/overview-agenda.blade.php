<section class="team-surface team-agenda-surface summary-agenda" aria-labelledby="{{ $isToday ? 'summary-today-title' : 'team-agenda-title' }}">
    <div class="team-card-header">
        <div>
            <h2 id="{{ $isToday ? 'summary-today-title' : 'team-agenda-title' }}"><x-studio-mark :icon="$isToday ? 'i-calendar' : 'i-timer'" class="studio-mark-small" />{{ $isToday ? 'Agenda hari ini' : 'Jadwal yang perlu perhatian' }}</h2>
            <p>{{ $isToday ? $today->locale('id')->translatedFormat('d F Y').' · '.$studioTodayPlans->count().' konten' : 'Jadwal terdekat yang masih perlu disiapkan · '.$monthLabel }}</p>
        </div>
        <a class="team-text-link" href="{{ route('brands.index', $isToday ? $todayParams : [...$calendarParams, 'view' => 'agenda', 'status' => $prepStatus]) }}">{{ $isToday ? 'Kalender hari ini' : 'Lihat agenda terkait' }} <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
    </div>
    <div class="team-agenda-list">
        @php
            $groups = $isToday ? collect([
                'Jam tayang sudah lewat' => $items->where('elapsed', true),
                'Jadwal berikutnya' => $items->where('elapsed', false),
            ])->filter(fn ($group) => $group->isNotEmpty()) : collect(['' => $items])->filter(fn ($group) => $group->isNotEmpty());
        @endphp
        @forelse ($groups as $label => $group)
            @if ($groups->count() > 1)<p class="team-muted">{{ $label }}</p>@endif
        @foreach ($isToday ? $group->take($groups->count() > 1 ? 2 : 4) : $group as $plan)
            @php
                $stage = $planStage($plan);
            @endphp
            <a class="team-agenda-item" href="{{ $plan['preview_url'] }}" data-content-popup data-detail-url="{{ $plan['detail_url'] }}">
                @if ($isToday)
                    <span class="team-agenda-date"><strong>{{ $plan['time'] ?: '—' }}</strong><small>{{ $plan['time'] ? 'WIB' : 'Tanpa jam' }}</small></span>
                @else
                    @php
                        $agendaDate = \Illuminate\Support\Carbon::parse($plan['date'], 'Asia/Jakarta');
                    @endphp
                    <span class="team-agenda-date"><strong>{{ $agendaDate->format('d') }}</strong><small>{{ $agendaDate->locale('id')->translatedFormat('M') }}</small></span>
                @endif
                <span class="team-agenda-info"><strong>{{ $plan['headline'] }}</strong><small>{{ $plan['brand'] }}{{ !$isToday && $plan['time'] ? ' · '.$plan['time'].' WIB' : '' }}</small></span>
                <span class="team-status" data-stage="{{ $stage }}">{{ $plan['stage_label'] ?? $stages[$stage] }}</span>
                <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
        @endforeach
        @empty
            <p class="team-empty-copy">{{ $isToday ? 'Belum ada konten terjadwal hari ini.' : 'Tidak ada jadwal mendatang yang perlu disiapkan di bulan ini.' }}</p>
        @endforelse
    </div>
</section>
