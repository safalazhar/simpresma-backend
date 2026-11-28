<?php

namespace App\Http\Requests\Tendik;

use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;

class FinalisasiPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nilai_per_mk' => ['nullable', 'array'],
            'nilai_per_mk.*.mk_id' => ['required_with:nilai_per_mk', 'integer', 'exists:mata_kuliah,id'],
            'nilai_per_mk.*.huruf_nilai' => ['required_with:nilai_per_mk', 'string', 'max:10'],
            'file_sk' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'sk_file_name' => ['nullable', 'string', 'max:255'],
            'link_sk_konversi' => ['nullable', 'url', 'max:2048', new SafeUrl()],
            'catatan_tendik' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nilai_per_mk.array' => 'Data nilai per mata kuliah harus berupa array.',
            'nilai_per_mk.*.mk_id.exists' => 'Mata kuliah dengan ID yang diberikan tidak ditemukan.',
            'nilai_per_mk.*.huruf_nilai.max' => 'Huruf nilai maksimal 10 karakter.',
            'file_sk.mimes' => 'SK final harus berformat PDF.',
            'file_sk.max' => 'Ukuran SK final maksimal 10MB.',
            'link_sk_konversi.url' => 'Link SK Konversi harus berupa URL yang valid (contoh: https://drive.google.com/...).',
        ];
    }
}
