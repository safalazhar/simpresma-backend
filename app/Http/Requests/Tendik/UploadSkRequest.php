<?php

namespace App\Http\Requests\Tendik;

use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;

class UploadSkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole('tendik');
    }

    public function rules(): array
    {
        return [
            'file_sk' => ['required_without_all:link_sk_konversi,sk_file_name', 'file', 'mimes:pdf', 'max:10240'],
            'link_sk_konversi' => ['nullable', 'url', 'max:2048', new SafeUrl()],
            'sk_file_name' => ['nullable', 'string', 'max:255'],
            'catatan_tendik' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'file_sk.required_without_all' => 'Pilih berkas SK final PDF terlebih dahulu.',
            'file_sk.mimes' => 'SK final harus berformat PDF.',
            'file_sk.max' => 'Ukuran berkas SK final maksimal 10MB.',
        ];
    }
}
