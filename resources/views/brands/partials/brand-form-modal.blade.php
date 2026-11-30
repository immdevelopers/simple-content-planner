@php
    $editingBrand = old('_method') === 'PUT' ? $brands->firstWhere('id', filter_var(old('brand_id'), FILTER_VALIDATE_INT)) : null;
    $editingLogoUrl = $editingBrand?->logoUrl();
    $removingLogo = $editingBrand && old('remove_logo') === '1';
@endphp
<div class="overlay {{ $errors->any() && !in_array(old('form_kind'), ['account', 'drive'], true) ? 'open' : '' }}" id="brand-modal" data-modal>
    <div class="modal modal-small" role="dialog" aria-modal="true" aria-labelledby="brand-modal-title">
        <form method="POST" action="{{ $editingBrand ? route('brands.update', $editingBrand) : route('brands.store') }}" enctype="multipart/form-data" id="brand-form" data-create-url="{{ route('brands.store') }}" data-draft-context="{{ $editingBrand ? 'brand-'.$editingBrand->id : 'new-brand' }}" data-original-logo-url="{{ $editingLogoUrl }}">
            @csrf
            <input type="hidden" name="_method" value="{{ $editingBrand ? 'PUT' : 'POST' }}" data-method-input>
            <div class="modal-head">
                <div>
                    <h2 class="modal-title" id="brand-modal-title">{{ $editingBrand ? 'Edit brand' : 'Tambah brand' }}</h2>
                    <p class="modal-caption">Nama dan foto profil brand.</p>
                    <p class="modal-draft-note">Draft tetap tersimpan saat form ditutup selama halaman belum dimuat ulang.</p>
                </div>
                <button class="btn icon-only" type="button" data-close-modal aria-label="Tutup">
                    <span class="icon"><svg><use href="#i-close"/></svg></span>
                </button>
            </div>
            <div class="modal-body">
                <div class="brand-logo-editor">
                    <label class="upload {{ $editingLogoUrl ? 'has-image' : '' }} {{ $removingLogo ? 'is-removing' : '' }}" for="brand-logo" role="button" tabindex="0" aria-controls="brand-logo" aria-label="Pilih logo brand">
                        <span class="upload-empty"><span class="icon"><svg><use href="#i-camera"/></svg></span>Pilih logo</span>
                        <img @if ($editingLogoUrl) src="{{ $editingLogoUrl }}" @endif data-upload-preview alt="Preview logo brand">
                    </label>
                    <p class="field-help" data-brand-logo-help>JPG, PNG, atau WebP. Maksimal 2 MB.</p>
                    <button class="btn {{ $removingLogo ? '' : 'danger' }} brand-logo-remove" type="button" data-remove-brand-logo @if (!$editingLogoUrl) hidden @endif>
                        {{ $removingLogo ? 'Batalkan hapus' : 'Hapus logo' }}
                    </button>
                </div>
                <input class="hidden-input" id="brand-logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp" data-preview-input>
                <input name="remove_logo" type="hidden" value="{{ $removingLogo ? '1' : '0' }}" data-remove-logo-input>
                <div class="field">
                    <label for="brand-name">Nama brand</label>
                    <input id="brand-name" name="name" type="text" maxlength="120" value="{{ is_string(old('name')) ? old('name') : '' }}" required>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn" type="button" data-close-modal>Tutup</button>
                <button class="btn primary" type="submit">Simpan</button>
            </div>
        </form>
    </div>
</div>
