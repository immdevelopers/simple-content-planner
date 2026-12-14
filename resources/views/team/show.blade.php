@extends('layouts.app')

@section('content')
@php
    $user = auth()->user();
    $canRead = $user->can('view', $contentPlan);
    $canProduce = !$contentPlan->trashed() && $work?->isAssigned($user, 'producer_id') && in_array($work->stage, ['queued', 'production', 'materials']);
    $roleFields = ['writer_id' => 'Copywriter', 'producer_id' => 'Cam-Edit', 'uploader_id' => 'Uploader'];
    $stage = $contentPlan->teamStage();
    $phase = match ($stage) {
        'brief' => 0, 'queued', 'production', 'materials' => 1, 'ready' => 2, 'published' => 3, default => null,
    };
@endphp
<main class="wrap studio-shell team-task-page">
    <header class="team-section-heading">
        <nav class="team-switch" aria-label="Navigasi tugas"><a class="btn" href="{{ route('brands.index', ['tab'=>'space']) }}">← My Space</a><a class="btn" href="{{ route('brands.index', ['tab' => 'calendar', 'period' => $contentPlan->posting_date->format('Y-m'), 'date' => $contentPlan->posting_date->toDateString(), 'brands' => $contentPlan->brand_id]) }}">Lihat jadwal</a></nav>
        <div class="studio-account-actions">@include('team.notices') <x-theme-toggle /></div>
    </header>
    <div class="team-card team-task-hero team-detail-hero">
        <div class="team-card-header">
            <small>{{ $contentPlan->brand->name }} · {{ $contentPlan->type_label }}</small>
            <span class="team-status" data-stage="{{ $stage }}">{{ \App\Models\TeamWorkflow::LABELS[$stage] }}</span>
        </div>
        <h1>{{ $contentPlan->headline }}</h1>
        <p class="team-detail-deadline"><span><svg aria-hidden="true"><use href="#i-calendar"/></svg>{{ $contentPlan->formatted_schedule }}{{ $contentPlan->posting_time ? ' WIB' : '' }}</span>
        @if ($work?->dueAt())<span>Tenggat tahap {{ $work->dueAt()->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</span>@endif</p>
        @if ($phase !== null)
            <ol class="team-detail-progress" aria-label="Tahap kerja">
                @foreach (['Brief', 'Produksi', 'Tayang'] as $index => $label)
                    <li @class(['is-complete' => $index < $phase]) @if ($index === $phase) aria-current="step" @endif>
                        <span aria-hidden="true">@if ($index < $phase)<svg><use href="#i-check"/></svg>@else {{ $index + 1 }} @endif</span>
                        <strong>{{ $label }}</strong>
                        @if ($index < $phase)<span class="sr-only">selesai</span>@endif
                    </li>
                @endforeach
            </ol>
        @endif
        @if ($work?->revision_reason) <p class="team-revision"><strong>Perlu revisi</strong> {{ $work->revision_reason }}</p> @endif
    </div>
    <div class="team-task-grid">
        @if ($canRead)
        <section class="team-card team-brief-card" aria-label="Isi brief">
            <div class="team-section-heading"><h2>Brief @if ($work?->brief_revision) <small>Versi {{ $work->brief_revision }}</small> @endif</h2></div>
            <div class="rich-content">{!! app(\App\Services\RichTextSanitizer::class)->sanitize($contentPlan->detail_html) ?: '<p>Isi brief belum ditulis.</p>' !!}</div>
            @if ($contentPlan->note_html)<div class="team-brief-notes"><h3>Catatan produksi</h3><div class="rich-content">{!! app(\App\Services\RichTextSanitizer::class)->sanitize($contentPlan->note_html) !!}</div></div>@endif
            <div class="team-switch team-brief-tools">
                <a class="btn" href="{{ route('contents.preview', $contentPlan) }}">Lihat detail dan referensi</a>
                <a class="btn" href="{{ route('contents.pdf.download', $contentPlan) }}">Unduh PDF</a>
                <a class="btn" href="{{ route('contents.print', $contentPlan) }}" target="_blank" rel="noopener">Cetak brief</a>
                <button class="btn" type="button" data-copy="{{ $contentPlan->teamUrl() }}">Salin tautan</button>
            </div>
        </section>
        @endif
        <aside class="team-card team-action-card">
            <h2>Langkah berikutnya</h2>
            @if ($contentPlan->trashed())
                <p>Jadwal diarsipkan. Riwayat aktivitas dan materi tetap tersedia sesuai hak akses.</p>
                @if ($package && $user->can('download', $package))<a class="btn" href="{{ $package->browserUrl() }}">Buka riwayat materi</a>@endif
            @elseif ($canSend)
                @can('update', $contentPlan)
                    <a class="btn" href="{{ route('brands.workspace', ['brand'=>$contentPlan->brand_id, 'year'=>$contentPlan->posting_date->year, 'month'=>$contentPlan->posting_date->month, 'edit_content'=>$contentPlan->id]) }}">Edit brief di Brand</a>
                @endcan
                @if ($needsLegacyPackage)
                    <p>Ada materi lama untuk jadwal ini. Minta Super Admin memilih paket di Penugasan dan tenggat, lalu buka ulang tugas ini.</p>
                    <button class="btn" type="button" data-copy="{{ $contentPlan->teamUrl() }}">Salin tautan untuk Super Admin</button>
                @else
                <x-team-action :plan="$contentPlan" :work="$work" action="send" label="Kirim ke produksi">
                    <label>Cam-Edit<select name="producer_id" required><option value="">Pilih Cam-Edit</option>@foreach ($members->get('pic', []) as $member)<option value="{{ $member->id }}" @selected((int) old('producer_id', $work->producer_id) === $member->id)>{{ $member->name }}</option>@endforeach</select></label>
                    <label>Uploader<select name="uploader_id" required><option value="">Pilih Uploader</option>@foreach ($members->get('uploader', []) as $member)<option value="{{ $member->id }}" @selected((int) old('uploader_id', $work->uploader_id ?? $contentPlan->brand->default_uploader_id) === $member->id)>{{ $member->name }}</option>@endforeach</select></label>
                    <label class="team-check"><input type="checkbox" name="confirmed" value="1" required> Brief siap dikirim</label>
                </x-team-action>
                @endif
            @elseif ($canProduce)
                @if ($work->stage === 'queued')
                    <x-team-action :plan="$contentPlan" :work="$work" action="start" label="Mulai produksi" />
                @elseif ($work->stage === 'production')
                    <x-team-action :plan="$contentPlan" :work="$work" action="produced" label="Simpan progres produksi">
                        <label class="team-check"><input type="checkbox" name="confirmed" value="1" required> Produksi selesai</label>
                    </x-team-action>
                @endif
                @if (in_array($work->stage, ['production', 'materials']))
                    @if ($package)<a class="btn {{ $work->stage === 'materials' ? 'primary' : '' }}" href="{{ $package->preparationUrl() }}">Buka Upload Konten</a>
                    @elseif ($needsLegacyPackage)<p>Minta Super Admin memilih paket lama di Penugasan dan tenggat sebelum melanjutkan upload.</p>
                    @else<x-team-action :plan="$contentPlan" :work="$work" action="package" label="Siapkan materi" :primary="$work->stage === 'materials'" />@endif
                @endif
                <details><summary>Kembalikan brief untuk revisi</summary>
                    <x-team-action :plan="$contentPlan" :work="$work" action="brief_revision" label="Kembalikan brief" :primary="false">
                        <label>Yang perlu diperjelas<textarea name="reason" maxlength="1500" required>{{ old('reason') }}</textarea></label>
                    </x-team-action>
                </details>
            @elseif ($package && $user->can('view', $package))
                <p>{{ $work->stage === 'published' ? 'Semua platform sudah tercatat tayang.' : 'Buka file, caption, dan konfirmasi tayang di My Drive.' }}</p>
                <a class="btn primary" href="{{ $package->browserUrl() }}">Buka My Drive</a>
            @else
                <p class="team-muted">{{ $work?->responsibility() ? 'Tim sedang mengerjakan tahap ini.' : 'Tetapkan penanggung jawab untuk melanjutkan.' }}</p>
            @endif
        </aside>
    </div>
    @if ($canAssign || $events?->count())
        <section class="team-card team-admin">
            <h2>Pengelolaan tugas</h2>
            @if ($canAssign && $work?->stage !== 'published')
            <details @if (!$work) open @endif><summary>Penugasan dan tenggat</summary>
                <x-team-action :plan="$contentPlan" :work="$work" action="assign" label="Simpan penugasan">
                    <div class="team-form-grid">
                        @foreach ($roleFields as $field => $roleLabel)
                        <label>{{ $roleLabel }}<select name="{{ $field }}"><option value="">Belum ditugaskan</option>@foreach ($members->get(\App\Models\TeamWorkflow::ROLES[$field], []) as $member)<option value="{{ $member->id }}" @selected((int) old($field, $work?->{$field}) === $member->id)>{{ $member->name }}</option>@endforeach</select></label>
                        @endforeach
                        <label>Tenggat brief (WIB)<input type="datetime-local" name="brief_due_at" value="{{ $work?->brief_due_auto ? '' : $work?->brief_due_at?->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}"><small>{{ $work?->brief_due_at && $work->brief_due_auto === null ? 'Nilai lama dipertahankan. ' : '' }}Kosongkan untuk H−2 otomatis.</small></label>
                        <label>Tenggat produksi (WIB)<input type="datetime-local" name="production_due_at" value="{{ $work?->production_due_auto ? '' : $work?->production_due_at?->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}"><small>{{ $work?->production_due_at && $work->production_due_auto === null ? 'Nilai lama dipertahankan. ' : '' }}Kosongkan untuk H−1 otomatis.</small></label>
                        @if ($legacyPackages->isNotEmpty())
                        <label>Paket lama<select name="package_id"><option value="">Pilih paket bila akan dipakai kembali</option>@foreach ($legacyPackages as $legacy)<option value="{{ $legacy->id }}">{{ $legacy->title }} · {{ $legacy->status === 'ready' ? 'Siap' : 'Draft' }} · #{{ $legacy->id }}</option>@endforeach</select></label>
                        @endif
                    </div>
                </x-team-action>
            </details>
            @endif
            @if ($canAssign && $work && $work->stage !== 'published')
            <details><summary>Ubah jadwal tayang</summary>
                <x-team-action :plan="$contentPlan" :work="$work" action="schedule" label="Simpan jadwal">
                    <div class="team-form-grid"><label>Tanggal<input type="date" name="posting_date" value="{{ old('posting_date', $contentPlan->posting_date->toDateString()) }}" required></label><label>Jam (WIB)<input type="time" name="posting_time" value="{{ old('posting_time', substr($contentPlan->posting_time ?? '', 0, 5)) }}" @required($work->stage !== 'brief')></label></div>
                    <label class="team-check"><input type="checkbox" name="confirm_manual_deadlines" value="1"> Pertahankan tenggat manual jika melewati jadwal baru.</label>
                </x-team-action>
            </details>
            @endif
            @if ($canAssign && $work?->publications)
            <details><summary>Koreksi catatan tayang</summary>
                <x-team-action :plan="$contentPlan" :work="$work" action="correct_publication" label="Koreksi catatan" :primary="false">
                    <label>Platform<select name="platform">@foreach ($work->publications as $platform => $record)<option value="{{ $platform }}">{{ config('drive.platforms')[$platform] ?? $platform }}</option>@endforeach</select></label>
                    <label>Alasan<textarea name="reason" maxlength="1500" required></textarea></label>
                </x-team-action>
            </details>
            @endif
            @if ($events?->count())
                <details><summary>Riwayat aktivitas</summary><ol class="team-history">
                    @foreach ($events as $event)
                        @php($eventData = json_decode($event->data, true))
                        <li><strong>{{ \App\Models\TeamWorkflow::EVENT_LABELS[$event->action] ?? $event->action }}</strong> · {{ $event->name ?? 'Akun lama' }} · {{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB
                            @if (($eventData['reason'] ?? $eventData['revision_reason'] ?? null))<p>{{ $eventData['reason'] ?? $eventData['revision_reason'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>{{ $events->links() }}</details>
            @endif
        </section>
    @endif
</main>
@endsection
