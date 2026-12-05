@php
    $cover = $packet->files->firstWhere('kind', 'thumbnail') ?? $packet->files->first(fn ($file) => $file->previewType() === 'image');
    $work = $packet->teamWorkflow;
    $status = $work?->stage ?? ($packet->status === 'ready' ? 'ready' : 'materials');
    $statusLabel = $work ? \App\Models\TeamWorkflow::LABELS[$status] : ($packet->status === 'ready' ? 'Materi tersedia' : 'Draft');
    $publicationCount = count($work?->publications ?? []);
    $format = $packet->type === 'video' ? 'reels' : $packet->type;
    $formatIcon = ['reels' => 'i-reels', 'carousel' => 'i-carousel', 'single' => 'i-single-post', 'story' => 'i-story'][$format] ?? 'i-paperclip';
@endphp
<a class="team-package-card" href="{{ $packet->browserUrl() }}">
    <div class="team-package-art">
        @if ($cover)
            <img src="{{ $cover->previewUrl() }}" alt="" loading="lazy">
            <span class="studio-package-format" aria-hidden="true"><svg><use href="#{{ $formatIcon }}"/></svg></span>
        @else
            @include('team.space-shot', ['format' => $format, 'formatIcon' => $formatIcon])
        @endif
        <span class="team-status" data-stage="{{ $status }}">{{ $statusLabel }}</span>
    </div>
    <span class="team-package-info">
        <small>{{ $packet->brand->name }} · {{ \App\Models\DrivePackage::TYPES[$packet->type] }}</small>
        <strong>{{ $packet->title }}</strong>
        <span class="team-package-meta">{{ $packet->posting_date?->locale('id')->translatedFormat('d M') ?? 'Belum dijadwalkan' }}{{ $packet->posting_time ? ' · '.substr($packet->posting_time, 0, 5).' WIB' : '' }} · {{ $packet->files_count }} file</span>
        <span class="team-package-end"><span>{{ $publicationCount > 0 ? $publicationCount.'/'.count($packet->platforms).' platform tayang' : ($packet->folder?->name ?? '') }}</span><span>Buka materi <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></span></span>
    </span>
</a>
