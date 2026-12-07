<?php

namespace App\Http\Requests\Recipient;

use App\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreUlasanRequest extends FormRequest
{
    /**
     * Hanya penerima yang boleh memberi ulasan.
     * Kepemilikan klaim dan status selesai diperiksa di ClaimFeedbackService.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::Penerima) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'komentar' => ['required', 'string', 'max:255'],
            'foto_bukti' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Rating wajib diisi.',
            'rating.integer' => 'Rating harus berupa angka 1 sampai 5.',
            'rating.min' => 'Rating minimal 1.',
            'rating.max' => 'Rating maksimal 5.',
            'komentar.required' => 'Komentar wajib diisi.',
            'foto_bukti.image' => 'Foto harus berupa gambar.',
            'foto_bukti.mimes' => 'Foto harus berformat JPG, JPEG, PNG, atau WEBP.',
            'foto_bukti.max' => 'Ukuran foto maksimal 2 MB.',
        ];
    }
}
