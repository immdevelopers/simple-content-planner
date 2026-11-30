<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\PasswordByteLimit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends PlannerFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['form_kind' => 'account']);
        foreach (['name', 'email'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'email' ? mb_strtolower($value) : $value]);
            }
        }
        if ($this->route('account') instanceof User) {
            $this->merge(['account_id' => $this->route('account')->id, '_method' => 'PUT']);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users')->ignore($this->route('account'))],
            'role' => ['required', 'string', Rule::in(array_keys(User::ROLES))],
            'is_active' => ['required', 'boolean'],
            'password' => [$this->route('account') ? 'nullable' : 'required', 'string', 'confirmed', 'max:72', new PasswordByteLimit, Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama pengguna wajib diisi.',
            'email.required' => 'Email login wajib diisi.',
            'email.unique' => 'Email sudah dipakai akun lain.',
            'role.in' => 'Pilih salah satu peran yang tersedia.',
            'password.required' => 'Password awal wajib diisi.',
            'password.confirmed' => 'Konfirmasi password belum sama.',
            'password.min' => 'Password minimal 10 karakter, berisi huruf dan angka.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route('brands.index', ['tab' => 'settings']);
    }
}
