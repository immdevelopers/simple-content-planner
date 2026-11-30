@if ($canShowNextMonth)
<section class="next-month-calendar" aria-labelledby="next-month-title">
    <div class="next-month-heading"><div><span class="dashboard-eyebrow">BULAN BERIKUTNYA</span><h3 id="next-month-title">{{ $nextCalendarMonth->locale('id')->translatedFormat('F Y') }}</h3></div><a data-period-link href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $nextCalendarMonth->format('Y-m')]) }}" aria-label="Buka kalender {{ $nextCalendarMonth->locale('id')->translatedFormat('F Y') }}"><span class="icon"><svg><use href="#i-open"/></svg></span></a></div>
    <div class="next-month-grid">
        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday)<span class="next-month-weekday {{ $loop->last ? 'is-sunday' : '' }}" aria-hidden="true">{{ $weekday }}</span>@endforeach
        @foreach ($nextCalendarDays as $miniDate)
            @php($holidayName = $calendarHolidays[$miniDate->toDateString()] ?? null)
            @if ($miniDate->month === $nextCalendarMonth->month)
                <a class="next-month-day {{ $miniDate->isSunday() ? 'is-sunday' : '' }} {{ $holidayName ? 'is-holiday' : '' }} {{ $miniDate->isSameDay($today) ? 'is-today' : '' }}" data-next-date="{{ $miniDate->toDateString() }}" data-date-label="{{ $miniDate->locale('id')->translatedFormat('l, j F Y') }}{{ $holidayName ? ', '.$holidayName : '' }}" data-period-link href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $nextCalendarMonth->format('Y-m'), 'date' => $miniDate->toDateString()]) }}" aria-label="{{ $miniDate->locale('id')->translatedFormat('l, j F Y') }}{{ $holidayName ? ', '.$holidayName : '' }}" title="{{ $holidayName ?: $miniDate->locale('id')->translatedFormat('j F Y') }}"><span>{{ $miniDate->day }}</span><small data-next-count hidden></small></a>
            @else
                <span class="next-month-outside" aria-hidden="true">{{ $miniDate->day }}</span>
            @endif
        @endforeach
    </div>
    <p><strong data-next-total>{{ $nextCalendarPlans->count() }}</strong> konten terjadwal <span>· Mengikuti filter aktif</span></p>
    @unless (config('calendar_holidays.sources.'.$nextCalendarMonth->year))<p>Data libur nasional {{ $nextCalendarMonth->year }} belum tersedia.</p>@endunless
</section>
@endif
