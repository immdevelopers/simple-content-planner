<article class="calendar-popup-content">
    <div class="calendar-popup-brand"><span class="calendar-popup-avatar">@if ($contentPlan->brand->logo_path)<img src="{{ $contentPlan->brand->logoUrl() }}" alt="">@else{{ $contentPlan->brand->initials() }}@endif</span><div><span>{{ $contentPlan->brand->name }}</span><small>{{ $contentPlan->type_label }}@if ($contentPlan->platforms['instagram'] ?? false) · Instagram @endif @if ($contentPlan->platforms['tiktok'] ?? false) · TikTok @endif</small></div></div>
    <h3 class="calendar-popup-headline">{{ $contentPlan->headline }}</h3>
    <dl class="calendar-popup-summary">
        <div><dt>Jadwal posting</dt><dd>{{ $contentPlan->posting_date->locale('id')->translatedFormat('l, d F Y') }}<small>{{ $contentPlan->posting_time ? substr((string) $contentPlan->posting_time, 0, 5).' WIB' : 'Jam belum ditentukan' }}</small></dd></div>
        <div><dt>Status produksi</dt><dd>{{ $contentPlan->is_made ? 'Sudah dibuat' : 'Belum dibuat' }}</dd></div>
        <div><dt>Media pendukung</dt><dd>{{ $contentPlan->images->count() }} gambar</dd></div>
    </dl>
    <section class="calendar-popup-section"><h4>Detail / script</h4><div class="calendar-popup-rich rich-content">@if ($detailHtml){!! $detailHtml !!}@else<p class="calendar-popup-empty">Belum ada detail atau script.</p>@endif</div></section>
    <section class="calendar-popup-section"><h4>Catatan produksi</h4><div class="calendar-popup-rich rich-content">@if ($noteHtml){!! $noteHtml !!}@else<p class="calendar-popup-empty">Belum ada catatan produksi.</p>@endif</div></section>
    <section class="calendar-popup-section"><h4>Media pendukung</h4>
        @if ($contentPlan->images->isNotEmpty())
            <div class="calendar-popup-media">@foreach ($contentPlan->images as $image)<figure><a href="{{ $image->displayUrl() }}" target="_blank" rel="noopener noreferrer" aria-label="Lihat {{ $image->original_name }}"><img src="{{ $image->displayUrl() }}" alt="{{ $image->original_name }}" loading="lazy" decoding="async"></a><figcaption>{{ $image->original_name }}</figcaption><a class="btn" href="{{ $image->downloadUrl() }}">Download gambar</a></figure>@endforeach</div>
        @else<p class="calendar-popup-empty">Belum ada gambar pendukung.</p>@endif
    </section>
    @if ($documentUrl)<section class="calendar-popup-section"><h4>Dokumen</h4><a class="calendar-popup-document" href="{{ $documentUrl }}" target="_blank" rel="noopener noreferrer">Buka dokumen pendukung di tab baru<span>{{ $documentUrl }}</span></a></section>@endif
</article>
