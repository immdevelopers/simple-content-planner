@php
    $snippet = \Illuminate\Support\Str::limit(strip_tags($plan->detail_html ?: $plan->note_html ?: ''), 130);
    $stage = $team ? $plan->teamStage() : null;
    $typeIcon = ['reels' => 'i-reels', 'carousel' => 'i-carousel', 'single' => 'i-single-post', 'story' => 'i-story'][$plan->type] ?? 'i-note';
    $cover = $plan->images->first();
@endphp
<article class="feed-item workspace-storyboard">
    <a class="workspace-feed-art" href="{{ route('contents.preview', $plan) }}" aria-label="Preview {{ $plan->headline }}">
        @if ($cover)
            <img src="{{ $cover->displayUrl() }}" alt="" width="400" height="220" loading="lazy" decoding="async">
        @else
            @include('team.space-shot', ['format' => $plan->type, 'formatIcon' => $typeIcon])
        @endif
        <time datetime="{{ $plan->posting_date->toDateString() }}">{{ $plan->posting_date->locale('id')->translatedFormat('d M') }}</time>
        <span aria-hidden="true"><svg><use href="#i-eye"/></svg></span>
    </a>
    <div class="feed-info">
        <div class="feed-bottom">
            <span class="badge"><svg aria-hidden="true"><use href="#{{ $typeIcon }}"/></svg>{{ $contentTypeLabels[$plan->type] ?? $plan->type_label }}</span>
            @if ($team)
                <span class="team-status" data-stage="{{ $stage }}">{{ \App\Models\TeamWorkflow::LABELS[$stage] }}</span>
            @elseif (auth()->user()->can('toggleStatus', $plan))
                <form method="POST" action="{{ route('contents.toggle-made', $plan) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_made" value="{{ $plan->is_made ? '0' : '1' }}">
                    <button class="feed-check-toggle {{ $plan->is_made ? 'active' : '' }}" type="submit" aria-label="Ubah status dibuat"><svg aria-hidden="true"><use href="#i-check"/></svg></button>
                </form>
            @else
                <span class="badge {{ $plan->is_made ? 'done' : '' }}">{{ $plan->is_made ? 'Sudah dibuat' : 'Belum dibuat' }}</span>
            @endif
        </div>
        <div class="feed-title">{{ $plan->headline }}</div>
        <div class="feed-snippet">{{ $snippet ?: 'Belum ada detail' }}</div>
        <div class="workspace-feed-actions">
            @if ($team)<a class="btn workspace-task-link" href="{{ $plan->teamUrl() }}"><svg aria-hidden="true"><use href="#i-flow"/></svg>Lihat tugas</a>@endif
            <a class="btn" href="{{ route('contents.preview', $plan) }}">Preview <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
        </div>
    </div>
</article>
