@php
    $task = $entry['task'];
    $plan = $task->plan;
    $time = $entry['time'];
    $target = $task->actionUrl($viewer);
    $formatIcon = $formats[$plan->type] ?? 'i-note';
    $stateLabel = $task->revision_reason ? ($task->stage === 'brief' ? 'Revisi brief' : 'Revisi materi') : \App\Models\TeamWorkflow::LABELS[$task->stage];
@endphp
<article @class(['team-daily-task', 'team-daily-first' => $featured]) data-content-format="{{ $plan->type }}">
    @if ($featured)
        @include('team.space-shot', ['format' => $plan->type, 'formatIcon' => $formatIcon])
    @elseif (!$isToday)
        <time class="team-deadline-date" datetime="{{ $time->toIso8601String() }}"><strong>{{ $time->format('d') }}</strong><small>{{ $time->locale('id')->translatedFormat('M') }}</small></time>
    @endif
    <div class="team-daily-identity">
        @if (!$featured)<span class="team-daily-format" aria-hidden="true"><svg><use href="#{{ $formatIcon }}"/></svg></span>@endif
        <div>
            @if ($featured)<p class="team-daily-priority"><svg aria-hidden="true"><use href="#i-cut"/></svg>Kerjakan dulu</p>@endif
            <h3>{{ $plan->headline }}</h3>
            <p>{{ $plan->brand->name }} · {{ $plan->type_label }}</p>
        </div>
    </div>
    <div class="team-daily-meta">
        <span class="team-status" data-stage="{{ $task->stage }}">{{ $stateLabel }}</span>
        @if ($entry['is_deadline'] || $plan->posting_time)
            <time datetime="{{ $time->toIso8601String() }}" @if ($entry['late']) data-late @endif>
                {{ $entry['late'] ? 'Terlambat · ' : ($entry['is_deadline'] ? 'Tenggat · ' : 'Tayang · ') }}{{ !$isToday || $time->isSameDay($date) ? $time->format('H:i') : $time->locale('id')->translatedFormat('d M · H:i') }}
            </time>
        @else
            <span>Jadwal tayang hari ini · Jam belum diatur</span>
        @endif
    </div>
    @if ($target)
        <a class="btn {{ $featured ? 'primary' : '' }}" href="{{ $target }}">{{ $task->actionLabel() }} <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
    @endif
</article>
