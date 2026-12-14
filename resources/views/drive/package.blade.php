@php
    $viewerFiles = $drivePackage->files->sortBy(fn ($file) => match ($file->kind) { 'asset' => 0, 'thumbnail' => 1, default => 2 })->values();
    $firstFile = $viewerFiles->first();
    $cover = $drivePackage->files->firstWhere('kind', 'thumbnail');
    $canDownload = auth()->user()->can('download', $drivePackage);
    $readerWorkflow = \App\Models\TeamWorkflow::enabled() ? $drivePackage->teamWorkflow : null;
    $archived = $drivePackage->contentPlan?->trashed();
    $readerStage = $archived ? 'Diarsipkan' : ($readerWorkflow ? \App\Models\TeamWorkflow::LABELS[$readerWorkflow->stage] : null);
    $canConfirm = !$archived && $readerWorkflow?->stage === 'ready'
        && $readerWorkflow->isAssigned(auth()->user(), 'uploader_id');
@endphp
@if ($team)
<header class="team-mast team-drive-mast">
    <div>
        <p class="team-overline">{{ $driveBrand->name }} · {{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</p>
        <h1 id="drive-title">{{ $drivePackage->title }}</h1>
    </div>
    <div class="team-mast-controls team-reader-actions">
        @can('update', $drivePackage)<a class="btn" href="{{ $drivePackage->preparationUrl() }}">Buka Upload Konten</a>@endcan
        @if ($canDownload && $viewerFiles->isNotEmpty())<a class="btn {{ $canConfirm ? '' : 'primary' }}" href="{{ route('drive.packages.bundle', $drivePackage) }}"><svg aria-hidden="true"><use href="#i-download"/></svg> Unduh paket ZIP</a>@endif
        @if ($canConfirm)<a class="btn primary" href="#konfirmasi-tayang" data-drive-jump>Konfirmasi tayang <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>@endif
    </div>
</header>
@else
<header class="drive-heading drive-reader-heading">
    <div><span class="dashboard-eyebrow">{{ $driveBrand->name }} · {{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</span><h2 id="drive-title">{{ $drivePackage->title }}</h2></div>
    <div class="drive-heading-actions">
        @can('manage-drive')<a class="btn" href="{{ $drivePackage->preparationUrl() }}">Kelola di Upload Konten</a>@endcan
        @if ($canDownload && $viewerFiles->isNotEmpty())<a class="btn primary" href="{{ route('drive.packages.bundle', $drivePackage) }}">Unduh paket ZIP</a>@endif
    </div>
</header>
@endif
<div class="drive-reader {{ $team ? 'team-drive-reader' : '' }}" data-drive-inline-gallery>
    <section class="drive-surface drive-reader-media" aria-label="Preview konten">
        @if ($team)<div class="team-reader-media-head"><h2 class="studio-icon-heading"><svg aria-hidden="true"><use href="#i-studio-library"/></svg>Preview materi</h2><span>{{ $viewerFiles->count() }} file</span></div>@endif
        <div class="drive-inline-stage" data-drive-inline-stage>
            @if ($firstFile?->previewType() === 'video')<video controls playsinline preload="metadata" @if ($cover) poster="{{ $cover->previewUrl() }}" @endif src="{{ $firstFile->previewUrl() }}">Browser belum mendukung video ini.</video>
            @elseif ($firstFile?->previewType() === 'image')<img src="{{ $firstFile->previewUrl() }}" alt="{{ $firstFile->label ?: $firstFile->original_name }}">
            @elseif ($firstFile?->previewType() === 'audio')<audio controls preload="metadata" src="{{ $firstFile->previewUrl() }}"></audio>
            @elseif (in_array($firstFile?->previewType(), ['pdf', 'text'], true))<iframe src="{{ $firstFile->previewUrl() }}" title="{{ $firstFile->original_name }}" sandbox></iframe>
            @else<div class="drive-inline-empty"><span class="icon"><svg><use href="#i-folder"/></svg></span><strong>{{ $firstFile ? 'Preview belum tersedia untuk file ini.' : 'Belum ada file yang diunggah.' }}</strong><p>{{ $firstFile ? 'Gunakan tombol unduh untuk membuka file aslinya.' : 'Materi akan tampil di sini setelah Cam-Edit mengunggah file di Upload Konten.' }}</p></div>@endif
        </div>
        <div class="drive-inline-file-heading">
            <div><strong data-drive-inline-name>{{ $firstFile?->label ?: $firstFile?->original_name ?? 'Materi konten' }}</strong><small data-drive-inline-counter role="status" aria-live="polite">{{ $firstFile ? '1 / '.$viewerFiles->count().' file' : '0 file' }}</small></div>
            <div class="drive-inline-controls">
                @if ($canDownload && $firstFile)<a class="btn" data-drive-inline-download href="{{ $firstFile->downloadUrl() }}">Unduh file</a>@endif
                @if ($viewerFiles->count() > 1)<button class="btn icon-only" type="button" data-drive-inline-prev aria-label="File sebelumnya" disabled>←</button><button class="btn icon-only" type="button" data-drive-inline-next aria-label="File berikutnya">→</button>@endif
            </div>
        </div>
        <p class="drive-inline-notes" data-drive-inline-notes @if (!$firstFile?->notes) hidden @endif>{{ $firstFile?->notes }}</p>
        @if ($viewerFiles->count() > 1)
            <div class="drive-media-strip" aria-label="Pilih file untuk preview">
                @foreach ($viewerFiles as $file)
                    <button class="drive-media-thumb" type="button" data-drive-inline-preview data-preview-url="{{ $file->previewUrl() }}" data-preview-type="{{ $file->previewType() }}" data-preview-name="{{ $file->label ?: $file->original_name }}" data-preview-notes="{{ $file->notes }}" data-download-url="{{ $file->downloadUrl() }}" @if ($file->previewType() === 'video' && $cover) data-preview-poster="{{ $cover->previewUrl() }}" @endif aria-pressed="{{ $loop->first ? 'true' : 'false' }}" aria-label="Lihat {{ $file->original_name }}">
                        @if ($file->previewType() === 'image')<img src="{{ $file->previewUrl() }}" alt="" loading="lazy">@else<span class="icon"><svg><use href="#{{ in_array($file->previewType(), ['video', 'audio']) ? 'i-play' : 'i-folder' }}"/></svg></span>@endif
                        <span>{{ $file->kind === 'thumbnail' ? 'Cover' : ($file->kind === 'attachment' ? 'File' : str_pad($file->position, 2, '0', STR_PAD_LEFT)) }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </section>
    <aside class="drive-reader-sidebar" aria-label="Caption dan jadwal tayang">
        <section class="drive-surface drive-reader-schedule">
            <div class="drive-section-title"><h3 class="studio-icon-heading"><svg aria-hidden="true"><use href="#i-timer"/></svg>Jadwal publish</h3><span class="drive-state {{ $drivePackage->status === 'ready' ? 'is-ready' : '' }}">{{ $readerStage ?? ($drivePackage->status === 'ready' ? 'Siap publish' : 'Draft') }}</span></div>
            <strong class="drive-publish-date">{{ $drivePackage->posting_date?->locale('id')->translatedFormat('l, d F Y') ?? 'Belum dijadwalkan' }}</strong>
            <span class="drive-publish-time">{{ $drivePackage->posting_time ? substr($drivePackage->posting_time, 0, 5).' WIB' : 'Jam publish belum diatur' }}</span>
            <div class="drive-reader-platforms">@forelse ($drivePackage->platforms as $platform)<span>{{ config('drive.platforms')[$platform] ?? $platform }}</span>@empty<span>Platform belum diatur</span>@endforelse</div>
            @if ($team && $drivePackage->posting_date)
                <a class="team-text-link studio-schedule-link" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $drivePackage->posting_date->format('Y-m'), 'date' => $drivePackage->posting_date->toDateString(), 'brands' => $drivePackage->brand_id]) }}">Lihat di kalender <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
            @endif
            @if ($drivePackage->status !== 'ready')<p class="drive-reader-status-note">Masih disiapkan Cam-Edit. Unduhan Uploader tersedia setelah ditandai siap publish.</p>
            @elseif (!$archived && $team && $readerWorkflow?->stage === 'ready' && !$canConfirm)<p class="drive-reader-status-note">{{ $readerWorkflow->uploader ? 'Konfirmasi tayang oleh '.$readerWorkflow->uploader->name.'.' : 'Belum ada Uploader yang ditugaskan.' }}</p>@endif
        </section>
        <section class="drive-surface drive-caption drive-reader-caption">
            <div class="drive-section-title"><h3 class="studio-icon-heading"><svg aria-hidden="true"><use href="#i-note"/></svg>Caption</h3><button class="btn" type="button" data-drive-copy="drive-caption-text"><span class="icon"><svg><use href="#i-copy"/></svg></span>Salin caption</button></div>
            <textarea id="drive-caption-text" readonly aria-label="Caption siap salin" rows="9" placeholder="Caption belum diisi Cam-Edit.">{{ "\n".($drivePackage->caption ?? '') }}</textarea>
            <small role="status" data-drive-copy-status aria-live="polite"></small>
        </section>
        @if (!$team) @include('drive.package-info') @endif
    </aside>
    @if ($team)
        @if ($archived)
            <p class="drive-reader-status-note">Jadwal diarsipkan. Materi tersimpan sebagai riwayat.</p>
        @elseif ($readerWorkflow)
            @include('team.publish', ['work'=>$readerWorkflow])
        @endif
        @include('drive.package-info')
    @endif
</div>
