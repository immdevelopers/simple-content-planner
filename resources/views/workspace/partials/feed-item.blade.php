@php
    $snippet = \Illuminate\Support\Str::limit(strip_tags($plan->detail_html ?: $plan->note_html ?: ''), 130);
@endphp
<article class="feed-item">
    <div class="feed-top-actions">
        @php
            $typeIcon = match ($plan->type) {
                'single' => 'single-post',
                'carousel', 'reels', 'story' => $plan->type,
                default => 'note',
            };
        @endphp
        <span class="feed-type-icon"><svg><use href="#i-{{ $typeIcon }}"/></svg></span>
        @can('toggleStatus',$plan)<form method="POST" action="{{ route('contents.toggle-made', $plan) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="is_made" value="{{ $plan->is_made ? '0' : '1' }}">
            <button class="feed-check-toggle {{ $plan->is_made ? 'active' : '' }}" type="submit" aria-label="Ubah status dibuat">
                <svg><use href="#i-check"/></svg>
            </button>
        </form>@else<span class="badge {{ $plan->is_made ? 'done' : '' }}">{{ $plan->is_made ? 'Sudah dibuat' : 'Belum dibuat' }}</span>@endcan
    </div>
    <a class="feed-eye" href="{{ route('contents.preview', $plan) }}" aria-label="Preview {{ $plan->headline }}">
        <span class="feed-preview-button">
            <svg aria-hidden="true"><use href="#i-eye"/></svg>
            <span>Preview</span>
        </span>
    </a>
    <div class="feed-info">
        <div class="feed-title">{{ $plan->headline }}</div>
        <div class="feed-date">{{ $plan->posting_date->format('d/m') }}</div>
        <div class="feed-snippet">{{ $snippet ?: 'Belum ada detail' }}</div>
        <div class="feed-bottom">
            <span class="badge">{{ $contentTypeLabels[$plan->type] ?? $plan->type_label }}</span>
            <span class="badge">{{ $plan->posting_date->format('d/m') }}</span>
            @if ($plan->is_made)<span class="badge done"><span class="icon"><svg><use href="#i-check"/></svg></span>Dibuat</span>@endif
        </div>
    </div>
</article>
