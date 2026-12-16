@extends('layouts.mahasiswa')
@section('title', 'PKMD Kebidanan')
@section('content')
<h4>PKMD Kebidanan</h4>
@include('pkmd.alerts')
@forelse($participants as $student)
    <div class="card card-body mb-3">
        <h5>{{ $student->nama }} — {{ $student->kelompok }}</h5>
        <p class="text-muted mb-2">{{ $student->mulai }} – {{ $student->selesai }} · Lokasi: {{ $student->lokasi }} · DPL: {{ $student->dpl ?? '—' }}</p>
        <p>Nilai PKMD: <strong>{{ $student->nilai_akhir ?? 'Belum difinalisasi' }}</strong></p>
        <div><a class="btn btn-primary btn-sm" href="{{ route('mahasiswa.pkmd.peserta', $student->id) }}">Logbook & Laporan</a></div>
    </div>
@empty
    <div class="alert alert-info">Anda belum terdaftar sebagai peserta PKMD.</div>
@endforelse
@endsection
