<section class="drive-page drive-upload-page {{ $team ? 'team-workbench team-drive' : '' }}" aria-labelledby="drive-title" data-drive data-studio-scroll>
    @if (!$team)<nav class="drive-breadcrumbs" aria-label="Lokasi upload"><a href="{{ route('brands.index', ['tab' => 'upload']) }}">Upload Konten</a>@if ($drivePackage)<span>/</span><span aria-current="page">{{ $drivePackage->title }}</span>@endif</nav>@endif
    @if ($errors->any() && old('form_kind') === 'drive')<div class="drive-notice" role="alert">{{ $errors->first() }}</div>@endif
    @if ($drivePackage)
        @include('drive.prepare-package')
    @elseif ($uploadQueue)
        @include('team.upload-queue')
    @else
        <header class="drive-heading">
            <div><span class="dashboard-eyebrow">DARI PLANNER KE MATERI FINAL</span><h2 id="drive-title">Upload Konten</h2><p>{{ $team ? 'Buka tugas di My Space untuk menyiapkan materi dan caption.' : (auth()->user()->canManageDrive() ? 'Pilih konten planner, unggah file, dan lengkapi caption. Hasil unggahan otomatis tampil di My Drive.' : 'Lihat proses penyiapan materi oleh Cam-Edit. File yang sudah diunggah dapat dilihat di My Drive.') }}</p></div>
            @can('manage-drive') @if (!$team && $brands->isNotEmpty())<button class="btn primary" type="button" data-open-modal="drive-package-modal" data-drive-new-package><span class="icon"><svg><use href="#i-plus"/></svg></span>Upload konten baru</button>@endif @endcan
        </header>
        <form class="drive-toolbar upload-filter-bar" method="GET" action="{{ route('brands.index') }}" role="search">
            <input type="hidden" name="tab" value="upload">
            @if ($uploadArchive)<input type="hidden" name="upload_view" value="archive">@endif
            <label class="sr-only" for="upload-brand">Filter brand</label><select id="upload-brand" name="drive_brand"><option value="">Semua brand</option>@foreach ($brands as $brandOption)<option value="{{ $brandOption->id }}" @selected($driveBrand?->id === $brandOption->id)>{{ $brandOption->name }}</option>@endforeach</select>
            <label class="sr-only" for="upload-status">Status penyiapan</label><select id="upload-status" name="drive_status"><option value="draft" @selected($uploadStatus === 'draft')>Sedang disiapkan</option><option value="ready" @selected($uploadStatus === 'ready')>Siap publish</option><option value="all" @selected($uploadStatus === 'all')>Semua status</option></select>
            <label class="sr-only" for="upload-search">Cari konten planner</label><input id="upload-search" type="search" name="drive_q" value="{{ $driveQuery }}" maxlength="120" placeholder="Cari judul atau brand…">
            <button class="btn" type="submit">Tampilkan</button>
            @if ($driveQuery || $driveBrand || $uploadStatus !== 'draft')<a class="drive-clear-search" href="{{ route('brands.index', ['tab' => 'upload']) }}">Reset</a>@endif
        </form>
        <div class="drive-section-title"><h3>{{ $uploadStatus === 'draft' ? 'Lanjutkan penyiapan' : ($uploadStatus === 'ready' ? 'Sudah siap publish' : 'Semua konten') }}</h3><small>{{ $uploadPackages->total() }} konten</small></div>
        @if ($team)<p><a class="btn" href="{{ route('brands.index', ['tab'=>'space']) }}">Buka My Space</a></p>@endif
        <div class="drive-package-grid">
            @forelse ($uploadPackages as $packet)
                @include('drive.card', ['preparingCard' => true])
            @empty
                <div class="drive-empty"><span class="icon"><svg><use href="#i-plus"/></svg></span><h3>{{ $driveQuery || $driveBrand ? 'Konten tidak ditemukan.' : 'Belum ada konten pada daftar ini.' }}</h3><p>{{ $team ? 'Pilih tugas produksi dari My Space untuk mulai unggah.' : (auth()->user()->canManageDrive() ? 'Mulai dari konten yang sudah ada di planner. Judul, jenis konten, dan jadwal akan terisi otomatis.' : 'Cam-Edit akan menyiapkan file dan caption di sini. Semua anggota dapat melihat progresnya.') }}</p>
                @can('manage-drive') @if (!$team && $brands->isNotEmpty() && !$driveQuery && !$driveBrand && $uploadStatus === 'draft')<button class="btn primary" type="button" data-open-modal="drive-package-modal" data-drive-new-package>Pilih konten dari planner</button>@endif @endcan</div>
            @endforelse
        </div>
        @if ($uploadPackages->hasPages())<nav class="drive-pagination" aria-label="Halaman upload">@if ($uploadPackages->previousPageUrl())<a class="btn" href="{{ $uploadPackages->previousPageUrl() }}">Sebelumnya</a>@endif<span>{{ $uploadPackages->currentPage() }} / {{ $uploadPackages->lastPage() }}</span>@if ($uploadPackages->nextPageUrl())<a class="btn" href="{{ $uploadPackages->nextPageUrl() }}">Berikutnya</a>@endif</nav>@endif
    @endif
</section>
