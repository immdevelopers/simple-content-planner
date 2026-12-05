@if ($work && $work->isAssigned(auth()->user(), 'uploader_id') && in_array($work->stage, ['ready', 'published']))
<section class="drive-surface team-publish team-reader-confirm" id="konfirmasi-tayang" aria-labelledby="team-publish-title">
    <div class="team-card-header"><h3 id="team-publish-title">Konfirmasi tayang</h3><span class="team-status" data-stage="{{ $work->stage }}">{{ count($work->publications ?? []) }} dari {{ count($drivePackage->platforms) }} platform tayang</span></div>
    @if ($work->stage !== 'published')<p>Setelah konten diposting di media sosial, centang platformnya dan simpan konfirmasi.</p>@endif
    <div class="team-platform-list">
    @foreach ($drivePackage->platforms as $platform)
        @php($name = config('drive.platforms')[$platform] ?? $platform)
        @php($record = $work->publications[$platform] ?? null)
        @if ($record)
            <p class="team-published">✓ {{ $name }} · {{ \Illuminate\Support\Carbon::parse($record['at'])->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB
                @if ($record['url']) <a href="{{ $record['url'] }}" rel="noopener noreferrer" target="_blank">Buka postingan</a> @endif
            </p>
        @else
            <div class="team-platform-item">
            <x-team-action :plan="$drivePackage->contentPlan" :work="$work" action="publish" :label="'Simpan konfirmasi '.$name">
                <input type="hidden" name="platform" value="{{ $platform }}">
                <label class="team-check"><input type="checkbox" name="confirmed" value="1" required> Sudah tayang di {{ $name }}</label>
                <details><summary>Tambahkan tautan (opsional)</summary><label>Tautan postingan<input type="url" name="published_url" maxlength="2048" placeholder="https://"></label></details>
            </x-team-action>
            </div>
        @endif
    @endforeach
    </div>
    @if ($work->stage === 'ready' && !$work->publications)
    <details><summary>Minta perbaikan materi</summary>
        <x-team-action :plan="$drivePackage->contentPlan" :work="$work" action="asset_revision" label="Kembalikan ke Cam-Edit" :primary="false">
            <label>Yang perlu diperbaiki<textarea name="reason" maxlength="1500" required>{{ old('reason') }}</textarea></label>
        </x-team-action>
    </details>
    @endif
</section>
@endif
