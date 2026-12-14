@php
    $viewer = auth()->user();
    $modes = ['active' => 'Perlu tindakan', 'waiting' => 'Menunggu', 'done' => 'Selesai'] + ($viewer->isSuperAdmin() ? ['review' => 'Perlu ditinjau'] : []);
    $spaceParams = ['tab' => 'space', 'person' => $teamPerson->id, 'tasks' => $teamMode];
    $page = $teamReview ?? $teamTasks;
    $modeIcons = ['active' => 'i-cut', 'waiting' => 'i-timer', 'done' => 'i-frame-check'];
    $filtered = $teamSearch !== '' || ($teamReview && ($reviewBrand || $reviewMonth || $reviewReason));
@endphp
<section class="team-workbench team-space" aria-labelledby="my-space-title" data-studio-scroll>
    <header class="team-mast team-page-heading team-space-heading">
        <div class="team-space-person">
            <span class="team-space-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($teamPerson->name, 0, 1)) }}</span>
            <div><h1 id="my-space-title">My Space</h1><p class="team-mast-sub">{{ $teamPerson->name }} · {{ $teamPerson->roleLabel() }}@if (!$teamPerson->is_active) · Nonaktif @endif</p></div>
        </div>
        @if ($teamPersonnel->isNotEmpty())
            <form method="GET" action="{{ route('brands.index') }}" class="team-person-filter">
                <input type="hidden" name="tab" value="space"><input type="hidden" name="tasks" value="{{ $teamMode }}">
                <label>Personel<select name="person">@foreach ($teamPersonnel as $person)<option value="{{ $person->id }}" @selected($person->id === $teamPerson->id)>{{ $person->name }}{{ $person->is_active ? ' · '.$person->roleLabel() : ' · nonaktif' }}</option>@endforeach</select></label>
                <button class="btn" type="submit">Tampilkan</button>
            </form>
        @endif
    </header>
    @if ($teamDaily)
        @include('team.space-daily')
    @endif
    <nav class="team-personal-metrics team-space-metrics" aria-label="Status tugas">
        @foreach (array_slice($modes, 0, 3) as $key => $label)
            <a href="{{ route('brands.index', array_replace($spaceParams, ['tasks' => $key])) }}" data-task-mode="{{ $key }}" @if ($teamMode === $key) aria-current="page" @endif>
                <i aria-hidden="true"><svg><use href="#{{ $modeIcons[$key] }}"/></svg></i>
                <span>{{ $label }}</span><strong>{{ $teamPersonCounts[$key] }}</strong>
            </a>
        @endforeach
    </nav>

    <section class="team-surface team-task-inbox team-space-inbox" aria-labelledby="team-inbox-title">
        <div class="team-inbox-head">
            <div><h2 id="team-inbox-title">{{ $modes[$teamMode] }}</h2><p>{{ $page->total() }} {{ $teamMode === 'review' ? 'konten' : 'tugas' }} @if ($filtered) ditemukan @endif</p></div>
            <form method="GET" action="{{ route('brands.index') }}" class="team-search {{ $teamReview ? 'team-review-search' : '' }}" role="search">
                @foreach ($spaceParams as $key => $value) <input type="hidden" name="{{ $key }}" value="{{ $value }}"> @endforeach
                <label><svg aria-hidden="true"><use href="#i-search"/></svg><span class="sr-only">Cari tugas</span><input type="search" name="task_q" value="{{ $teamSearch }}" maxlength="100" placeholder="Cari judul atau brand"></label>
                @if ($teamReview)
                    <label><span class="sr-only">Brand</span><select name="review_brand"><option value="">Semua brand</option>@foreach ($brands->sortBy('name') as $brand)<option value="{{ $brand->id }}" @selected($reviewBrand === $brand->id)>{{ $brand->name }}</option>@endforeach</select></label>
                    <label><span class="sr-only">Periode peninjauan</span><input type="month" name="review_month" value="{{ $reviewMonth?->format('Y-m') }}" min="2000-01" max="2100-12"></label>
                    <label><span class="sr-only">Alasan peninjauan</span><select name="review_reason"><option value="">Semua alasan</option>@foreach (\App\Services\TeamDashboard::REVIEW_REASONS as $reason => $label)<option value="{{ $reason }}" @selected($reviewReason === $reason)>{{ $label }}</option>@endforeach</select></label>
                @endif
                <button class="btn" type="submit">{{ $teamReview ? 'Terapkan' : 'Cari' }}</button>
                @if ($filtered)<a class="team-text-link" href="{{ route('brands.index', $spaceParams) }}">Reset</a>@endif
            </form>
        </div>
        @if ($viewer->isSuperAdmin())
            <nav class="team-inbox-filters" aria-label="Peninjauan tugas">
                <a href="{{ route('brands.index', array_replace($spaceParams, ['tasks' => 'active'])) }}" @if ($teamMode === 'active') aria-current="page" @endif>Tugas personel</a>
                <a href="{{ route('brands.index', array_replace($spaceParams, ['tasks' => 'review'])) }}" @if ($teamMode === 'review') aria-current="page" @endif>Perlu ditinjau</a>
            </nav>
        @endif
        <div class="team-inbox-list">
        @if ($teamReview)
            @forelse ($teamReview as $plan)
                <article class="team-inbox-row">
                    <div class="team-row-identity"><span class="team-icon-tile" aria-hidden="true"><svg><use href="#i-note"/></svg></span><div><h3>{{ $plan->headline }}</h3><p>{{ $plan->brand->name }} · {{ $plan->type_label }}</p></div></div>
                    <div class="team-row-status"><span class="team-status" data-stage="review">Perlu ditinjau</span><small>{{ $plan->teamStage() === 'review' ? 'Produksi pernah ditandai selesai' : ($plan->teamWorkflow ? 'Periksa penanggung jawab aktif' : 'Belum punya penugasan') }}</small></div>
                    <div class="team-row-schedule"><small>Jadwal tayang</small><strong>{{ $plan->posting_date->format('d/m') }} @if ($plan->posting_time) · {{ substr($plan->posting_time, 0, 5) }} WIB @endif</strong></div>
                    <a class="btn" href="{{ $plan->teamUrl() }}">Tinjau penugasan <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
                </article>
            @empty <p class="team-empty-copy">{{ $filtered ? 'Tidak ada konten yang cocok dengan filter.' : 'Tidak ada planner yang perlu ditinjau.' }}</p> @endforelse
        @else
            @forelse ($teamTasks as $task)
                @php
                    $plan = $task->plan;
                    $due = $task->dueAt()?->copy()->timezone('Asia/Jakarta');
                    $priority = $teamMode === 'active' ? ($due?->lte(now()) ? 'Terlambat' : ($due?->isToday() ? 'Hari ini' : null)) : null;
                    $target = $task->actionUrl($viewer);
                    $stateLabel = $task->revision_reason ? ($task->stage === 'brief' ? 'Revisi brief' : 'Revisi materi') : \App\Models\TeamWorkflow::LABELS[$task->stage];
                @endphp
                <article class="team-inbox-row" @if ($priority) data-priority="{{ $priority === 'Terlambat' ? 'late' : 'today' }}" @endif>
                    <div class="team-row-identity"><span class="team-icon-tile" aria-hidden="true"><svg><use href="#i-note"/></svg></span><div><h3>{{ $plan->headline }}</h3><p>{{ $plan->brand->name }} · {{ $plan->type_label }}</p></div></div>
                    <div class="team-row-status"><span class="team-status" data-stage="{{ $task->stage }}">{{ $stateLabel }}</span>@if ($priority)<small @class(['team-late' => $priority === 'Terlambat'])>{{ $priority }}</small>@endif</div>
                    <div class="team-row-schedule">
                        @if ($due && $teamMode === 'active')<small>Tenggat</small><strong>{{ $due->format('d/m · H:i') }} WIB</strong>
                        @else<small>Jadwal tayang</small><strong>{{ $plan->posting_date->format('d/m') }} @if ($plan->posting_time) · {{ substr($plan->posting_time, 0, 5) }} WIB @endif</strong>@endif
                    </div>
                    @if ($target)<a class="btn {{ $teamMode === 'active' ? 'primary' : '' }}" href="{{ $target }}">{{ $teamMode === 'active' ? $task->actionLabel() : 'Lihat tugas' }} <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>@endif
                </article>
            @empty
                <div class="team-space-empty">
                    <span class="team-icon-tile" aria-hidden="true"><svg><use href="#{{ $teamSearch !== '' ? 'i-search' : $modeIcons[$teamMode] }}"/></svg></span>
                    <div>
                        <h3>{{ $teamSearch !== '' ? 'Tugas tidak ditemukan' : ($teamMode === 'active' ? 'Antrean sudah kosong' : 'Belum ada tugas di sini') }}</h3>
                        <p>{{ $teamSearch !== '' ? 'Coba kata kunci lain atau reset pencarian.' : ($teamMode === 'active' ? 'Tugas baru muncul saat konten ditugaskan.' : ($teamMode === 'waiting' ? 'Tugas yang sedang ditangani rekan tim akan muncul di sini.' : 'Konten muncul di sini setelah semua platform dikonfirmasi tayang.')) }}</p>
                    </div>
                </div>
            @endforelse
        @endif
        </div>
        @if ($page->hasPages())<div class="team-inbox-pagination">{{ $page->links() }}</div>@endif
    </section>
</section>
