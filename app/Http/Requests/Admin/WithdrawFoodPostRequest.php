<?php

namespace App\Http\Requests\Admin;

use App\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class WithdrawFoodPostRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::Administrator) ?? false;
    }

    /**
     * Normalize input before validation so whitespace-only reasons are rejected.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('alasan_penarikan'))) {
            $this->merge([
                'alasan_penarikan' => trim($this->input('alasan_penarikan')),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'alasan_penarikan' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Get the Indonesian attribute names for validation messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'alasan_penarikan' => 'alasan penarikan',
        ];
    }

    /**
     * Get custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alasan_penarikan.required' => 'Alasan penarikan wajib diisi.',
            'alasan_penarikan.string' => 'Alasan penarikan harus berupa teks.',
            'alasan_penarikan.max' => 'Alasan penarikan maksimal 255 karakter.',
        ];
    }
}
