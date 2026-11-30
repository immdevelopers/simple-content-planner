@php
    $viewerFiles = $drivePackage->files->sortBy(fn ($file) => match ($file->kind) { 'asset' => 0, 'thumbnail' => 1, default => 2 })->values();
    $firstFile = $viewerFiles->first();
    $cover = $drivePackage->files->firstWhere('kind', 'thumbnail');
    $canDownload = auth()->user()->can('download', $drivePackage);
@endphp
<header class="drive-heading drive-reader-heading">
    <div><span class="dashboard-eyebrow">{{ $driveBrand->name }} · {{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</span><h2 id="drive-title">{{ $drivePackage->title }}</h2></div>
    <div class="drive-heading-actions">
        @can('manage-drive')<a class="btn" href="{{ $drivePackage->preparationUrl() }}">Kelola di Upload Konten</a>@endcan
        @if ($canDownload && $viewerFiles->isNotEmpty())<a class="btn primary" href="{{ route('drive.packages.bundle', $drivePackage) }}">Unduh paket ZIP</a>@endif
    </div>
</header>
<div class="drive-reader" data-drive-inline-gallery>
    <section class="drive-surface drive-reader-media" aria-label="Preview konten">
        <div class="drive-inline-stage" data-drive-inline-stage>
            @if ($firstFile?->previewType() === 'video')<video controls playsinline preload="metadata" @if ($cover) poster="{{ $cover->previewUrl() }}" @endif src="{{ $firstFile->previewUrl() }}">Browser belum mendukung video ini.</video>
            @elseif ($firstFile?->previewType() === 'image')<img src="{{ $firstFile->previewUrl() }}" alt="{{ $firstFile->label ?: $firstFile->original_name }}">
            @elseif ($firstFile?->previewType() === 'audio')<audio controls preload="metadata" src="{{ $firstFile->previewUrl() }}"></audio>
            @elseif (in_array($firstFile?->previewType(), ['pdf', 'text'], true))<iframe src="{{ $firstFile->previewUrl() }}" title="{{ $firstFile->original_name }}" sandbox></iframe>
            @else<div class="drive-inline-empty"><span class="icon"><svg><use href="#i-folder"/></svg></span><strong>{{ $firstFile ? 'Preview belum tersedia untuk file ini.' : 'Belum ada file yang diunggah.' }}</strong><p>{{ $firstFile ? 'Gunakan tombol unduh untuk membuka file aslinya.' : 'Materi akan tampil di sini setelah PIC mengunggah file di Upload Konten.' }}</p></div>@endif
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
    <aside class="drive-reader-sidebar" aria-label="Caption dan informasi publish">
        <section class="drive-surface drive-reader-schedule">
            <div class="drive-section-title"><h3>Jadwal publish</h3><span class="drive-state {{ $drivePackage->status === 'ready' ? 'is-ready' : '' }}">{{ $drivePackage->status === 'ready' ? 'Siap publish' : 'Draft' }}</span></div>
            <strong class="drive-publish-date">{{ $drivePackage->posting_date?->locale('id')->translatedFormat('l, d F Y') ?? 'Belum dijadwalkan' }}</strong>
            <span class="drive-publish-time">{{ $drivePackage->posting_time ? substr($drivePackage->posting_time, 0, 5).' WIB' : 'Jam publish belum diatur' }}</span>
            <div class="drive-reader-platforms">@forelse ($drivePackage->platforms as $platform)<span>{{ config('drive.platforms')[$platform] ?? $platform }}</span>@empty<span>Platform belum diatur</span>@endforelse</div>
            @if ($drivePackage->status !== 'ready')<p class="drive-reader-status-note">Masih disiapkan PIC. Unduhan Uploader tersedia setelah ditandai siap publish.</p>@endif
        </section>
        <section class="drive-surface drive-caption drive-reader-caption">
            <div class="drive-section-title"><h3>Caption</h3><button class="btn" type="button" data-drive-copy="drive-caption-text"><span class="icon"><svg><use href="#i-copy"/></svg></span>Salin caption</button></div>
            <textarea id="drive-caption-text" readonly aria-label="Caption siap salin" rows="9" placeholder="Caption belum diisi PIC.">{{ "\n".($drivePackage->caption ?? '') }}</textarea>
            <small role="status" data-drive-copy-status aria-live="polite"></small>
        </section>
        <details class="drive-reader-more"><summary>Informasi tambahan</summary><dl><dt>Format</dt><dd>{{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</dd><dt>Disiapkan oleh</dt><dd>{{ $drivePackage->creator->name }}</dd><dt>Materi</dt><dd>{{ $viewerFiles->count() }} file · {{ number_format($viewerFiles->sum('size') / 1048576, 1) }} MB</dd>@if ($drivePackage->folder)<dt>Folder</dt><dd>{{ $drivePackage->folder->name }}</dd>@endif</dl><p>Jadwal dan format mengikuti planner. ZIP berisi file asli, caption.txt, dan urutan-file.txt.</p></details>
    </aside>
</div>
