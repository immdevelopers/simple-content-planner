<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function store(AccountRequest $request): RedirectResponse
    {
        $account = User::create($request->safe()->only(['name', 'email', 'role', 'is_active', 'password']));

        return redirect()->route('brands.index', ['tab' => 'settings'])->with('success', $account->is_active
            ? 'Akun berhasil ditambahkan dan dapat digunakan untuk login.'
            : 'Akun berhasil ditambahkan dalam status nonaktif.');
    }

    public function update(AccountRequest $request, User $account): RedirectResponse
    {
        $securityChanged = false;
        try {
            DB::transaction(function () use ($request, $account, &$securityChanged): void {
                $admins = User::where('role', 'super_admin')->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
                abort_unless(User::find($request->user()->id)?->isSuperAdmin(), 403);
                $account->refresh();
                $data = $request->safe()->only(['name', 'email', 'role', 'is_active']);
                $losingAdmin = $account->role === 'super_admin' && ($data['role'] !== 'super_admin' || ! $request->boolean('is_active'));
                if ($losingAdmin && $admins->count() <= 1) {
                    throw ValidationException::withMessages(['role' => 'Minimal satu Super Admin aktif harus tetap tersedia.']);
                }
                if ($account->is($request->user()) && ($data['role'] !== 'super_admin' || ! $request->boolean('is_active'))) {
                    throw ValidationException::withMessages(['role' => 'Peran dan status akunmu sendiri hanya dapat diubah oleh Super Admin lain.']);
                }
                $oldEmail = $account->email;
                if ($password = $request->validated('password')) {
                    $data['password'] = $password;
                }
                $account->fill($data);
                $securityChanged = $account->isDirty(['password', 'role', 'is_active', 'email']);
                if ($securityChanged) {
                    $account->remember_token = Str::random(60);
                    DB::table('sessions')->where('user_id', $account->id)->delete();
                    DB::table('password_reset_tokens')->whereIn('email', [$oldEmail, $account->email])->delete();
                }
                $account->save();
            }, 5);
        } catch (ValidationException $exception) {
            return redirect()->route('brands.index', ['tab' => 'settings'])
                ->withInput($request->except(['password', 'password_confirmation']))->withErrors($exception->errors());
        }

        if ($securityChanged && $account->is($request->user())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Akun diperbarui. Silakan login kembali dengan email dan password terbaru.');
        }

        return redirect()->route('brands.index', ['tab' => 'settings'])->with('success', 'Akun berhasil diperbarui. Perubahan akses langsung berlaku.');
    }
}
