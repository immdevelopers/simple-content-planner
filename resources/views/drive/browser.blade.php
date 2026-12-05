<section class="drive-page {{ $team ? 'team-workbench team-drive' : '' }}" aria-labelledby="drive-title" data-drive data-studio-scroll>
    <nav class="drive-breadcrumbs" aria-label="Lokasi Drive">
        <a href="{{ route('brands.index', ['tab' => 'drive']) }}"><span class="icon"><svg><use href="#i-folder"/></svg></span>My Drive</a>
        @if ($driveBrand)<span>/</span><a href="{{ route('brands.index', ['tab' => 'drive', 'drive_brand' => $driveBrand->id]) }}">{{ $driveBrand->name }}</a>@endif
        @foreach ($driveBreadcrumbs as $crumb)<span>/</span><a href="{{ $crumb->browserUrl() }}">{{ $crumb->name }}</a>@endforeach
        @if ($drivePackage)<span>/</span><span aria-current="page">{{ $drivePackage->title }}</span>@endif
    </nav>
    @if ($errors->any() && old('form_kind') === 'drive')<div class="drive-notice" role="alert">{{ $errors->first() }}</div>@endif
    @if ($drivePackage)
        @include('drive.package')
    @elseif ($team)
        @include('team.drive-library')
    @else
        <header class="drive-heading">
            <div class="drive-heading-identity">
                @if ($driveBrand)<span class="drive-brand-avatar">@if ($driveBrand->logo_path)<img src="{{ $driveBrand->logoUrl() }}" alt="">@else{{ $driveBrand->initials() }}@endif</span>@endif
                <div><span class="dashboard-eyebrow">HASIL UNGGAHAN TIM</span><h2 id="drive-title">{{ $driveFolder?->name ?? $driveBrand?->name ?? 'My Drive' }}</h2><p>{{ $team ? 'Preview materi yang sudah diserahkan, unduh file, lalu salin caption.' : 'Preview gambar dan video, lihat jadwal publish, lalu salin caption. Semua unggahan tersimpan di sini.' }}</p></div>
            </div>
            @if ($driveBrand) @can('manage-drive')<button class="btn" type="button" data-open-modal="drive-folder-modal" data-drive-new-folder>Folder baru</button>@endcan @endif
        </header>
        @if (!$driveBrand)
            <nav class="drive-view-nav" aria-label="Tampilan My Drive">
                @foreach (['brands' => ['Folder brand', $brands->count()], 'all' => ['Semua unggahan', $brands->sum('drive_ready_count') + $brands->sum('drive_draft_count')], 'ready' => ['Siap publish', $brands->sum('drive_ready_count')]] as $view => [$label, $count])
                    <a href="{{ route('brands.index', ['tab' => 'drive', 'drive_view' => $view]) }}" @if ($driveView === $view) aria-current="page" @endif>{{ $label }}<span>{{ $count }}</span></a>
                @endforeach
            </nav>
        @endif
        @php($brandListing = !$driveBrand && $driveView === 'brands')
        <form class="drive-toolbar" method="GET" action="{{ route('brands.index') }}" role="search">
            <input type="hidden" name="tab" value="drive">
            @if ($driveBrand)<input type="hidden" name="drive_brand" value="{{ $driveBrand->id }}">@if ($driveFolder)<input type="hidden" name="drive_folder" value="{{ $driveFolder->id }}">@endif
            @else<input type="hidden" name="drive_view" value="{{ $driveView }}">@endif
            <label class="sr-only" for="drive-search">{{ $brandListing ? 'Cari brand di Drive' : 'Cari konten atau file' }}</label>
            <input id="drive-search" type="search" name="drive_q" value="{{ $driveQuery }}" maxlength="120" placeholder="{{ $brandListing ? 'Cari brand…' : 'Cari judul, file, atau caption…' }}">
            @if ($driveBrand && (!$team || auth()->user()->isSuperAdmin()))<label class="sr-only" for="drive-status">Status paket</label><select id="drive-status" name="drive_status"><option value="">Semua status</option><option value="draft" @selected($driveStatus === 'draft')>Belum siap publish</option><option value="ready" @selected($driveStatus === 'ready')>Siap publish</option></select>@endif
            <button class="btn" type="submit">Cari</button>
            @if ($driveQuery !== '' || $driveStatus !== '')<a class="drive-clear-search" href="{{ route('brands.index', array_filter(['tab' => 'drive', 'drive_brand' => $driveBrand?->id, 'drive_folder' => $driveFolder?->id, 'drive_view' => $driveView])) }}">Reset</a>@endif
            <span class="drive-toolbar-hint">{{ $brandListing ? 'Folder mengikuti brand secara otomatis' : ($driveQuery && $driveBrand ? 'Pencarian mencakup semua folder brand ini' : ($team ? 'Materi yang sudah diserahkan' : 'Semua anggota dapat preview')) }}</span>
        </form>
        @if ($brandListing)
            <div class="drive-brand-grid">
                @forelse ($brands->filter(fn ($b) => !$driveQuery || mb_stripos($b->name, $driveQuery) !== false) as $brandFolder)
                    <a class="drive-brand-card" href="{{ route('brands.index', ['tab' => 'drive', 'drive_brand' => $brandFolder->id]) }}">
                        <span class="drive-folder-art"><svg><use href="#i-folder"/></svg><span class="drive-brand-avatar">@if ($brandFolder->logo_path)<img src="{{ $brandFolder->logoUrl() }}" alt="">@else{{ $brandFolder->initials() }}@endif</span></span>
                        <strong>{{ $brandFolder->name }}</strong>
                        <span class="drive-brand-counts"><span>{{ $brandFolder->drive_ready_count + $brandFolder->drive_draft_count }} unggahan</span><span class="{{ $brandFolder->drive_ready_count ? 'has-ready' : '' }}">{{ $brandFolder->drive_ready_count }} siap publish</span></span>
                        <span class="drive-card-arrow" aria-hidden="true">↗</span>
                    </a>
                @empty<div class="drive-empty"><h3>{{ $driveQuery ? 'Brand tidak ditemukan.' : 'Belum ada brand.' }}</h3><p>{{ $driveQuery ? 'Coba nama brand lain atau reset pencarian.' : 'Folder My Drive otomatis tersedia setelah Super Admin membuat brand.' }}</p></div>@endforelse
            </div>
        @else
            @if ($driveFolder) @can('manage-drive')<details class="drive-folder-settings"><summary>Pengaturan folder</summary><div class="drive-folder-tools"><button class="btn" type="button" data-open-modal="drive-folder-modal" data-drive-folder="{{ json_encode(['id' => $driveFolder->id, 'name' => $driveFolder->name, 'url' => route('drive.folders.update', $driveFolder)]) }}">Ubah nama folder</button><form method="POST" action="{{ route('drive.folders.destroy', $driveFolder) }}" data-confirm="Hapus folder kosong ini?">@csrf @method('DELETE')<button class="btn" type="submit">Hapus folder kosong</button></form></div></details>@endcan @endif
            @if ($driveFolders->isNotEmpty() && !$driveQuery)<div class="drive-section-title"><h3>Folder</h3><small>{{ $driveFolders->count() }} folder</small></div><div class="drive-folder-grid">@foreach ($driveFolders as $subfolder)<a class="drive-subfolder" href="{{ $subfolder->browserUrl() }}"><span class="icon"><svg><use href="#i-folder"/></svg></span><span><strong>{{ $subfolder->name }}</strong><small>{{ $subfolder->packages_count }} paket · {{ $subfolder->children_count }} subfolder</small></span><span aria-hidden="true">↗</span></a>@endforeach</div>@endif
            <div class="drive-section-title"><h3>{{ $driveQuery ? 'Hasil pencarian' : ($driveView === 'ready' ? 'Siap publish' : 'Hasil unggahan') }}</h3><small>{{ $drivePackages->total() }} konten</small></div>
            <div class="drive-package-grid">
                @forelse ($drivePackages as $packet)
                    @include('drive.card')
                @empty<div class="drive-empty"><span class="icon"><svg><use href="#i-folder"/></svg></span><h3>{{ $driveQuery || $driveStatus ? 'Konten tidak ditemukan.' : ($driveView === 'ready' ? 'Belum ada konten siap publish.' : 'Belum ada hasil unggahan.') }}</h3><p>{{ $driveQuery || $driveStatus ? 'Coba kata kunci lain atau reset pencarian.' : 'Materi tampil di My Drive setelah Cam-Edit mengunggah file melalui tab Upload Konten.' }}</p>
                    @can('manage-drive')<a class="btn" href="{{ route('brands.index', ['tab' => 'upload']) }}">Buka Upload Konten</a>@endcan
                </div>@endforelse
            </div>
            @if ($drivePackages->hasPages())<nav class="drive-pagination" aria-label="Halaman paket">@if ($drivePackages->previousPageUrl())<a class="btn" href="{{ $drivePackages->previousPageUrl() }}">Sebelumnya</a>@endif<span>{{ $drivePackages->currentPage() }} / {{ $drivePackages->lastPage() }}</span>@if ($drivePackages->nextPageUrl())<a class="btn" href="{{ $drivePackages->nextPageUrl() }}">Berikutnya</a>@endif</nav>@endif
        @endif
    @endif
</section>
