@extends('layouts.guest')

@section('title', 'Password Baru')

@section('content')
    <h1 class="login-title">Password baru</h1>
    <p class="login-subtitle">Minimal 10 karakter, berisi huruf dan angka.</p>
    @if ($errors->any()) <div class="login-error" role="alert">{{ $errors->first() }}</div> @endif
    <form class="login-form" method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="auth-field"><label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" autocomplete="username" required data-auth-focus>
        </div>
        <div class="auth-field"><label for="password">Password baru</label>
            <input id="password" name="password" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        </div>
        <div class="auth-field"><label for="password_confirmation">Ulangi password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" minlength="10" maxlength="72" autocomplete="new-password" required>
        </div>
        <button class="btn primary" type="submit">Simpan password</button>
        <a class="text-link" href="{{ route('login') }}">Kembali ke login</a>
    </form>
@endsection
