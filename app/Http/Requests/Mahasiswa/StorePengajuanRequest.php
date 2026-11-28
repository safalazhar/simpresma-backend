<?php

namespace App\Http\Requests\Mahasiswa;

use App\Rules\SafeUrl;
use Illuminate\Foundation\Http\FormRequest;

class StorePengajuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->hasRole('mahasiswa');
    }

    public function rules(): array
    {
        return [
            'nama_tim' => ['nullable', 'string', 'max:150'],
            'jenis' => ['nullable', 'string', 'in:Individu,Kelompok'],
            'no_whatsapp' => ['required', 'string', 'max:20'],
            'nama_lomba' => ['required', 'string', 'max:200'],
            'bidang_id' => ['nullable', 'integer', 'exists:bidang_lomba,id'],
            'bidang' => ['nullable', 'string', 'max:100'],
            'tingkatan_id' => ['required_without:tingkatan', 'integer', 'exists:tingkatan_lomba,id'],
            'tingkatan' => ['required_without:tingkatan_id', 'string', 'max:200'],
            'tahapan_id' => ['required_without:tahapan', 'integer', 'exists:tahapan_lomba,id'],
            'tahapan' => ['required_without:tahapan_id', 'string', 'max:100'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:14'],
            'detail_juara' => ['nullable', 'string', 'max:50'],
            'mata_kuliah_ids' => ['nullable', 'array'],
            'mata_kuliah_ids.*' => ['integer', 'exists:mata_kuliah,id'],

            'file_sertifikat' => ['required_without:link_sertifikat', 'file', 'mimes:pdf', 'max:10240'],
            'link_sertifikat' => ['required_without:file_sertifikat', 'nullable', 'url', 'max:500', new SafeUrl()],

            'status_surat_tugas_mahasiswa' => ['nullable', 'boolean'],
            'file_surat_tugas_mahasiswa' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_surat_tugas_mahasiswa' => ['nullable', 'url', 'max:500', new SafeUrl()],

            'status_surat_tugas_dosen' => ['nullable', 'boolean'],
            'file_surat_tugas_dosen' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'link_surat_tugas_dosen' => ['nullable', 'url', 'max:500', new SafeUrl()],

            'file_poster' => ['required_without:link_poster', 'file', 'mimes:pdf', 'max:10240'],
            'link_poster' => ['required_without:file_poster', 'nullable', 'url', 'max:500', new SafeUrl()],

            'link_sosmed' => ['required', 'url', 'max:500', new SafeUrl()],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->boolean('status_surat_tugas_mahasiswa') && !$this->hasFile('file_surat_tugas_mahasiswa') && !$this->filled('link_surat_tugas_mahasiswa')) {
                $validator->errors()->add('file_surat_tugas_mahasiswa', 'Surat Tugas Mahasiswa (PDF atau tautan) wajib dilengkapi jika memilih Ya.');
            }
            if ($this->boolean('status_surat_tugas_dosen') && !$this->hasFile('file_surat_tugas_dosen') && !$this->filled('link_surat_tugas_dosen')) {
                $validator->errors()->add('file_surat_tugas_dosen', 'Surat Tugas Dosen Pembimbing (PDF atau tautan) wajib dilengkapi jika memilih Ya.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'file_sertifikat.required_without' => 'Dokumen atau tautan sertifikat / bukti tahapan wajib diisi.',
            'file_sertifikat.mimes' => 'Dokumen sertifikat harus berformat PDF.',
            'file_sertifikat.max' => 'Ukuran dokumen sertifikat maksimal 10MB.',
            'link_sertifikat.required_without' => 'Tautan atau file PDF sertifikat wajib diisi.',
            'file_poster.required_without' => 'Dokumen atau tautan poster lomba wajib diisi.',
            'file_poster.mimes' => 'Dokumen poster lomba harus berformat PDF.',
            'file_poster.max' => 'Ukuran poster lomba maksimal 10MB.',
            'link_sosmed.required' => 'Link sosial media lomba wajib diisi.',
            'link_sosmed.url' => 'Format link sosial media lomba tidak valid.',
        ];
    }
}
