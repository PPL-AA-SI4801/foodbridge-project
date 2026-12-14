<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandleReportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isClosing = $this->input('aksi') === 'tutup';

        return [
            'aksi' => ['required', Rule::in(['proses', 'selesaikan', 'tutup'])],
            'tindak_lanjut' => [
                'nullable',
                'string',
                'max:'.($isClosing ? 235 : 255),
                Rule::requiredIf(fn (): bool => in_array($this->input('aksi'), ['selesaikan', 'tutup'], true)),
            ],
            'blokir_donor' => ['nullable', 'boolean'],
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
            'aksi' => 'aksi penanganan',
            'tindak_lanjut' => 'tindak lanjut',
            'blokir_donor' => 'pilihan blokir donor',
        ];
    }

    /**
     * Get the Indonesian validation messages for report handling.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'aksi.required' => 'Aksi penanganan wajib dipilih.',
            'aksi.in' => 'Aksi penanganan tidak valid.',
            'tindak_lanjut.required' => 'Tindak lanjut wajib diisi.',
            'tindak_lanjut.string' => 'Tindak lanjut harus berupa teks.',
            'tindak_lanjut.max' => 'Tindak lanjut tidak boleh lebih dari :max karakter.',
            'blokir_donor.boolean' => 'Pilihan blokir donor tidak valid.',
        ];
    }
}
