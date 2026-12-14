@php
    $focusUrl = $teamFocus?->actionUrl($viewer);
    $due = $teamFocus?->dueAt()?->copy()->timezone('Asia/Jakarta');
@endphp
<section class="team-surface team-focus" aria-labelledby="team-focus-title">
    <div class="team-card-header">
        <h2 id="team-focus-title"><x-studio-mark icon="i-cut" class="studio-mark-small" />Tugas saya</h2>
        <a class="team-text-link" href="{{ route('brands.index', ['tab' => 'space']) }}">My Space <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
    </div>
    @if ($focusUrl)
        <div class="team-focus-info">
            <small>{{ $teamFocus->plan->brand->name }} · {{ $teamFocus->plan->type_label }}</small>
            <strong>{{ $teamFocus->plan->headline }}</strong>
            <p>{{ \App\Models\TeamWorkflow::LABELS[$teamFocus->stage] }} @if ($due) · <span @class(['team-late' => $due->lte(now())])>{{ $due->lte(now()) ? 'Terlambat' : 'Tenggat' }} {{ $due->format('d/m H:i') }} WIB</span>@endif</p>
        </div>
        <div class="team-focus-foot"><a class="btn primary" href="{{ $focusUrl }}">{{ $teamFocus->actionLabel() }}<svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a><small>{{ $teamPersonal['active'] }} perlu tindakan</small></div>
    @else
        <div class="team-focus-info"><strong>Belum ada tugas aktif</strong><p>Tugas baru akan muncul setelah konten ditugaskan kepadamu.</p></div>
        <div class="team-focus-foot"><a class="btn" href="{{ route('brands.index', ['tab' => 'space']) }}">Buka My Space <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a></div>
    @endif
</section>
