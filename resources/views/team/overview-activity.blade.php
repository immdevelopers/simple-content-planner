<section class="team-surface summary-activity" aria-labelledby="summary-activity-title">
    <div class="team-card-header">
        <div><h2 id="summary-activity-title"><x-studio-mark icon="i-flow" class="studio-mark-small" />Aktivitas terbaru</h2><p>Perubahan dari semua brand</p></div>
    </div>
    <ol class="summary-activity-list">
        @forelse ($teamActivity as $event)
            @php
                $time = \Illuminate\Support\Carbon::parse($event->created_at, config('app.timezone'))->timezone('Asia/Jakarta');
            @endphp
            <li>
                <a href="{{ route('team.show', $event->plan_id) }}">
                    <span><small>{{ \App\Models\TeamWorkflow::EVENT_LABELS[$event->action] ?? 'Tugas diperbarui' }} · {{ $event->name ?? 'Akun lama' }}</small><strong>{{ $event->headline }}</strong></span>
                    <time datetime="{{ $time->toIso8601String() }}">{{ $time->format('d/m H:i') }} WIB</time>
                </a>
            </li>
        @empty
            <li class="team-empty-copy">Belum ada aktivitas produksi tercatat.</li>
        @endforelse
    </ol>
</section>
