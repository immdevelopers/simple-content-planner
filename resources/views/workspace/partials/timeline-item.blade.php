@php
    $payload = [
        'id' => $plan->id,
        'workflow_version' => \App\Models\TeamWorkflow::enabled() ? ($plan->teamWorkflow?->version ?? 0) : null,
        'update_url' => route('contents.update', $plan),
        'posting_date' => $plan->posting_date->format('Y-m-d'),
        'posting_time' => $plan->posting_time ? substr($plan->posting_time, 0, 5) : '',
        'type' => $plan->type,
        'platforms' => array_merge(['instagram' => false, 'tiktok' => false], $plan->platforms ?? []),
        'headline' => $plan->headline,
        'detail_html' => $plan->detail_html,
        'note_html' => $plan->note_html,
        'document_link' => $plan->document_link,
        'images' => $plan->images->map(fn ($image) => ['id' => $image->id, 'name' => $image->original_name, 'url' => $image->displayUrl()])->values(),
    ];
    $platforms = array_merge(['instagram' => false, 'tiktok' => false], $plan->platforms ?? []);
    $stage = $team ? $plan->teamStage() : null;
    $typeIcon = ['reels' => 'i-reels', 'carousel' => 'i-carousel', 'single' => 'i-single-post', 'story' => 'i-story'][$plan->type] ?? 'i-note';
@endphp
<div class="content-row">
    <div class="date-col">
        <time class="date-text" datetime="{{ $plan->posting_date->toDateString() }}"><strong>{{ $plan->posting_date->format('d') }}</strong><small>{{ $plan->posting_date->locale('id')->translatedFormat('M') }}</small><span>{{ $plan->posting_date->locale('id')->translatedFormat('D') }}</span></time>
        <div class="dot" aria-hidden="true"></div>
        @unless ($loop->last)<div class="line" aria-hidden="true"></div>@endunless
    </div>
    <article class="content-card">
        <div class="content-card-top">
            <div class="headline">{{ $plan->headline }}</div>
            <div class="card-right">
                <div class="badges">
                    <span class="badge"><svg aria-hidden="true"><use href="#{{ $typeIcon }}"/></svg>{{ $contentTypeLabels[$plan->type] ?? $plan->type_label }}</span>
                    @if ($plan->posting_time)<span class="badge"><svg aria-hidden="true"><use href="#i-timer"/></svg>{{ substr($plan->posting_time, 0, 5) }} WIB</span>@endif
                </div>
                <div class="platform-box">
                    @if ($platforms['instagram']) <span class="platform-logo" title="Instagram"><svg><use href="#i-instagram"/></svg></span> @endif
                    @if ($platforms['tiktok']) <span class="platform-logo" title="TikTok"><svg><use href="#i-tiktok"/></svg></span> @endif
                </div>
                @if ($team)
                    <span class="team-status" data-stage="{{ $stage }}">{{ \App\Models\TeamWorkflow::LABELS[$stage] }}</span>
                @elseif (auth()->user()->can('toggleStatus', $plan))<form method="POST" action="{{ route('contents.toggle-made', $plan) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_made" value="{{ $plan->is_made ? '0' : '1' }}">
                    <button class="status-toggle {{ $plan->is_made ? 'active' : '' }}" type="submit">
                        <span class="icon"><svg><use href="#i-check"/></svg></span>Dibuat
                    </button>
                </form>@else<span class="badge {{ $plan->is_made ? 'done' : '' }}">{{ $plan->is_made ? 'Sudah dibuat' : 'Belum dibuat' }}</span>@endif
            </div>
        </div>
        @if ($plan->detail_html)<div class="detail rich-content">{!! $plan->detail_html !!}</div>@endif
        @if ($plan->note_html)<details class="workspace-note"><summary><svg aria-hidden="true"><use href="#i-note"/></svg>Catatan produksi<svg aria-hidden="true"><use href="#i-chevron-right"/></svg></summary><div class="note rich-content">{!! $plan->note_html !!}</div></details>@endif
        @if ($plan->images->isNotEmpty() || $plan->document_link)
            <div class="attach-list">
                @if ($plan->images->isNotEmpty()) <span class="attach-link"><span class="icon"><svg><use href="#i-paperclip"/></svg></span>{{ $plan->images->count() }} gambar</span> @endif
                @if ($plan->document_link) <a class="attach-link" href="{{ $plan->document_link }}" target="_blank" rel="noopener noreferrer">Link dokumen</a> @endif
            </div>
        @endif
        <div class="card-actions">
            @if ($team)<a class="btn workspace-task-link" href="{{ $plan->teamUrl() }}"><svg aria-hidden="true"><use href="#i-flow"/></svg>Lihat tugas</a>@endif
            <a class="btn preview-btn" href="{{ route('contents.preview', $plan) }}"><span class="icon"><svg><use href="#i-eye"/></svg></span>Preview</a>
            @can('update',$plan)<button class="btn" type="button" data-open-modal="content-modal" data-team-edit-id="{{ $plan->id }}" data-content="{{ json_encode($payload) }}">
                <span class="icon"><svg><use href="#i-edit"/></svg></span>Edit
            </button>@endcan
            @can('delete',$plan)<form method="POST" action="{{ route('contents.destroy', $plan) }}" data-confirm="Keluarkan jadwal dari kalender? Jadwal berproses atau terkait paket masuk arsip. Tugas dan pengingatnya berhenti, sementara riwayat, paket dan file tetap tersimpan. Jadwal tanpa riwayat atau paket akan dihapus.">
                @csrf @method('DELETE')
                <button class="btn danger" type="submit"><span class="icon"><svg><use href="#i-trash"/></svg></span>Hapus</button>
            </form>@endcan
        </div>
    </article>
</div>
