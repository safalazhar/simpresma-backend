<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatriksKonversi extends Model
{
    protected $table = 'matriks_konversi';

    protected $fillable = [
        'tingkatan_id',
        'tahapan_id',
        'min_sks',
        'max_sks',
        'rentang_sks',
        'huruf_nilai',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'min_sks' => 'integer',
            'max_sks' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function tingkatan(): BelongsTo
    {
        return $this->belongsTo(TingkatanLomba::class, 'tingkatan_id');
    }

    public function tahapan(): BelongsTo
    {
        return $this->belongsTo(TahapanLomba::class, 'tahapan_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNotNull('min_sks')->where('is_active', true);
    }

    public function getSksDisplayAttribute(): string
    {
        if (!empty($this->rentang_sks)) {
            return $this->rentang_sks;
        }

        if ($this->min_sks === null && $this->max_sks === null) {
            return '-';
        }

        if ($this->min_sks === $this->max_sks) {
            return (string) $this->min_sks;
        }

        return "{$this->min_sks}–{$this->max_sks}";
    }

    public function toFrontendFormat(): array
    {
        return [
            'id' => $this->id,
            'tingkatan_id' => $this->tingkatan_id,
            'tahapan_id' => $this->tahapan_id,
            'tingkatan' => $this->tingkatan?->nama ?? '-',
            'tahapan' => $this->tahapan?->nama ?? '-',
            'min_sks' => $this->min_sks,
            'max_sks' => $this->max_sks,
            'sks' => $this->sks_display,
            'nilai' => $this->huruf_nilai ?: '-',
            'huruf_nilai' => $this->huruf_nilai,
            'updated_by' => $this->updatedBy?->nama,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
