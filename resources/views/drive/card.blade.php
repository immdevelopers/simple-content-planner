@php($cover = $packet->files->firstWhere('kind', 'thumbnail') ?? $packet->files->first(fn ($f) => $f->previewType() === 'image'))
<a class="drive-package-card" href="{{ ($preparingCard ?? false) ? $packet->preparationUrl() : $packet->browserUrl() }}">
    <div class="drive-package-cover">
        @if ($cover)<img src="{{ $cover->previewUrl() }}" alt="" loading="lazy">@else<span class="icon"><svg><use href="#{{ $packet->type === 'video' ? 'i-play' : 'i-folder' }}"/></svg></span>@endif
        <span class="drive-state {{ $packet->status === 'ready' ? 'is-ready' : '' }}">{{ $packet->status === 'ready' ? 'Siap publish' : 'Disiapkan · Draft' }}</span>
    </div>
    <div class="drive-package-card-body">
        <small>{{ \App\Models\DrivePackage::TYPES[$packet->type] }} @if ($packet->folder) · {{ $packet->folder->name }} @endif</small>
        <h4>{{ $packet->title }}</h4>
        <p>{{ $packet->files_count }} file <span>·</span> {{ $packet->posting_date?->locale('id')->translatedFormat('d M Y') ?? 'Belum dijadwalkan' }}</p>
        <footer><span>{{ $packet->brand->name }}</span><span class="drive-card-open">{{ ($preparingCard ?? false) && auth()->user()->canManageDrive() ? 'Kelola konten' : 'Buka konten' }} <span aria-hidden="true">↗</span></span></footer>
    </div>
</a>
