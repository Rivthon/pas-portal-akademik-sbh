<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BerkasProgramStudi extends Model
{
    protected $table = 'berkas_program_studi';

    protected $fillable = [
        'jurusan_id',
        'ta_id',
        'uploaded_by_dosen_id',
        'judul',
        'deskripsi',
        'target',
        'nama_file',
        'path',
        'mime_type',
        'ukuran',
        'aktif',
    ];

    protected function casts(): array
    {
        return [
            'ukuran' => 'integer',
            'ta_id' => 'integer',
            'aktif' => 'boolean',
        ];
    }

    public function programStudi()
    {
        return $this->belongsTo(ProgramStudi::class, 'jurusan_id', 'jurusan_id');
    }

    public function tahunAkademik()
    {
        return $this->belongsTo(TahunAkademik::class, 'ta_id', 'ta_id');
    }

    public function getLabelPeriodeAttribute(): string
    {
        return $this->tahunAkademik
            ? $this->tahunAkademik->nama.' — '.$this->tahunAkademik->semester
            : ($this->ta_id === null ? 'Umum' : 'Periode tidak tersedia');
    }

    public function scopeKategoriPeriode(Builder $query, ?string $periode): Builder
    {
        return match ($periode) {
            null, '' => $query,
            'umum' => $query->whereNull('ta_id'),
            default => $query->where('ta_id', $periode),
        };
    }

    public function pengunggah()
    {
        return $this->belongsTo(Dosen::class, 'uploaded_by_dosen_id', 'dosen_id');
    }
}
