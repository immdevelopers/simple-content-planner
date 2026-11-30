@php
    $accountErrors = old('form_kind') === 'account' ? $errors->getBag('default') : new \Illuminate\Support\MessageBag;
    $accountOld = static function (string $key, $default = '') use ($accountErrors) {
        $value = $accountErrors->any() ? old($key, $default) : $default;
        return is_scalar($value) ? $value : $default;
    };
@endphp
<div class="overlay {{ $accountErrors->any() ? 'open' : '' }}" id="account-modal" data-modal>
    <div class="modal account-modal" role="dialog" aria-modal="true" aria-labelledby="account-modal-title">
        <form method="POST" action="{{ $editingAccount ? route('accounts.update', $editingAccount) : route('accounts.store') }}" id="account-form" data-create-url="{{ route('accounts.store') }}" data-draft-context="{{ $editingAccount ? 'account-'.$editingAccount->id : 'new-account' }}">
            @csrf<input type="hidden" name="_method" value="{{ $editingAccount ? 'PUT' : 'POST' }}" data-method-input><input type="hidden" name="account_id" value="{{ $editingAccount?->id }}">
            <header class="modal-head"><div><span class="dashboard-eyebrow">ANGGOTA WORKSPACE</span><h2 class="modal-title" id="account-modal-title">{{ $editingAccount ? 'Edit akun' : 'Tambah akun' }}</h2><p class="modal-caption">Semua anggota dapat melihat seluruh brand dan konten.</p></div><button class="btn icon-only" type="button" data-close-modal aria-label="Tutup pengaturan akun"><span class="icon"><svg><use href="#i-close"/></svg></span></button></header>
            <div class="modal-body">
                @if ($accountErrors->any())<div class="account-form-errors" role="alert"><strong>Akun belum dapat disimpan.</strong><ul>@foreach ($accountErrors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                <div class="field"><label for="account-name">Nama pengguna</label><input id="account-name" name="name" type="text" value="{{ $accountOld('name', $editingAccount?->name ?? '') }}" maxlength="120" required autocomplete="off"></div>
                <div class="field"><label for="account-email">Email login</label><input id="account-email" name="email" type="email" value="{{ $accountOld('email', $editingAccount?->email ?? '') }}" maxlength="254" required autocomplete="off"></div>
                <div class="field"><label for="account-role">Peran akun</label><select id="account-role" name="role" required>@foreach (\App\Models\User::ROLES as $role => $label)<option value="{{ $role }}" @selected($accountOld('role', $editingAccount?->role ?? 'copywriter') === $role)>{{ $label }}</option>@endforeach</select><p class="field-help">Super Admin mengelola semuanya. Copywriter mengelola planner. PIC Konten mencentang selesai dan menyiapkan Drive. Uploader mengunduh paket siap publish.</p></div>
                <div class="account-password-grid"><div class="field"><label for="account-password">Password <span data-password-optional @if (!$editingAccount) hidden @endif>(opsional)</span></label><input id="account-password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" @if (!$editingAccount) required @endif></div><div class="field"><label for="account-password-confirmation">Ulangi password</label><input id="account-password-confirmation" name="password_confirmation" type="password" minlength="10" maxlength="72" autocomplete="new-password" @if (!$editingAccount) required @endif></div></div>
                <p class="field-help" data-account-password-help>{{ $editingAccount ? 'Kosongkan kedua kolom untuk mempertahankan password. Password baru mengakhiri sesi login akun ini.' : 'Password awal minimal 10 karakter, berisi huruf dan angka.' }}</p>
                <label class="account-active-control"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($accountOld('is_active', $editingAccount?->is_active ?? true))><span><strong>Akun aktif</strong><small>Nonaktifkan untuk menghentikan akses tanpa menghapus data planner.</small></span></label>
                <p class="field-help">Minimal satu Super Admin aktif harus tersedia. Perubahan peran atau status akunmu sendiri dilakukan oleh Super Admin lain.</p>
            </div>
            <footer class="modal-foot"><button class="btn" type="button" data-close-modal>Tutup</button><button class="btn primary" type="submit">Simpan akun</button></footer>
        </form>
    </div>
</div>
