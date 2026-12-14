@php
    $activeUrl = route('brands.index', array_replace($spaceParams, ['tasks' => 'active'])).'#team-inbox-title';
    $date = $teamDaily['date'];
    $formats = ['reels' => 'i-reels', 'carousel' => 'i-carousel', 'single' => 'i-single-post', 'story' => 'i-story'];
    $deadlineCounts = $teamDaily['deadline_counts'];
    $groups = [
        'today' => ['Tugas hari ini', $teamDaily['today'], 2],
        'upcoming' => ['Reminder tenggat', $teamDaily['upcoming'], 3],
    ];
@endphp
<div class="team-daily">
    @foreach ($groups as $key => [$title, $entries, $limit])
        @php
            $isToday = $key === 'today';
        @endphp
        <section class="team-surface team-daily-{{ $key }}" aria-labelledby="team-daily-{{ $key }}">
            <header class="team-daily-head">
                <div class="team-daily-heading">
                    @if ($isToday)
                        <time class="team-day-ticket" datetime="{{ $date->toDateString() }}"><strong>{{ $date->format('d') }}</strong><small>{{ $date->locale('id')->translatedFormat('M') }}</small></time>
                    @else
                        <span class="team-daily-symbol" aria-hidden="true"><svg><use href="#i-timer"/></svg></span>
                    @endif
                    <div>
                        <h2 id="team-daily-{{ $key }}">{{ $title }}</h2>
                        <p>{{ $isToday ? $date->locale('id')->translatedFormat('l, d F Y').' · WIB' : '7 hari ke depan · WIB' }}</p>
                    </div>
                </div>
                @if ($isToday && $teamDaily['late_count'])
                    <span class="team-daily-badge" data-late>{{ $teamDaily['late_count'] }} terlambat</span>
                @elseif ($entries->isNotEmpty())
                    <span class="team-daily-badge">{{ $isToday ? $teamDaily['today_pages']->total() : $teamDaily['upcoming_count'] }} tugas</span>
                @endif
            </header>

            @if (!$isToday)
                <ol class="team-reminder-strip" aria-label="Tenggat per hari">
                    @foreach (range(1, 7) as $offset)
                        @php
                            $day = $date->addDays($offset);
                            $count = $deadlineCounts->get($day->toDateString(), 0);
                        @endphp
                        <li @if ($count) data-has-deadline @endif>
                            <time datetime="{{ $day->toDateString() }}">
                                <span class="sr-only">{{ $day->locale('id')->translatedFormat('l, d F') }}, {{ $count }} tenggat</span>
                                <span aria-hidden="true">{{ $day->locale('id')->translatedFormat('D') }}</span>
                                <strong aria-hidden="true">{{ $day->format('d') }}</strong>
                            </time>
                            <span class="team-reminder-count" aria-hidden="true">{{ $count ?: '' }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($entries->isEmpty())
                <div @class(['team-daily-empty', 'team-daily-empty-scene' => $isToday])>
                    <div class="team-daily-empty-copy">
                        <span class="team-icon-tile" aria-hidden="true"><svg><use href="#{{ $isToday ? 'i-frame-check' : 'i-timer' }}"/></svg></span>
                        <div>
                            <strong>{{ $isToday ? 'Agenda hari ini kosong' : 'Belum ada tenggat dekat' }}</strong>
                            <p>{{ $isToday ? 'Cek reminder untuk menyiapkan pekerjaan berikutnya.' : 'Tenggat dalam 7 hari akan muncul di sini.' }}</p>
                        </div>
                    </div>
                    @if ($isToday) @include('team.space-shot', ['format' => 'reels', 'formatIcon' => 'i-play']) @endif
                </div>
            @else
                <div class="team-daily-list">
                    @foreach ($entries->take($limit) as $entry)
                        @include('team.space-daily-task', ['featured' => $isToday && $loop->first])
                    @endforeach
                </div>
                @if ($entries->count() > $limit)
                    <details class="team-daily-more">
                        <summary>Lihat {{ $entries->count() - $limit }} tugas lainnya</summary>
                        <div class="team-daily-list">
                            @foreach ($entries->skip($limit) as $entry)
                                @include('team.space-daily-task', ['featured' => false])
                            @endforeach
                        </div>
                    </details>
                @endif
            @endif
            @if ($isToday)
                {{ $teamDaily['today_pages']->links() }}
                <a class="team-text-link team-daily-all" href="{{ $activeUrl }}">Semua tugas aktif <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
            @elseif ($teamDaily['upcoming_count'] > $entries->count())
                <a class="team-text-link team-daily-all" href="{{ $activeUrl }}">Lihat seluruh tugas aktif</a>
            @endif
        </section>
    @endforeach
</div>
