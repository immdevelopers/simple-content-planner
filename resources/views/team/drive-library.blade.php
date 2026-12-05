@php
    $viewer = auth()->user();
    $filterByBrand = !$driveBrand && $driveView === 'brands';
    $navigation = ($viewer->role === 'uploader' ? ['mine' => 'Tugas tayang saya'] : []) + ['all' => 'Semua materi', 'published' => 'Sudah tayang', 'brands' => 'Folder brand'];
    $viewIcons = ['mine' => 'i-timer', 'all' => 'i-studio-library', 'published' => 'i-frame-check', 'brands' => 'i-folder'];
    $heading = $driveFolder?->name ?? $driveBrand?->name ?? 'My Drive';
    $filterParams = $driveBrand ? array_filter(['drive_brand' => $driveBrand->id, 'drive_folder' => $driveFolder?->id]) : ['drive_view' => $driveView];
@endphp
<header class="team-mast team-drive-mast">
    <div class="studio-page-identity">
        <x-studio-mark :icon="$driveBrand ? 'i-folder' : 'i-studio-library'" />
        <div>
        @if ($driveBrand)<p class="team-overline">{{ $driveFolder ? $driveBrand->name : 'Folder brand' }}</p>@endif
        <h1 id="drive-title">{{ $heading }}</h1>
        <p class="team-mast-sub">{{ $driveView === 'mine' ? 'Ambil materi dan caption, lalu konfirmasi setelah tayang.' : 'Materi tim, caption, dan riwayat tayang.' }}</p>
        </div>
    </div>
    <div class="team-mast-controls">
        @if ($driveBrand && $viewer->isSuperAdmin())<button class="btn" type="button" data-open-modal="drive-folder-modal" data-drive-new-folder>Folder baru</button>@endif
        @if ($driveBrand)<a class="btn" href="{{ route('brands.index', ['tab'=>'drive', 'drive_view'=>'brands']) }}">Semua folder brand</a>@endif
    </div>
</header>

@if (!$driveBrand)
<nav class="team-segment team-drive-views" aria-label="Tampilan My Drive">
    @foreach ($navigation as $value => $label)
        <a href="{{ route('brands.index', ['tab'=>'drive', 'drive_view'=>$value]) }}" @if ($driveView === $value) aria-current="page" @endif><svg aria-hidden="true"><use href="#{{ $viewIcons[$value] }}"/></svg>{{ $label }}</a>
    @endforeach
</nav>
@endif

<section class="team-surface team-drive-library" aria-labelledby="team-library-title">
    <div class="team-inbox-head">
        <div>
            <h2 id="team-library-title">{{ $driveQuery !== '' ? 'Hasil pencarian' : ($driveBrand ? 'Paket di folder ini' : ($navigation[$driveView] ?? 'Paket konten')) }}</h2>
            @unless ($filterByBrand)<p>{{ $drivePackages->total() }} paket</p>@endunless
        </div>
        <form class="team-search team-drive-search" method="GET" action="{{ route('brands.index') }}" role="search">
            <input type="hidden" name="tab" value="drive">
            @foreach ($filterParams as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            @if ($driveBrand && $viewer->isSuperAdmin())
                <label class="sr-only" for="team-drive-status">Status paket</label>
                <select id="team-drive-status" name="drive_status"><option value="">Semua status</option><option value="draft" @selected($driveStatus === 'draft')>Draft</option><option value="ready" @selected($driveStatus === 'ready')>Sudah diserahkan</option></select>
            @endif
            <label><svg aria-hidden="true"><use href="#i-search"/></svg><span class="sr-only">{{ $filterByBrand ? 'Cari brand di Drive' : 'Cari konten atau file' }}</span><input type="search" name="drive_q" value="{{ $driveQuery }}" maxlength="120" placeholder="{{ $filterByBrand ? 'Cari brand' : 'Cari judul, file, atau caption' }}"></label>
            <button class="btn" type="submit">Cari</button>
            @if ($driveQuery || $driveStatus)<a class="team-text-link" href="{{ route('brands.index', ['tab'=>'drive', ...$filterParams]) }}">Reset</a>@endif
        </form>
    </div>
    @if ($filterByBrand)
        <div class="team-drive-folders">
            @forelse ($brands->filter(fn ($item) => !$driveQuery || mb_stripos($item->name, $driveQuery) !== false) as $item)
                <a class="team-folder-item" href="{{ route('brands.index', ['tab'=>'drive', 'drive_brand'=>$item->id]) }}">
                    <span class="team-icon-tile studio-folder-icon" aria-hidden="true"><svg><use href="#i-folder"/></svg>@if ($item->logo_path)<img src="{{ $item->logoUrl() }}" alt="" width="16" height="16" loading="lazy">@endif</span>
                    <span><strong>{{ $item->name }}</strong><small>{{ $item->drive_ready_count + $item->drive_draft_count }} paket</small></span>
                    <svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                </a>
            @empty <p class="team-empty-copy">{{ $driveQuery ? 'Tidak ada brand yang cocok.' : 'Belum ada folder brand.' }}</p> @endforelse
        </div>
    @else
        @if ($driveFolder && $viewer->isSuperAdmin())
        <details class="team-folder-tools">
            <summary>Pengaturan folder</summary>
            <div class="team-switch">
                <button class="btn" type="button" data-open-modal="drive-folder-modal" data-drive-folder="{{ json_encode(['id'=>$driveFolder->id, 'name'=>$driveFolder->name, 'url'=>route('drive.folders.update', $driveFolder)]) }}">Ubah nama folder</button>
                <form method="POST" action="{{ route('drive.folders.destroy', $driveFolder) }}" data-confirm="Hapus folder kosong ini?">@csrf @method('DELETE')<button class="btn" type="submit">Hapus folder kosong</button></form>
            </div>
        </details>
        @endif
        @if ($driveFolders->isNotEmpty() && !$driveQuery)
            <div class="team-drive-folders">
                @foreach ($driveFolders as $item)
                    <a class="team-folder-item" href="{{ $item->browserUrl() }}">
                        <span class="team-icon-tile studio-folder-icon" aria-hidden="true"><svg><use href="#i-folder"/></svg></span>
                        <span><strong>{{ $item->name }}</strong><small>{{ $item->packages_count }} paket · {{ $item->children_count }} subfolder</small></span><svg aria-hidden="true"><use href="#i-chevron-right"/></svg>
                    </a>
                @endforeach
            </div>
        @endif
        <div class="team-drive-packages">
            @forelse ($drivePackages as $packet)
                @include('team.drive-card')
            @empty
                <div class="team-drive-empty">
                    <strong>{{ $driveQuery || $driveStatus ? 'Tidak ada paket yang cocok.' : ($driveView === 'mine' ? 'Belum ada tugas tayang.' : 'Belum ada paket di sini.') }}</strong>
                    @if (!$driveQuery && !$driveStatus && $driveView === 'mine')<p>Paket yang ditugaskan kepadamu akan muncul setelah Cam-Edit menyerahkannya.</p><a class="btn" href="{{ route('brands.index', ['tab'=>'drive', 'drive_view'=>'all']) }}">Lihat semua materi</a>@endif
                </div>
            @endforelse
        </div>
        @if ($drivePackages->hasPages())<div class="team-inbox-pagination">{{ $drivePackages->links() }}</div>@endif
    @endif
</section>
