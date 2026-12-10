@extends('layouts.dosen')
@section('title', 'Monitoring WAKA 1')
@section('content')
@php
    $judul = ['pengajaran' => 'Pengajaran', 'nilai' => 'Nilai', 'rps' => 'RPS', 'berkas' => 'Berkas Prodi'][$modul];
@endphp
<div class="card mb-4"><div class="card-body">
    <span class="badge bg-label-primary mb-2">WAKA 1 · Hanya Lihat</span>
    <h4 class="mb-2">Monitoring {{ $judul }}</h4>
    <form method="GET" action="{{ route('dosen.waka-akademik.index', $modul) }}" class="row g-3 align-items-end">
        <div class="col-md-4">
            <label for="waka-prodi" class="form-label">Program Studi</label>
            <select id="waka-prodi" name="prodi" class="form-select">
                <option value="">Semua Prodi</option>
                @foreach($programs as $program)
                    <option value="{{ $program->jurusan_id }}" @selected((string) $prodi === (string) $program->jurusan_id)>{{ $program->jenjang }} {{ $program->nama }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label for="waka-ta" class="form-label">Tahun Akademik</label>
            <select id="waka-ta" name="ta_id" class="form-select">
                <option value="">Semua Periode</option>
                @foreach($tahun as $ta)
                    <option value="{{ $ta->ta_id }}" @selected((string) $taId === (string) $ta->ta_id)>{{ $ta->nama }} — {{ $ta->semester }}</option>
                @endforeach
            </select>
        </div>
        @if($modul === 'pengajaran')
        <div class="col-md-2">
            <label for="waka-jenis" class="form-label">Jenis</label>
            <select id="waka-jenis" name="jenis" class="form-select">
                <option value="teori" @selected($jenis === 'teori')>Teori</option>
                <option value="praktik" @selected($jenis === 'praktik')>Praktik</option>
            </select>
        </div>
        @elseif($modul === 'berkas')
        <div class="col-md-2">
            <label for="waka-periode" class="form-label">Kategori</label>
            <select id="waka-periode" name="periode" class="form-select">
                <option value="">Ikuti filter periode</option>
                <option value="umum" @selected($periode === 'umum')>Umum saja</option>
            </select>
        </div>
        @endif
        <div class="col-md-8">
            <label for="waka-search" class="form-label">Cari {{ $judul }}</label>
            <input id="waka-search" type="search" name="search" value="{{ $search }}" maxlength="100" class="form-control"
                placeholder="{{ match ($modul) { 'berkas' => 'Judul, nama file, atau pengunggah', 'nilai' => 'Nama, kode mata kuliah, atau dosen pengaju', default => 'Nama, kode mata kuliah, atau nama dosen' } }}">
        </div>
        <div class="col-md-auto">
            <button class="btn btn-primary"><i class="bx bx-search me-1"></i>Cari</button>
            @if($search !== '')<a class="btn btn-outline-secondary" href="{{ request()->fullUrlWithoutQuery(['search', 'page']) }}">Hapus pencarian</a>@endif
        </div>
    </form>
</div></div>

<div class="card"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>{{ $modul === 'berkas' ? 'Dokumen' : 'Mata Kuliah' }}</th><th>Prodi</th><th>Periode</th>
            @if($modul === 'pengajaran')<th>Dosen Pengampu</th><th>Jadwal</th><th>Pertemuan Tercatat</th>
            @elseif($modul === 'nilai')<th>Status Pengajuan</th><th>Rincian</th>
            @else<th>Pengunggah</th><th>Berkas</th>@endif
        </tr></thead>
        <tbody>
        @forelse($rows as $item)
            @php
                $program = $modul === 'rps' ? $item->kurikulum?->programStudi : $item->programStudi;
                $ta = $modul === 'rps' ? $item->kurikulum?->tahunAjaran : ($modul === 'berkas' ? $item->tahunAkademik : $item->tahunAjaran);
            @endphp
            <tr>
                <td>
                    <div class="fw-semibold">{{ $modul === 'berkas' ? $item->judul : ($item->kurikulum?->mataKuliah?->nama ?? '—') }}</div>
                    @if($modul === 'berkas')
                        <small class="text-muted">{{ $item->target === 'semua' ? 'Mahasiswa dan Dosen' : ucfirst($item->target) }}{{ $item->deskripsi ? ' · '.$item->deskripsi : '' }}</small>
                    @else
                        <small class="text-muted">{{ $item->kurikulum?->mataKuliah?->matakuliah_id }} · {{ jenis_kelas_label($item->jenis_kelas ?? '') }}</small>
                    @endif
                </td>
                <td>{{ $program?->jenjang }} {{ $program?->nama }}</td>
                <td>{{ $modul === 'berkas' ? $item->label_periode : ($ta ? $ta->nama.' — '.$ta->semester : '—') }}</td>
                @if($modul === 'pengajaran')
                    @php($pengampu = ($item->kurikulum?->dosenToMatakuliah ?? collect())->filter(fn ($a) => strtolower((string) $a->jenis_dosen) === $jenis && \App\Support\KrsClassResolver::normalize($a->jenis_kelas) === \App\Support\KrsClassResolver::normalize($item->jenis_kelas))->pluck('dosen.nama')->filter()->unique())
                    <td>{{ $pengampu->isEmpty() ? '—' : $pengampu->join(', ') }}</td>
                    <td>{{ $item->hari ?? '—' }} {{ substr((string) $item->jam_mulai, 0, 5) }}–{{ substr((string) $item->jam_selesai, 0, 5) }}</td>
                    <td>{{ $item->pertemuan_count }}</td>
                @elseif($modul === 'nilai')
                    <td>{{ match($item->nilaiSubmission?->status) { 'approved' => 'Disetujui', 'submitted' => 'Menunggu Verifikasi', 'revision' => 'Perlu Revisi', default => 'Belum Diajukan' } }}</td>
                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('dosen.waka-akademik.nilai', $item) }}">Lihat Nilai</a></td>
                @elseif($modul === 'rps')
                    <td>{{ $item->dosen?->nama ?? '—' }}</td>
                    <td>
                        @if($item->file)
                            <div class="d-flex flex-wrap gap-2">
                                <a class="btn btn-sm btn-primary" href="{{ route('dosen.waka-akademik.rps.lihat', $item) }}" target="_blank" rel="noopener">Lihat RPS</a>
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('dosen.waka-akademik.rps', $item) }}">Unduh RPS</a>
                            </div>
                        @else — @endif
                    </td>
                @else
                    <td>{{ $item->pengunggah?->nama ?? '—' }}</td>
                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('dosen.waka-akademik.berkas', $item) }}">Unduh Berkas</a></td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $modul === 'pengajaran' ? 6 : 5 }}" class="text-center text-muted py-4">Tidak ada data untuk filter ini.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if($rows->hasPages())<div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
