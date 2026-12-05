<header class="team-mast team-drive-mast team-upload-heading">
    <div class="studio-page-identity">
        <x-studio-mark icon="i-studio-upload" />
        <div><h1 id="drive-title">Upload Konten</h1><p class="team-mast-sub">Buka brief dari antrean untuk menyiapkan file dan caption.</p></div>
    </div>
    <div class="team-mast-controls">
        @if (auth()->user()->isSuperAdmin())<a class="btn" href="{{ route('brands.index', ['tab'=>'upload', 'upload_view'=>'archive', 'drive_status'=>'all']) }}"><svg aria-hidden="true"><use href="#i-studio-library"/></svg>Paket lama</a>@endif
    </div>
</header>
<section class="team-surface team-task-inbox studio-upload-queue" aria-labelledby="upload-queue-title">
    <div class="team-inbox-head">
        <div><h2 id="upload-queue-title">Antrean produksi</h2><p>{{ $uploadQueue->total() }} konten dalam antrean</p></div>
        <form class="team-search team-drive-search" action="{{ route('brands.index') }}" method="GET" role="search">
            <input type="hidden" name="tab" value="upload">
            <label class="sr-only" for="team-upload-brand">Filter brand</label>
            <select id="team-upload-brand" name="drive_brand"><option value="">Semua brand</option>@foreach ($brands as $item)<option value="{{ $item->id }}" @selected($driveBrand?->id === $item->id)>{{ $item->name }}</option>@endforeach</select>
            <label><svg aria-hidden="true"><use href="#i-search"/></svg><span class="sr-only">Cari konten produksi</span><input name="drive_q" type="search" maxlength="120" placeholder="Cari judul atau brand" value="{{ $driveQuery }}"></label>
            <button class="btn" type="submit">Cari</button>
            @if ($driveQuery || $driveBrand)<a class="team-text-link" href="{{ route('brands.index', ['tab'=>'upload']) }}">Reset</a>@endif
        </form>
    </div>
    <div class="team-inbox-list">
        @forelse ($uploadQueue as $task)
            @php
                $plan = $task->plan;
                $due = $task->dueAt()?->copy()->timezone('Asia/Jakarta');
                $href = $task->package && in_array($task->stage, ['production', 'materials'], true) ? $task->package->preparationUrl() : $plan->teamUrl();
                $action = match ($task->stage) {
                    'queued' => 'Buka brief',
                    'materials' => $task->package ? 'Lanjutkan upload' : 'Siapkan materi',
                    default => $task->package ? 'Buka paket' : 'Lanjutkan produksi',
                };
                $stageIcon = match ($task->stage) {
                    'queued' => 'i-note',
                    'production' => 'i-reels',
                    default => 'i-studio-upload',
                };
            @endphp
            <article class="team-inbox-row" @if ($due?->isPast()) data-priority="late" @endif>
                <div class="team-row-identity"><span class="team-icon-tile studio-stage-icon" data-stage="{{ $task->stage }}" aria-hidden="true"><svg><use href="#{{ $stageIcon }}"/></svg></span><div><h3>{{ $plan->headline }}</h3><p>{{ $plan->brand->name }} · {{ $plan->type_label }}</p></div></div>
                <div class="team-row-status"><span class="team-status" data-stage="{{ $task->stage }}">{{ \App\Models\TeamWorkflow::LABELS[$task->stage] }}</span>@if ($due?->isPast())<small class="team-late">Terlambat</small>@endif</div>
                <div class="team-row-schedule"><small>{{ $due ? 'Tenggat produksi' : 'Jadwal tayang' }}</small><strong>{{ $due ? $due->format('d/m · H:i').' WIB' : $plan->formatted_schedule }}</strong></div>
                <a class="btn primary" href="{{ $href }}">{{ $action }} <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
            </article>
        @empty
            <p class="team-empty-copy">{{ $driveQuery || $driveBrand ? 'Tidak ada konten yang cocok dengan filter.' : 'Brief yang sudah dikirim ke produksi akan muncul di sini.' }}</p>
        @endforelse
    </div>
    @if ($uploadQueue->hasPages())<div class="team-inbox-pagination">{{ $uploadQueue->links() }}</div>@endif
</section>
