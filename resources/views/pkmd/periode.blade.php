@extends('layouts.dosen')
@section('title', 'Periode PKMD')
@section('content')
<a href="{{ route('dosen.pkmd.index') }}" class="btn btn-outline-secondary btn-sm mb-3">Kembali ke PKMD</a>
<h4>{{ $period->nama }}</h4>
@if($canExport)<a class="btn btn-outline-primary btn-sm mb-2" href="{{ route('dosen.pkmd.export', $period->id) }}">Unduh Rekap Nilai (CSV)</a>@endif
<p class="text-muted">{{ $period->mulai }} – {{ $period->selesai }}</p>
@include('pkmd.alerts')
<div class="card card-body mb-3">
    <h5>Penugasan</h5>
    <p class="mb-1"><strong>Penilai:</strong> {{ $petugas->where('peran', 'penilai')->pluck('nama')->join(', ') ?: 'Belum ditetapkan' }}</p>
    <p class="mb-0"><strong>Pemateri:</strong> {{ $petugas->where('peran', 'pemateri')->pluck('nama')->join(', ') ?: 'Belum ditetapkan' }}</p>
    @if($manage)
    <details class="mt-3"><summary>Atur Penilai dan Pemateri</summary>
        <form class="row g-3 mt-1" method="POST" action="{{ route('dosen.pkmd.staff', $period->id) }}">
            @csrf
            @foreach(['penilai' => 'Penilai (pilih tepat 3)', 'pemateri' => 'Pemateri'] as $role => $label)
            @php
                $assigned = $petugas->where('peran', $role)->pluck('dosen_id')->all();
                $selected = array_map('strval', (array) old($role, $petugas->isEmpty() ? $suggestedStaff[$role] : $assigned));
            @endphp
            <label class="col-md-6">{{ $label }}
                <select class="form-select" name="{{ $role }}[]" multiple size="8" @required($role === 'penilai')>
                    @foreach($lecturers as $dosen)
                        <option value="{{ $dosen->dosen_id }}" @selected(in_array((string) $dosen->dosen_id, $selected, true))>{{ $dosen->nama }}</option>
                    @endforeach
                </select>
            </label>
            @endforeach
            <div class="col-12"><small class="text-muted d-block mb-2">Gunakan Ctrl/Cmd untuk memilih beberapa dosen. Penilai terkunci setelah nilai mulai diisi.</small><button class="btn btn-primary">Simpan Penugasan</button></div>
        </form>
    </details>
    @endif
</div>
<div class="card card-body mb-3">
    <h5>Kelompok dan Lokasi</h5>
    <ul class="mb-0">
        @forelse($groups as $group)
            <li>{{ $group->nama }} — {{ $group->lokasi }} (DPL: {{ $group->dpl ?? '—' }})</li>
        @empty
            <li>Belum ada kelompok.</li>
        @endforelse
    </ul>
    @if($manage)
    <details class="mt-3"><summary>Tambah Kelompok</summary>
        <form class="row g-2 mt-1" method="POST" action="{{ route('dosen.pkmd.group', $period->id) }}">
            @csrf
            <label class="col-md-4">Nama kelompok<input class="form-control" name="nama" maxlength="100" required></label>
            <label class="col-md-4">Lokasi<input class="form-control" name="lokasi" maxlength="255" required></label>
            <label class="col-md-4">DPL<select class="form-select" name="dpl_id" required>
                <option value="">Pilih DPL</option>
                @foreach($lecturers as $dosen)<option value="{{ $dosen->dosen_id }}">{{ $dosen->nama }}</option>@endforeach
            </select></label>
            <div class="col-12"><button class="btn btn-primary">Tambah Kelompok</button></div>
        </form>
    </details>
    @endif
</div>
@if($manage && $groups->isNotEmpty())
<details class="card card-body mb-3"><summary class="fw-semibold">Tambahkan Peserta Kebidanan</summary>
    <form class="row g-2 mt-1" method="POST" action="{{ route('dosen.pkmd.enroll', $period->id) }}">
        @csrf
        <label class="col-md-4">Kelompok<select class="form-select" name="kelompok_id" required>
            @foreach($groups as $group)<option value="{{ $group->id }}">{{ $group->nama }}</option>@endforeach
        </select></label>
        <label class="col-md-8">Mahasiswa<select class="form-select" name="mahasiswa[]" multiple size="7" required>
            @foreach($students as $mhs)<option value="{{ $mhs->mahasiswa_id }}">{{ $mhs->nim }} — {{ $mhs->nama }}</option>@endforeach
        </select></label>
        <div class="col-12"><button class="btn btn-primary">Tambahkan Peserta</button></div>
    </form>
</details>
@endif
<div class="card mb-3">
    <div class="card-header d-flex flex-wrap justify-content-between gap-2">
        <h5 class="mb-0">Peserta</h5>
        <form class="d-flex gap-2" method="GET">
            <input class="form-control" type="search" name="search" maxlength="100" aria-label="Cari peserta" value="{{ request()->string('search') }}" placeholder="Nama atau NIM">
            <button class="btn btn-outline-primary">Cari</button>
        </form>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>NIM</th><th>Mahasiswa</th><th>Kelompok</th>@if($canSeeScores)<th>Nilai Final</th>@endif<th>Rincian</th></tr></thead>
        <tbody>
            @forelse($peserta as $item)
                <tr><td>{{ $item->nim }}</td><td>{{ $item->nama }}</td><td>{{ $item->kelompok }}</td>
                    @if($canSeeScores)<td>{{ $item->nilai_akhir ?? 'Belum difinalisasi' }}</td>@endif
                    <td>
                        @if($canSeeScores)<a class="btn btn-outline-primary btn-sm" href="{{ route('dosen.pkmd.assessment', $item->id) }}">Penilaian</a>@endif
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('dosen.pkmd.activities', $item->id) }}">Logbook & Laporan</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $canSeeScores ? 5 : 4 }}" class="text-muted">Tidak ada peserta untuk ditampilkan.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($peserta->hasPages())<div class="card-footer">{{ $peserta->links('pagination::bootstrap-5') }}</div>@endif
</div>
@endsection
