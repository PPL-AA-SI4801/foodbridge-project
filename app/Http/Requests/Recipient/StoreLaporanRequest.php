<?php

namespace App\Http\Requests\Recipient;

use App\Enums\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreLaporanRequest extends FormRequest
{
    /**
     * Hanya penerima yang boleh melaporkan.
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
            'komentar' => ['required', 'string', 'max:255'],
            'foto_bukti' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'komentar.required' => 'Deskripsi laporan wajib diisi.',
            'foto_bukti.required' => 'Foto bukti wajib diunggah untuk laporan.',
            'foto_bukti.image' => 'Foto harus berupa gambar.',
            'foto_bukti.mimes' => 'Foto harus berformat JPG, JPEG, PNG, atau WEBP.',
            'foto_bukti.max' => 'Ukuran foto maksimal 2 MB.',
        ];
    }
}
