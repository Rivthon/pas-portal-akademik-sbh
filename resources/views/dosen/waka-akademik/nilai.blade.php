@extends('layouts.dosen')
@section('title', 'Rincian Nilai WAKA 1')
@section('content')
<a class="btn btn-sm btn-outline-secondary mb-3" href="{{ route('dosen.waka-akademik.index', ['modul' => 'nilai', 'prodi' => $jadwal->jurusan_id, 'ta_id' => $jadwal->ta_id]) }}">Kembali ke Monitoring Nilai</a>
<div class="card mb-3"><div class="card-body">
    <span class="badge bg-label-primary mb-2">WAKA 1 · Hanya Lihat</span>
    <h4>{{ $jadwal->kurikulum?->mataKuliah?->nama ?? 'Rincian Nilai' }}</h4>
    <p class="mb-0 text-muted">{{ $jadwal->programStudi?->nama }} · {{ jenis_kelas_label($jadwal->jenis_kelas) }} · {{ $jadwal->tahunAjaran?->nama }} {{ $jadwal->tahunAjaran?->semester }}</p>
    <form class="mt-3" method="GET" action="{{ route('dosen.waka-akademik.nilai', $jadwal) }}">
        <label for="waka-cari-nilai" class="form-label">Cari Mahasiswa</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="waka-cari-nilai" type="search" name="search" value="{{ $search }}" maxlength="100" class="form-control w-auto" placeholder="Nama atau NIM">
            <button class="btn btn-primary">Cari</button>
            @if($search !== '')<a class="btn btn-outline-secondary" href="{{ route('dosen.waka-akademik.nilai', $jadwal) }}">Hapus pencarian</a>@endif
        </div>
    </form>
</div></div>
<div class="card"><div class="table-responsive">
    <table class="table table-hover mb-0">
        <thead><tr><th>NIM</th><th>Mahasiswa</th><th>UTS</th><th>UAS</th><th>Tugas</th><th>{{ $modeQuiz ? 'Quiz' : 'Absen' }}</th><th>Praktik</th><th>Nilai Akhir</th><th>Mutu</th></tr></thead>
        <tbody>
            @forelse($nilai as $item)
                <tr><td>{{ $item->mahasiswa->nim }}</td><td>{{ $item->mahasiswa->nama }}</td>
                    @foreach([$item->uts, $item->uas, $item->tugas, $modeQuiz ? $item->quiz : $item->absen, $item->praktik, $item->akhir, $item->khs] as $score)
                        <td>{{ filled($score) ? $score : '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="9" class="text-center py-4 text-muted">{{ $search === '' ? 'Belum ada peserta KRS yang disetujui pada kelas ini.' : 'Tidak ada mahasiswa yang cocok dengan pencarian.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div></div>
@endsection
