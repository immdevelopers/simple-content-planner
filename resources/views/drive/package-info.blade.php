<details class="drive-reader-more">
    <summary>Informasi tambahan</summary>
    <dl>
        <dt>Format</dt><dd>{{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</dd>
        <dt>Disiapkan oleh</dt><dd>{{ $drivePackage->creator->name }}</dd>
        <dt>Materi</dt><dd>{{ $viewerFiles->count() }} file · {{ number_format($viewerFiles->sum('size') / 1048576, 1) }} MB</dd>
        @if ($drivePackage->folder)<dt>Folder</dt><dd>{{ $drivePackage->folder->name }}</dd>@endif
    </dl>
    <p>Jadwal dan format mengikuti planner. ZIP berisi file asli, caption.txt, dan urutan-file.txt.</p>
</details>
