<?php

namespace App\Services;

use App\Events\PengajuanStatusChanged;
use App\Models\BidangLomba;
use App\Models\BidangMataKuliah;
use App\Models\MataKuliah;
use App\Models\Pengajuan;
use App\Models\PengajuanHistory;
use App\Models\PengajuanMataKuliah;
use App\Models\TahapanLomba;
use App\Models\TingkatanLomba;
use App\Models\User;
use App\Models\VerifikatorProdi;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PengajuanService
{
    public function __construct(
        protected MatriksService $matriksService
    ) {}

    public function submit(array $data, User $mahasiswa): Pengajuan
    {
        if (!$mahasiswa->prodi_id) {
            throw ValidationException::withMessages([
                'prodi_id' => ['Akun mahasiswa belum memiliki program studi yang terdaftar.'],
            ]);
        }

        $namaLomba = $this->sanitizeText($data['nama_lomba']);

        $isDuplicate = Pengajuan::where('user_id', $mahasiswa->id)
            ->where('nama_lomba', $namaLomba)
            ->whereIn('status', ['pending', 'diterima'])
            ->exists();

        if ($isDuplicate) {
            throw ValidationException::withMessages([
                'nama_lomba' => ['Pengajuan untuk nama lomba ini masih dalam proses aktif (status pending atau diterima).'],
            ]);
        }

        $tingkatanId = $this->resolveTingkatanId($data);
        $tahapanId = $this->resolveTahapanId($data);
        $bidangId = $this->resolveOptionalBidangId($data);

        $matriks = $this->matriksService->snapshot($tingkatanId, $tahapanId);
        $hasConversion = $matriks && $matriks->min_sks !== null && $matriks->max_sks !== null;

        $mataKuliahs = collect();
        if (!empty($data['mata_kuliah_ids']) && is_array($data['mata_kuliah_ids'])) {
            if (!$bidangId) {
                throw ValidationException::withMessages([
                    'bidang_id' => ['Bidang lomba wajib dipilih jika menyertakan mata kuliah saat pengajuan.'],
                ]);
            }
            $maxAllowedSks = $hasConversion ? (int) $matriks->max_sks : 0;
            $mataKuliahs = $this->validateMataKuliah(
                $data['mata_kuliah_ids'],
                $bidangId,
                (int) $mahasiswa->prodi_id,
                $maxAllowedSks
            );
        }

        return DB::transaction(function () use ($data, $mahasiswa, $namaLomba, $tingkatanId, $tahapanId, $bidangId, $matriks, $hasConversion, $mataKuliahs) {
            $fileSertifikat = $this->storePdfIfUploaded($data['file_sertifikat'] ?? null, $mahasiswa->id, 'sertifikat');
            $fileStMhs = $this->storePdfIfUploaded($data['file_surat_tugas_mahasiswa'] ?? null, $mahasiswa->id, 'surat_mahasiswa');
            $fileStDsn = $this->storePdfIfUploaded($data['file_surat_tugas_dosen'] ?? null, $mahasiswa->id, 'surat_dosen');
            $filePoster = $this->storePdfIfUploaded($data['file_poster'] ?? null, $mahasiswa->id, 'poster');

            $namaTim = $this->sanitizeText($data['nama_tim'] ?? null);
            $jenis = !empty($data['jenis'])
                ? $this->sanitizeText($data['jenis'])
                : (!empty($namaTim) ? 'Kelompok' : 'Individu');

            $pengajuan = Pengajuan::create([
                'user_id' => $mahasiswa->id,
                'prodi_id' => $mahasiswa->prodi_id,
                'nama_tim' => $namaTim,
                'jenis' => $jenis,
                'no_whatsapp' => trim($data['no_whatsapp']),
                'nama_lomba' => $namaLomba,
                'bidang_id' => $bidangId,
                'tingkatan_id' => $tingkatanId,
                'tahapan_id' => $tahapanId,
                'semester' => $data['semester'] ?? null,
                'detail_juara' => $this->sanitizeText($data['detail_juara'] ?? null),
                'snapshot_min_sks' => $hasConversion ? $matriks->min_sks : null,
                'snapshot_max_sks' => $hasConversion ? $matriks->max_sks : null,
                'snapshot_rentang_sks' => $matriks ? $matriks->sks_display : '-',
                'snapshot_huruf_nilai' => $hasConversion ? $matriks->huruf_nilai : null,
                'link_sertifikat' => isset($data['link_sertifikat']) ? trim($data['link_sertifikat']) : null,
                'file_sertifikat' => $fileSertifikat,
                'status_surat_tugas_mahasiswa' => !empty($data['link_surat_tugas_mahasiswa']) || !empty($fileStMhs)
                    ? true
                    : (bool) ($data['status_surat_tugas_mahasiswa'] ?? false),
                'link_surat_tugas_mahasiswa' => isset($data['link_surat_tugas_mahasiswa']) ? trim($data['link_surat_tugas_mahasiswa']) : null,
                'file_surat_tugas_mahasiswa' => $fileStMhs,
                'status_surat_tugas_dosen' => !empty($data['link_surat_tugas_dosen']) || !empty($fileStDsn)
                    ? true
                    : (bool) ($data['status_surat_tugas_dosen'] ?? false),
                'link_surat_tugas_dosen' => isset($data['link_surat_tugas_dosen']) ? trim($data['link_surat_tugas_dosen']) : null,
                'file_surat_tugas_dosen' => $fileStDsn,
                'link_poster' => isset($data['link_poster']) ? trim($data['link_poster']) : null,
                'file_poster' => $filePoster,
                'link_sosmed' => isset($data['link_sosmed']) ? trim($data['link_sosmed']) : null,
                'keterangan' => $this->sanitizeText($data['keterangan'] ?? null),
                'status' => 'pending',
            ]);

            foreach ($mataKuliahs as $mk) {
                PengajuanMataKuliah::create([
                    'pengajuan_id' => $pengajuan->id,
                    'mata_kuliah_id' => $mk->id,
                    'sks_snapshot' => $mk->sks,
                    'huruf_nilai' => null,
                ]);
            }

            $this->recordHistory($pengajuan->id, 'pending', null, $mahasiswa->id);

            return $pengajuan->load(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'mahasiswa', 'histories']);
        });
    }

    public function revisi(Pengajuan $pengajuan, array $data, User $mahasiswa): Pengajuan
    {
        if ($pengajuan->user_id !== $mahasiswa->id) {
            abort(403, 'Akses ditolak. Anda tidak berhak merevisi pengajuan ini.');
        }

        if ($pengajuan->status !== 'ditolak') {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengajuan dengan status ditolak (Perlu Perbaikan) yang dapat direvisi.'],
            ]);
        }

        $tingkatanId = isset($data['tingkatan_id']) || isset($data['tingkatan'])
            ? $this->resolveTingkatanId($data)
            : $pengajuan->tingkatan_id;

        $tahapanId = isset($data['tahapan_id']) || isset($data['tahapan'])
            ? $this->resolveTahapanId($data)
            : $pengajuan->tahapan_id;

        $matriks = $this->matriksService->snapshot($tingkatanId, $tahapanId);
        $hasConversion = $matriks && $matriks->min_sks !== null && $matriks->max_sks !== null;

        return DB::transaction(function () use ($pengajuan, $data, $mahasiswa, $tingkatanId, $tahapanId, $matriks, $hasConversion) {
            $updates = [
                'nama_tim' => array_key_exists('nama_tim', $data) ? $this->sanitizeText($data['nama_tim']) : $pengajuan->nama_tim,
                'no_whatsapp' => isset($data['no_whatsapp']) ? trim($data['no_whatsapp']) : $pengajuan->no_whatsapp,
                'nama_lomba' => isset($data['nama_lomba']) ? $this->sanitizeText($data['nama_lomba']) : $pengajuan->nama_lomba,
                'tingkatan_id' => $tingkatanId,
                'tahapan_id' => $tahapanId,
                'semester' => $data['semester'] ?? $pengajuan->semester,
                'detail_juara' => array_key_exists('detail_juara', $data) ? $this->sanitizeText($data['detail_juara']) : $pengajuan->detail_juara,
                'snapshot_min_sks' => $hasConversion ? $matriks->min_sks : null,
                'snapshot_max_sks' => $hasConversion ? $matriks->max_sks : null,
                'snapshot_rentang_sks' => $matriks ? $matriks->sks_display : '-',
                'snapshot_huruf_nilai' => $hasConversion ? $matriks->huruf_nilai : null,
                'link_sosmed' => isset($data['link_sosmed']) ? trim($data['link_sosmed']) : $pengajuan->link_sosmed,
                'keterangan' => array_key_exists('keterangan', $data) ? $this->sanitizeText($data['keterangan']) : $pengajuan->keterangan,
                'status' => 'pending',
                'feedback_verifikator' => null,
                'verifikator_id' => null,
                'verified_at' => null,
            ];

            if (!empty($updates['nama_tim'])) {
                $updates['jenis'] = 'Kelompok';
            }

            foreach ([
                'sertifikat' => 'file_sertifikat',
                'surat_mahasiswa' => 'file_surat_tugas_mahasiswa',
                'surat_dosen' => 'file_surat_tugas_dosen',
                'poster' => 'file_poster',
            ] as $folder => $field) {
                if (($data[$field] ?? null) instanceof UploadedFile) {
                    $this->deleteStoredFileIfExists($pengajuan->{$field});
                    $updates[$field] = $this->storePdfIfUploaded($data[$field], $mahasiswa->id, $folder);
                }
            }

            foreach ([
                'link_sertifikat',
                'link_surat_tugas_mahasiswa',
                'link_surat_tugas_dosen',
                'link_poster',
            ] as $linkField) {
                if (isset($data[$linkField])) {
                    $updates[$linkField] = trim($data[$linkField]);
                }
            }

            if (array_key_exists('status_surat_tugas_mahasiswa', $data)) {
                $updates['status_surat_tugas_mahasiswa'] = (bool) $data['status_surat_tugas_mahasiswa'];
            }
            if (array_key_exists('status_surat_tugas_dosen', $data)) {
                $updates['status_surat_tugas_dosen'] = (bool) $data['status_surat_tugas_dosen'];
            }

            $pengajuan->update($updates);
            $this->recordHistory($pengajuan->id, 'pending', 'Pengajuan direvisi dan dikirim ulang oleh mahasiswa.', $mahasiswa->id);

            $fresh = $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'mahasiswa', 'histories']);
            event(new PengajuanStatusChanged($fresh, 'pending', $mahasiswa));

            return $fresh;
        });
    }

    public function validateMataKuliah(
        array $mkIds,
        int $bidangId,
        int $prodiId,
        int $maxSks = 0
    ): Collection {
        if (empty($mkIds)) {
            return new Collection();
        }

        $uniqueMkIds = array_unique($mkIds);
        if (count($uniqueMkIds) !== count($mkIds)) {
            throw ValidationException::withMessages([
                'mata_kuliah_ids' => ['Terdapat mata kuliah yang duplikat dalam pilihan.'],
            ]);
        }

        $validMkIds = BidangMataKuliah::where('bidang_id', $bidangId)
            ->where('is_active', 1)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', $prodiId)->where('is_active', 1))
            ->pluck('mata_kuliah_id')
            ->map(fn ($id) => (int) $id)
            ->toArray();

        foreach ($mkIds as $mkId) {
            if (!in_array((int) $mkId, $validMkIds, true)) {
                throw ValidationException::withMessages([
                    'mata_kuliah_ids' => ['Satu atau lebih mata kuliah yang dipilih tidak sesuai dengan bidang lomba dan program studi mahasiswa.'],
                ]);
            }
        }

        $mataKuliahs = MataKuliah::whereIn('id', $mkIds)->get();
        $totalSks = $mataKuliahs->sum('sks');

        if ($maxSks === 0 && $totalSks > 0) {
            throw ValidationException::withMessages([
                'mata_kuliah_ids' => ['Tahapan lomba ini tidak menyediakan konversi SKS (hanya pencatatan portofolio/SKPI). Tidak dapat memilih mata kuliah.'],
            ]);
        }

        if ($maxSks > 0 && $totalSks > $maxSks) {
            throw ValidationException::withMessages([
                'mata_kuliah_ids' => ["Total SKS mata kuliah yang dipilih ({$totalSks} SKS) melebihi batas maksimum konversi ({$maxSks} SKS)."],
            ]);
        }

        return $mataKuliahs;
    }

    public function terima(Pengajuan $pengajuan, User $verifikator, array|string|null $input = null): Pengajuan
    {
        $this->validateVerifikatorScope($verifikator, (int) $pengajuan->prodi_id);

        if ($pengajuan->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengajuan dengan status pending yang dapat diverifikasi.'],
            ]);
        }

        $data = is_array($input) ? $input : ['feedback_verifikator' => $input];
        $bidangId = $this->resolveOptionalBidangId($data) ?? $pengajuan->bidang_id;

        if (!$bidangId) {
            throw ValidationException::withMessages([
                'bidang_id' => ['Bidang wajib dipilih untuk menyetujui pengajuan.'],
            ]);
        }

        $matriks = $this->matriksService->snapshot((int) $pengajuan->tingkatan_id, (int) $pengajuan->tahapan_id);
        $hasConversion = $matriks && $matriks->min_sks !== null && $matriks->max_sks !== null;
        $feedback = !empty($data['feedback_verifikator'])
            ? $this->sanitizeText($data['feedback_verifikator'])
            : 'Pengajuan telah diperiksa dan disetujui oleh Dosen Verifikator.';

        $pengajuan->update([
            'status' => 'diterima',
            'bidang_id' => $bidangId,
            'snapshot_min_sks' => $hasConversion ? $matriks->min_sks : $pengajuan->snapshot_min_sks,
            'snapshot_max_sks' => $hasConversion ? $matriks->max_sks : $pengajuan->snapshot_max_sks,
            'snapshot_rentang_sks' => $matriks ? $matriks->sks_display : ($pengajuan->snapshot_rentang_sks ?? '-'),
            'snapshot_huruf_nilai' => $hasConversion ? $matriks->huruf_nilai : $pengajuan->snapshot_huruf_nilai,
            'feedback_verifikator' => $feedback,
            'verifikator_id' => $verifikator->id,
            'verified_at' => now(),
        ]);

        $this->recordHistory($pengajuan->id, 'diterima', $feedback, $verifikator->id);

        $fresh = $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'verifikator', 'mahasiswa', 'histories']);
        event(new PengajuanStatusChanged($fresh, 'diterima', $verifikator));

        return $fresh;
    }

    public function tolak(Pengajuan $pengajuan, User $verifikator, string $feedback): Pengajuan
    {
        $this->validateVerifikatorScope($verifikator, (int) $pengajuan->prodi_id);

        if ($pengajuan->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengajuan dengan status pending yang dapat diverifikasi.'],
            ]);
        }

        $cleanFeedback = $this->sanitizeText($feedback);
        if (!$cleanFeedback) {
            throw ValidationException::withMessages([
                'feedback_verifikator' => ['Feedback atau alasan penolakan wajib diisi jika menolak pengajuan.'],
            ]);
        }

        $pengajuan->update([
            'status' => 'ditolak',
            'feedback_verifikator' => $cleanFeedback,
            'verifikator_id' => $verifikator->id,
            'verified_at' => now(),
        ]);

        $this->recordHistory($pengajuan->id, 'ditolak', $cleanFeedback, $verifikator->id);

        $fresh = $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'verifikator', 'mahasiswa', 'histories']);
        event(new PengajuanStatusChanged($fresh, 'ditolak', $verifikator));

        return $fresh;
    }

    public function pilihMataKuliah(Pengajuan $pengajuan, User $mahasiswa, array $mkInputs): Pengajuan
    {
        if ($pengajuan->user_id !== $mahasiswa->id) {
            abort(403, 'Akses ditolak. Anda tidak berhak memilih mata kuliah untuk pengajuan ini.');
        }

        if ($pengajuan->status !== 'diterima') {
            throw ValidationException::withMessages([
                'status' => ['Mata kuliah hanya dapat dipilih setelah pengajuan disetujui Verifikator.'],
            ]);
        }

        if (!$pengajuan->bidang_id) {
            throw ValidationException::withMessages([
                'bidang_id' => ['Pengajuan belum memiliki bidang lomba yang ditetapkan Verifikator.'],
            ]);
        }

        if (empty($mkInputs)) {
            throw ValidationException::withMessages([
                'mata_kuliah' => ['Pilih minimal satu mata kuliah.'],
            ]);
        }

        $resolvedIds = [];
        foreach ($mkInputs as $item) {
            if (is_numeric($item)) {
                $resolvedIds[] = (int) $item;
                continue;
            }

            $label = trim((string) $item);
            $mk = MataKuliah::where('prodi_id', $pengajuan->prodi_id)
                ->where('is_active', 1)
                ->where(function ($q) use ($label) {
                    $q->where('nama_mk', $label)
                        ->orWhere('kode_mk', $label);
                    if (str_contains($label, ' - ')) {
                        [$code, $name] = array_map('trim', explode(' - ', $label, 2));
                        $q->orWhere(fn ($sub) => $sub->where('kode_mk', $code)->where('nama_mk', $name))
                            ->orWhere('nama_mk', $name);
                    }
                })
                ->first();

            if (!$mk) {
                throw ValidationException::withMessages([
                    'mata_kuliah' => ["Mata kuliah '{$label}' tidak ditemukan pada program studi Anda."],
                ]);
            }

            $resolvedIds[] = $mk->id;
        }

        $uniqueIds = array_values(array_unique($resolvedIds));
        if (count($uniqueIds) !== count($resolvedIds)) {
            throw ValidationException::withMessages([
                'mata_kuliah' => ['Terdapat mata kuliah yang duplikat dalam pilihan.'],
            ]);
        }

        $validMkIds = BidangMataKuliah::where('bidang_id', $pengajuan->bidang_id)
            ->where('is_active', 1)
            ->whereHas('mataKuliah', fn ($q) => $q->where('prodi_id', $pengajuan->prodi_id)->where('is_active', 1))
            ->pluck('mata_kuliah_id')
            ->map(fn ($id) => (int) $id)
            ->toArray();

        foreach ($uniqueIds as $mkId) {
            if (!in_array($mkId, $validMkIds, true)) {
                throw ValidationException::withMessages([
                    'mata_kuliah' => ['Satu atau lebih mata kuliah yang dipilih tidak sesuai dengan pemetaan bidang dan program studi Anda.'],
                ]);
            }
        }

        $mataKuliahs = MataKuliah::whereIn('id', $uniqueIds)->get();
        $totalSks = (int) $mataKuliahs->sum('sks');

        $minSks = (int) ($pengajuan->snapshot_min_sks ?? 0);
        $maxSks = (int) ($pengajuan->snapshot_max_sks ?? 0);
        $rentang = $pengajuan->snapshot_rentang_sks ?: "{$minSks}–{$maxSks}";

        if ($maxSks === 0) {
            throw ValidationException::withMessages([
                'mata_kuliah' => ['Tingkatan dan tahapan lomba ini tidak memiliki kuota konversi SKS.'],
            ]);
        }

        if ($totalSks < $minSks || $totalSks > $maxSks) {
            throw ValidationException::withMessages([
                'mata_kuliah' => ["Total SKS harus berada pada rentang {$rentang} (total terpilih: {$totalSks} SKS)."],
            ]);
        }

        return DB::transaction(function () use ($pengajuan, $mataKuliahs, $mahasiswa, $totalSks) {
            PengajuanMataKuliah::where('pengajuan_id', $pengajuan->id)->delete();

            foreach ($mataKuliahs as $mk) {
                PengajuanMataKuliah::create([
                    'pengajuan_id' => $pengajuan->id,
                    'mata_kuliah_id' => $mk->id,
                    'sks_snapshot' => $mk->sks,
                    'huruf_nilai' => $pengajuan->snapshot_huruf_nilai,
                ]);
            }

            $pengajuan->update([
                'status' => 'terkonversi',
                'matkul_selected_at' => now(),
            ]);

            $this->recordHistory(
                $pengajuan->id,
                'terkonversi',
                "Mahasiswa memilih mata kuliah konversi ({$totalSks} SKS). Menunggu penerbitan SK oleh Tendik.",
                $mahasiswa->id
            );

            $fresh = $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'verifikator', 'mahasiswa', 'histories']);
            event(new PengajuanStatusChanged($fresh, 'terkonversi', $mahasiswa));

            return $fresh;
        });
    }

    public function uploadSk(Pengajuan $pengajuan, User $tendik, array $data): Pengajuan
    {
        if (!in_array($pengajuan->status, ['terkonversi', 'diterima', 'selesai'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengajuan yang sudah disetujui/terkonversi yang dapat diunggah SK finalnya.'],
            ]);
        }

        $fileSk = $this->storePdfIfUploaded($data['file_sk'] ?? null, $pengajuan->user_id, 'sk');
        $skFileName = $data['sk_file_name'] ?? null;
        if (($data['file_sk'] ?? null) instanceof UploadedFile) {
            $skFileName = $skFileName ?: $data['file_sk']->getClientOriginalName();
        }
        $linkSk = isset($data['link_sk_konversi']) ? trim($data['link_sk_konversi']) : $pengajuan->link_sk_konversi;

        if (!$fileSk && !$skFileName && !$linkSk) {
            throw ValidationException::withMessages([
                'file_sk' => ['Berkas SK final PDF wajib diunggah.'],
            ]);
        }

        if ($fileSk && $pengajuan->file_sk_konversi) {
            $this->deleteStoredFileIfExists($pengajuan->file_sk_konversi);
        }

        $result = DB::transaction(function () use ($pengajuan, $tendik, $data, $fileSk, $skFileName, $linkSk) {
            $pengajuan->update([
                'sk_uploaded' => true,
                'sk_file_name' => $skFileName ?: basename((string) ($fileSk ?: $linkSk ?: "SK_Konversi_{$pengajuan->id}.pdf")),
                'file_sk_konversi' => $fileSk ?: $pengajuan->file_sk_konversi,
                'link_sk_konversi' => $linkSk,
                'catatan_tendik' => isset($data['catatan_tendik']) ? $this->sanitizeText($data['catatan_tendik']) : $pengajuan->catatan_tendik,
                'tendik_id' => $tendik->id,
                'processed_at' => now(),
                'status' => 'terkonversi',
            ]);

            $this->recordHistory(
                $pengajuan->id,
                'terkonversi',
                'SK Final konversi telah diunggah oleh Tendik.',
                $tendik->id
            );

            return $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'verifikator', 'tendik', 'mahasiswa', 'histories']);
        });

        event(new PengajuanStatusChanged($result, 'selesai', $tendik));

        return $result;
    }

    public function finalisasi(Pengajuan $pengajuan, User $tendik, array $data): Pengajuan
    {
        if (!in_array($pengajuan->status, ['diterima', 'terkonversi'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Hanya pengajuan berstatus diterima atau terkonversi yang dapat difinalisasi oleh Tendik.'],
            ]);
        }

        $nilaiList = $data['nilai_per_mk'] ?? [];
        $pengajuanMks = $pengajuan->pengajuanMataKuliahs()->get();
        $inputMap = collect($nilaiList)->keyBy('mk_id');

        if ($pengajuanMks->isNotEmpty() && !empty($nilaiList)) {
            foreach ($pengajuanMks as $pmk) {
                if (!$inputMap->has($pmk->mata_kuliah_id)) {
                    throw ValidationException::withMessages([
                        'nilai_per_mk' => ['Nilai untuk seluruh mata kuliah yang dipilih wajib diisi.'],
                    ]);
                }

                $inputNilai = trim($inputMap->get($pmk->mata_kuliah_id)['huruf_nilai'] ?? '');
                if ($inputNilai !== $pengajuan->snapshot_huruf_nilai) {
                    throw ValidationException::withMessages([
                        'nilai_per_mk' => ["Huruf nilai yang diinput ({$inputNilai}) wajib persis sama dengan nilai matriks ({$pengajuan->snapshot_huruf_nilai})."],
                    ]);
                }
            }
        }

        $result = DB::transaction(function () use ($pengajuan, $pengajuanMks, $inputMap, $nilaiList, $tendik, $data) {
            if ($pengajuanMks->isNotEmpty()) {
                foreach ($pengajuanMks as $pmk) {
                    $huruf = !empty($nilaiList)
                        ? $inputMap->get($pmk->mata_kuliah_id)['huruf_nilai']
                        : $pengajuan->snapshot_huruf_nilai;
                    $pmk->update(['huruf_nilai' => $huruf]);
                }
            }

            $fileSk = $this->storePdfIfUploaded($data['file_sk'] ?? null, $pengajuan->user_id, 'sk');
            $skName = $data['sk_file_name'] ?? (($data['file_sk'] ?? null) instanceof UploadedFile ? $data['file_sk']->getClientOriginalName() : null);

            $pengajuan->update([
                'sk_uploaded' => true,
                'sk_file_name' => $skName ?: ($pengajuan->sk_file_name ?: "SK_Konversi_{$pengajuan->id}.pdf"),
                'file_sk_konversi' => $fileSk ?: $pengajuan->file_sk_konversi,
                'link_sk_konversi' => isset($data['link_sk_konversi']) ? trim($data['link_sk_konversi']) : $pengajuan->link_sk_konversi,
                'catatan_tendik' => isset($data['catatan_tendik']) ? $this->sanitizeText($data['catatan_tendik']) : null,
                'tendik_id' => $tendik->id,
                'processed_at' => now(),
                'status' => 'selesai',
            ]);

            $this->recordHistory($pengajuan->id, 'selesai', 'SK Final diunggah dan konversi difinalisasi oleh Tendik.', $tendik->id);

            return $pengajuan->fresh(['mataKuliahs', 'pengajuanMataKuliahs.mataKuliah', 'bidang', 'tingkatan', 'tahapan', 'prodi', 'verifikator', 'tendik', 'mahasiswa', 'histories']);
        });

        event(new PengajuanStatusChanged($result, 'selesai', $tendik));

        return $result;
    }

    public function validateVerifikatorScope(User $verifikator, int $prodiId): void
    {
        $hasPivot = VerifikatorProdi::where('user_id', $verifikator->id)
            ->where('prodi_id', $prodiId)
            ->where('is_active', 1)
            ->exists();

        if ($hasPivot) {
            return;
        }

        // Allow verifikator whose primary prodi_id matches ONLY if they have no explicit pivot restriction on other prodis
        $hasAnyPivot = VerifikatorProdi::where('user_id', $verifikator->id)
            ->where('is_active', 1)
            ->exists();

        if (!$hasAnyPivot && (int) $verifikator->prodi_id === $prodiId) {
            return;
        }

        abort(403, 'Anda tidak memiliki wewenang verifikasi untuk program studi pengajuan ini.');
    }

    public function getVerifikatorProdiIds(User $verifikator): \Illuminate\Support\Collection
    {
        $pivotIds = VerifikatorProdi::where('user_id', $verifikator->id)
            ->where('is_active', 1)
            ->pluck('prodi_id');

        if ($pivotIds->isNotEmpty()) {
            return $pivotIds;
        }

        return $verifikator->prodi_id ? collect([$verifikator->prodi_id]) : collect();
    }

    public function sanitizeText(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $cleaned = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $input);
        $cleaned = strip_tags($cleaned ?? '');

        return trim($cleaned);
    }

    protected function resolveTingkatanId(array $data): int
    {
        if (!empty($data['tingkatan_id'])) {
            return (int) $data['tingkatan_id'];
        }

        $name = trim((string) ($data['tingkatan'] ?? ''));
        $tingkatan = TingkatanLomba::where('nama', $name)->first();
        if (!$tingkatan && str_starts_with($name, 'Nasional Kementerian')) {
            $tingkatan = TingkatanLomba::where('nama', 'like', 'Nasional Kementerian%')->first();
        }

        if (!$tingkatan) {
            throw ValidationException::withMessages([
                'tingkatan_id' => ['Tingkatan lomba tidak ditemukan.'],
            ]);
        }

        return $tingkatan->id;
    }

    protected function resolveTahapanId(array $data): int
    {
        if (!empty($data['tahapan_id'])) {
            return (int) $data['tahapan_id'];
        }

        $name = trim((string) ($data['tahapan'] ?? ''));
        $tahapan = TahapanLomba::where('nama', $name)
            ->orWhere('kode', $name)
            ->first();

        if (!$tahapan) {
            throw ValidationException::withMessages([
                'tahapan_id' => ['Tahapan lomba tidak ditemukan.'],
            ]);
        }

        return $tahapan->id;
    }

    protected function resolveOptionalBidangId(array $data): ?int
    {
        if (!empty($data['bidang_id'])) {
            return (int) $data['bidang_id'];
        }

        if (!empty($data['bidang']) && trim((string) $data['bidang']) !== '-') {
            $bidang = BidangLomba::where('nama', trim((string) $data['bidang']))->first();
            if (!$bidang) {
                throw ValidationException::withMessages([
                    'bidang' => ['Bidang lomba yang dipilih tidak ditemukan.'],
                ]);
            }

            return $bidang->id;
        }

        return null;
    }

    protected function storePdfIfUploaded(mixed $file, int $userId, string $prefix): ?string
    {
        if (!$file instanceof UploadedFile) {
            return null;
        }

        $safeName = $prefix . '_' . uniqid('', true) . '.pdf';
        return $file->storeAs("pengajuan/{$userId}", $safeName, 'local');
    }

    protected function deleteStoredFileIfExists(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    protected function recordHistory(int $pengajuanId, string $status, ?string $feedback, ?int $changedBy): void
    {
        PengajuanHistory::create([
            'pengajuan_id' => $pengajuanId,
            'status' => $status,
            'feedback' => $feedback,
            'changed_by' => $changedBy,
            'created_at' => now(),
        ]);
    }
}
