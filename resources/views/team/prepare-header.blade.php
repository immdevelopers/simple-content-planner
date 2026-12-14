<header class="team-mast team-drive-mast">
    <div>
        <p class="team-overline">{{ $driveBrand->name }} · {{ \App\Models\DrivePackage::TYPES[$drivePackage->type] }}</p>
        <h1 id="drive-title">{{ $drivePackage->title }}</h1>
        <p class="team-mast-sub">{{ $drivePackage->contentPlan->formatted_schedule }}{{ $drivePackage->posting_time ? ' WIB' : '' }} · {{ implode(' / ', array_map(fn ($key) => config('drive.platforms')[$key] ?? $key, $drivePackage->platforms)) }}</p>
    </div>
    <div class="team-mast-controls">
        <span class="team-status" data-stage="{{ $managed->stage }}">{{ \App\Models\TeamWorkflow::LABELS[$managed->stage] }}</span>
        <a class="btn" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $drivePackage->contentPlan->posting_date->format('Y-m'), 'date' => $drivePackage->contentPlan->posting_date->toDateString(), 'brands' => $drivePackage->brand_id]) }}"><svg aria-hidden="true"><use href="#i-calendar"/></svg>Lihat jadwal</a>
        <a class="btn" href="{{ $drivePackage->contentPlan->teamUrl() }}">Buka brief <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
    </div>
</header>
@if ($managed->revision_reason)
    <div class="team-surface team-drive-revision"><strong>Perbaikan yang diminta</strong><p>{{ $managed->revision_reason }}</p></div>
@endif
@if ($editable)
    @php
        $nextCheck = collect(['assets', 'video', 'slides', 'single', 'format', 'storage', 'caption'])->first(fn ($key) => $pending->has($key));
        $nextAnchor = match ($nextCheck) {
            'caption' => 'upload-caption', 'video' => $assets->contains(fn ($file) => str_starts_with($file->mime_type, 'video/')) ? 'upload-thumbnail' : 'upload-material',
            'single', 'format' => 'upload-order', default => 'upload-material',
        };
        $nextLabel = match ($nextAnchor) {
            'upload-caption' => 'Isi caption', 'upload-thumbnail' => 'Unggah thumbnail', 'upload-order' => 'Periksa urutan dan kelompok file', default => 'Unggah file',
        };
    @endphp
    <section class="team-surface team-handoff-board" aria-labelledby="team-handoff-title">
        <div class="team-handoff-checks">
            <div class="team-card-header"><div class="studio-page-identity"><x-studio-mark icon="i-frame-check" class="studio-mark-small" /><div><h2 id="team-handoff-title">Kelengkapan serah terima</h2><p>{{ $managed->uploader ? 'Penerima · '.$managed->uploader->name : 'Uploader belum ditetapkan' }}</p></div></div></div>
            <ul aria-label="Syarat sebelum diserahkan">
                <li @class(['is-met' => $managed->stage === 'materials'])><svg aria-hidden="true"><use href="#{{ $managed->stage === 'materials' ? 'i-check' : 'i-timer' }}"/></svg> Produksi selesai <span class="sr-only">{{ $managed->stage === 'materials' ? 'lengkap' : 'belum lengkap' }}</span></li>
                @foreach ($readiness as $key => $check)
                    @if (!in_array($key, ['format', 'storage']) || !$check['met'])
                        <li @class(['is-met' => $check['met']]) title="{{ $check['met'] ? '' : $check['message'] }}"><svg aria-hidden="true"><use href="#{{ $check['met'] ? 'i-check' : 'i-timer' }}"/></svg>{{ $check['label'] }} <span class="sr-only">{{ $check['met'] ? 'lengkap' : 'belum lengkap' }}</span></li>
                    @endif
                @endforeach
            </ul>
        </div>
        <div class="team-handoff-next">
            <h3>Langkah berikutnya</h3>
            @if ($managed->stage === 'production')
                <x-team-action :plan="$drivePackage->contentPlan" :work="$managed" action="produced" label="Simpan progres produksi">
                    <input type="hidden" name="return_to" value="upload">
                    <label class="team-check"><input type="checkbox" name="confirmed" value="1" required> Produksi selesai</label>
                </x-team-action>
            @elseif ($pending->isNotEmpty())
                <p>{{ $pending[$nextCheck]['message'] }}</p>
                <a class="btn primary" href="#{{ $nextAnchor }}" data-drive-jump>{{ $nextLabel }} <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a>
            @elseif (!$managed->uploader?->is_active || $managed->uploader->role !== 'uploader')
                <p>Minta Super Admin menunjuk Uploader aktif sebelum serah terima.</p>
                <a class="btn" href="{{ $drivePackage->contentPlan->teamUrl() }}">Lihat penugasan</a>
            @else
                <p>Materi akan masuk ke My Drive {{ $managed->uploader->name }}.</p>
                <x-team-action :plan="$drivePackage->contentPlan" :work="$managed" action="handoff" label="Serahkan ke Uploader">
                    <input type="hidden" name="material_revision" value="{{ $drivePackage->material_revision }}">
                </x-team-action>
            @endif
            <p data-drive-caption-reminder role="status" hidden>Simpan perubahan caption sebelum menyerahkan materi.</p>
        </div>
    </section>
@elseif ($drivePackage->status === 'ready')
    <div class="team-surface team-drive-revision"><strong>Materi sudah diserahkan.</strong><a class="team-text-link" href="{{ $drivePackage->browserUrl() }}">Buka di My Drive <svg aria-hidden="true"><use href="#i-chevron-right"/></svg></a></div>
@endif
