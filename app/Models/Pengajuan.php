<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengajuan extends Model
{
    protected $table = 'pengajuan';

    protected $fillable = [
        'user_id',
        'prodi_id',
        'nama_tim',
        'jenis',
        'no_whatsapp',
        'nama_lomba',
        'bidang_id',
        'tingkatan_id',
        'tahapan_id',
        'semester',
        'detail_juara',
        'snapshot_min_sks',
        'snapshot_max_sks',
        'snapshot_rentang_sks',
        'snapshot_huruf_nilai',
        'link_sertifikat',
        'file_sertifikat',
        'status_surat_tugas_mahasiswa',
        'link_surat_tugas_mahasiswa',
        'file_surat_tugas_mahasiswa',
        'status_surat_tugas_dosen',
        'link_surat_tugas_dosen',
        'file_surat_tugas_dosen',
        'link_poster',
        'file_poster',
        'link_sosmed',
        'keterangan',
        'status',
        'feedback_verifikator',
        'verifikator_id',
        'verified_at',
        'matkul_selected_at',
        'sk_uploaded',
        'sk_file_name',
        'file_sk_konversi',
        'link_sk_konversi',
        'catatan_tendik',
        'tendik_id',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'status_surat_tugas_mahasiswa' => 'boolean',
            'status_surat_tugas_dosen' => 'boolean',
            'sk_uploaded' => 'boolean',
            'verified_at' => 'datetime',
            'matkul_selected_at' => 'datetime',
            'processed_at' => 'datetime',
            'snapshot_min_sks' => 'integer',
            'snapshot_max_sks' => 'integer',
            'semester' => 'integer',
        ];
    }

    public function mahasiswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class);
    }

    public function bidang(): BelongsTo
    {
        return $this->belongsTo(BidangLomba::class, 'bidang_id');
    }

    public function tingkatan(): BelongsTo
    {
        return $this->belongsTo(TingkatanLomba::class, 'tingkatan_id');
    }

    public function tahapan(): BelongsTo
    {
        return $this->belongsTo(TahapanLomba::class, 'tahapan_id');
    }

    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifikator_id');
    }

    public function tendik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tendik_id');
    }

    public function mataKuliahs(): BelongsToMany
    {
        return $this->belongsToMany(MataKuliah::class, 'pengajuan_mata_kuliah')
            ->withPivot('sks_snapshot', 'huruf_nilai');
    }

    public function pengajuanMataKuliahs(): HasMany
    {
        return $this->hasMany(PengajuanMataKuliah::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(PengajuanHistory::class)->orderBy('id');
    }

    public function getFrontendStatus(): string
    {
        return match ($this->status) {
            'pending' => 'Pending',
            'diterima' => 'Diterima',
            'ditolak' => 'Ditolak',
            'terkonversi', 'selesai' => 'Terkonversi',
            default => ucfirst($this->status),
        };
    }

    public function getStatusLabel(): string
    {
        $frontendStatus = $this->getFrontendStatus();
        if ($frontendStatus === 'Pending') {
            return 'Diproses';
        }
        if ($frontendStatus === 'Diterima') {
            return 'Disetujui';
        }
        if ($frontendStatus === 'Terkonversi') {
            return ($this->sk_uploaded || $this->status === 'selesai')
                ? 'SK Final Tersedia'
                : 'Menunggu Penerbitan SK';
        }

        return $frontendStatus;
    }

    public function toFrontendFormat(): array
    {
        $dokumenDetail = [];
        $dokumenNames = [];

        $addDoc = function (string $type, string $label, ?string $filePath, ?string $linkUrl) use (&$dokumenDetail, &$dokumenNames) {
            $value = $filePath ?: $linkUrl;
            if (!$value) {
                return;
            }
            $name = basename(parse_url($value, PHP_URL_PATH) ?: $value);
            if ($name === '' || $name === '/') {
                $name = "{$type}.pdf";
            }
            $dokumenNames[] = $name;
            $dokumenDetail[] = [
                'type' => $type,
                'label' => $label,
                'name' => $name,
                'file_path' => $filePath,
                'url' => $linkUrl,
                'preview_endpoint' => "/api/pengajuan/{$this->id}/dokumen/{$type}",
            ];
        };

        $addDoc('sertifikat', 'Sertifikat / Bukti Tahapan Saat Ini', $this->file_sertifikat, $this->link_sertifikat);
        if ($this->status_surat_tugas_mahasiswa || $this->file_surat_tugas_mahasiswa || $this->link_surat_tugas_mahasiswa) {
            $addDoc('surat_mahasiswa', 'Surat Tugas Mahasiswa', $this->file_surat_tugas_mahasiswa, $this->link_surat_tugas_mahasiswa);
        }
        if ($this->status_surat_tugas_dosen || $this->file_surat_tugas_dosen || $this->link_surat_tugas_dosen) {
            $addDoc('surat_dosen', 'Surat Tugas Dosen Pembimbing', $this->file_surat_tugas_dosen, $this->link_surat_tugas_dosen);
        }
        $addDoc('poster', 'Poster Lomba', $this->file_poster, $this->link_poster);

        $pmks = $this->relationLoaded('pengajuanMataKuliahs')
            ? $this->pengajuanMataKuliahs
            : $this->pengajuanMataKuliahs()->with('mataKuliah')->get();

        $mkNames = $pmks->map(fn ($pmk) => $pmk->mataKuliah?->nama_mk)->filter()->values()->toArray();
        $mkDetails = $pmks->map(fn ($pmk) => [
            'id' => $pmk->mata_kuliah_id,
            'kode_mk' => $pmk->mataKuliah?->kode_mk,
            'nama_mk' => $pmk->mataKuliah?->nama_mk,
            'sks' => $pmk->sks_snapshot,
            'huruf_nilai' => $pmk->huruf_nilai ?? $this->snapshot_huruf_nilai,
        ])->values()->toArray();

        $totalSelectedSks = $pmks->sum('sks_snapshot');
        $sksString = $totalSelectedSks > 0
            ? (string) $totalSelectedSks
            : ($this->snapshot_rentang_sks ?? (
                $this->snapshot_min_sks !== null
                    ? ($this->snapshot_min_sks === $this->snapshot_max_sks
                        ? (string) $this->snapshot_min_sks
                        : "{$this->snapshot_min_sks}–{$this->snapshot_max_sks}")
                    : null
            ));

        $nilaiList = $pmks->pluck('huruf_nilai')->filter()->unique()->values()->toArray();
        if (empty($nilaiList) && $this->snapshot_huruf_nilai && $this->snapshot_huruf_nilai !== '-') {
            $nilaiList = [$this->snapshot_huruf_nilai];
        }

        $histories = $this->relationLoaded('histories')
            ? $this->histories
            : $this->histories()->get();

        $skAvailable = (bool) ($this->sk_uploaded || $this->status === 'selesai');

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'prodi_id' => $this->prodi_id,
            'mahasiswa' => $this->mahasiswa?->nama ?? '-',
            'nim' => $this->mahasiswa?->nim_nip ?? '-',
            'prodi' => $this->prodi?->nama ?? '-',
            'prodi_singkatan' => $this->prodi?->singkatan ?? '-',
            'lomba' => $this->nama_lomba,
            'nama_lomba' => $this->nama_lomba,
            'nama_tim' => $this->nama_tim,
            'no_whatsapp' => $this->no_whatsapp,
            'link_sosmed' => $this->link_sosmed,
            'semester' => $this->semester,
            'detail_juara' => $this->detail_juara,
            'bidang' => $this->bidang?->nama ?? '-',
            'bidang_id' => $this->bidang_id,
            'tingkatan' => $this->tingkatan?->nama ?? '-',
            'tingkatan_id' => $this->tingkatan_id,
            'tahapan' => $this->tahapan?->nama ?? '-',
            'tahapan_id' => $this->tahapan_id,
            'jenis' => $this->jenis ?: ($this->nama_tim ? 'Kelompok' : 'Individu'),
            'status' => $this->getFrontendStatus(),
            'status_code' => $this->status,
            'status_label' => $this->getStatusLabel(),
            'tanggal' => $this->created_at?->locale('id')->translatedFormat('j F Y') ?? '-',
            'feedback' => $this->feedback_verifikator,
            'feedback_verifikator' => $this->feedback_verifikator,
            'verifikator' => $this->verifikator?->nama,
            'verified_at' => $this->verified_at?->toISOString(),
            'history' => $histories->map(fn ($h) => [
                'status' => match ($h->status) {
                    'pending' => 'Pending',
                    'diterima' => 'Diterima',
                    'ditolak' => 'Ditolak',
                    'terkonversi', 'selesai' => 'Terkonversi',
                    default => ucfirst($h->status),
                },
                'status_code' => $h->status,
                'timestamp' => $h->created_at?->toISOString(),
                'feedback' => $h->feedback,
            ])->values()->toArray(),
            'skDisahkan' => $skAvailable,
            'skUploaded' => $skAvailable,
            'skFileName' => $this->sk_file_name,
            'link_sk_konversi' => $this->link_sk_konversi,
            'catatan_tendik' => $this->catatan_tendik,
            'sk_preview_endpoint' => $skAvailable ? "/api/pengajuan/{$this->id}/dokumen/sk" : null,
            'dokumen' => $dokumenNames,
            'dokumen_detail' => $dokumenDetail,
            'mataKuliah' => $mkNames,
            'mataKuliahDetail' => $mkDetails,
            'nilai' => $nilaiList,
            'sks' => $sksString,
            'snapshot_min_sks' => $this->snapshot_min_sks,
            'snapshot_max_sks' => $this->snapshot_max_sks,
            'snapshot_rentang_sks' => $this->snapshot_rentang_sks,
            'snapshot_huruf_nilai' => $this->snapshot_huruf_nilai,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
