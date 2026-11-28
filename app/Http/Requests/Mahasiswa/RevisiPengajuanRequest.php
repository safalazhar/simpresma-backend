<?php

namespace App\Http\Requests\Mahasiswa;

use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;

class RevisiPengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole('mahasiswa');
    }

    public function rules(): array
    {
        return [
            'nama_tim' => ['nullable', 'string', 'max:150'],
            'no_whatsapp' => ['sometimes', 'string', 'max:20'],
            'nama_lomba' => ['sometimes', 'string', 'max:200'],
            'tingkatan_id' => ['sometimes', 'integer', 'exists:tingkatan_lomba,id'],
            'tingkatan' => ['sometimes', 'string', 'max:200'],
            'tahapan_id' => ['sometimes', 'integer', 'exists:tahapan_lomba,id'],
            'tahapan' => ['sometimes', 'string', 'max:100'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:14'],
            'detail_juara' => ['nullable', 'string', 'max:50'],
            'file_sertifikat' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_sertifikat' => ['nullable', 'url', 'max:500', new SafeUrl()],
            'status_surat_tugas_mahasiswa' => ['nullable', 'boolean'],
            'file_surat_tugas_mahasiswa' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_surat_tugas_mahasiswa' => ['nullable', 'url', 'max:500', new SafeUrl()],
            'status_surat_tugas_dosen' => ['nullable', 'boolean'],
            'file_surat_tugas_dosen' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_surat_tugas_dosen' => ['nullable', 'url', 'max:500', new SafeUrl()],
            'file_poster' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_poster' => ['nullable', 'url', 'max:500', new SafeUrl()],
            'link_sosmed' => ['sometimes', 'url', 'max:500', new SafeUrl()],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
