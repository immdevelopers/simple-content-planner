<article class="calendar-popup-content team-panel">
    <header><small>{{ $contentPlan->brand->name }} · {{ $contentPlan->type_label }}</small><h3>{{ $contentPlan->headline }}</h3><p>{{ $contentPlan->formatted_schedule }}{{ $contentPlan->posting_time ? ' WIB' : '' }}</p></header>
    <dl class="team-detail-list">
        <dt>Status</dt><dd>{{ \App\Models\TeamWorkflow::LABELS[$contentPlan->teamStage()] }}{{ $work?->revision_reason ? ' · Revisi' : '' }}</dd>
        @php($ownerField = $work?->responsibility())
        <dt>Penanggung jawab</dt><dd>{{ $ownerField ? ($members[$work->{$ownerField}] ?? 'Belum ditugaskan') : '—' }}</dd>
        <dt>Platform tayang</dt><dd>{{ count($work?->publications ?? []) }} dari {{ count(array_filter($contentPlan->platforms ?? [])) }}</dd>
    </dl>
    @php($currentUser = auth()->user())
    @if ($currentUser->can('view', $contentPlan))
        <a class="btn primary" href="{{ $contentPlan->teamUrl() }}">Buka tugas</a>
    @elseif ($work?->package && $currentUser->can('view', $work->package))
        <a class="btn primary" href="{{ $work->package->browserUrl() }}">Buka materi di Drive</a>
    @endif
</article>
