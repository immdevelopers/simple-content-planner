<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

abstract class PlannerFormRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            parent::failedValidation($validator);
        }

        // Flash the prepared form, including its server-resolved edit context.
        throw new ValidationException($validator, redirect()->to($this->getRedirectUrl())
            ->withInput($this->except(['logo', 'images', 'password', 'password_confirmation']))
            ->withErrors($validator, $this->errorBag));
    }
}
