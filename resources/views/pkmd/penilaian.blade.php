@extends('layouts.dosen')
@section('title', 'Penilaian PKMD')
@section('content')
<a class="btn btn-sm btn-outline-secondary mb-3" href="{{ route('dosen.pkmd.periode', $student->periode_id) }}">Kembali ke Peserta</a>
<h4>Penilaian PKMD — {{ $student->nama }}</h4>
<p class="text-muted">NIM {{ $student->nim }} · Kelompok {{ $student->kelompok }}</p>
@include('pkmd.alerts')
@php
    $rubrics = \App\Support\PkmdRubric::RUBRICS;
    $labels = \App\Support\PkmdRubric::LABELS;
@endphp
@if($canGrade && !$student->finalized_at)
    <form method="POST" action="{{ route('dosen.pkmd.save', $student->id) }}">
        @csrf
        <p class="text-muted">Skor 0–100. Boleh disimpan bertahap; kolom kosong tidak dihitung sebagai nol.</p>
        @foreach($rubrics as $key => $rubric)
            <details class="card card-body mb-2" @if($errors->any() || $loop->first) open @endif>
                <summary class="fw-semibold">{{ $labels[$key] }}
                    @php($total = \App\Support\PkmdRubric::total($key, $mine[$key] ?? []))
                    <span class="badge bg-label-primary">{{ $total === null ? 'Belum Lengkap' : number_format($total, 2, ',', '.') }}</span>
                </summary>
                <div class="table-responsive mt-2"><table class="table align-middle mb-0">
                    <thead><tr><th>Aspek yang Dinilai</th><th>Bobot</th><th style="width:130px">Skor</th></tr></thead>
                    <tbody>
                        @foreach($rubric as $i => [$aspect, $weight])
                            <tr><td>{{ $aspect }}</td><td>{{ $weight }}%</td><td>
                                <input type="number" class="form-control form-control-sm" min="0" max="100" step="0.01"
                                    name="skor[{{ $key }}][{{ $i }}]" aria-label="{{ $aspect }}" value="{{ old("skor.$key.$i", $mine[$key][$i] ?? '') }}">
                            </td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            </details>
        @endforeach
        <label class="d-block mb-2">Catatan Penilai<textarea class="form-control" name="catatan" maxlength="2000" rows="2">{{ old('catatan', $notes) }}</textarea></label>
        <button class="btn btn-primary mb-4">Simpan Penilaian Saya</button>
    </form>
@elseif($student->finalized_at)
    <div class="alert alert-success">Sudah difinalisasi dan tidak dapat diedit.</div>
@endif
<div class="card">
    <div class="card-header"><h5 class="mb-0">Form Penilaian Akhir PKMD</h5></div>
    <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Aspek</th><th>Bobot</th><th>Penilai Lengkap</th><th>Rata-rata</th><th>Nilai Berbobot</th></tr></thead>
        <tbody>
            @foreach(\App\Support\PkmdRubric::WEIGHTS as $key => $weight)
                @php($entry = $summary['components'][$key])
                <tr><td>{{ $labels[$key] }}</td><td>{{ $weight }}%</td><td>{{ $entry['count'] }}/3</td>
                    <td>{{ $entry['score'] === null ? 'Belum Lengkap' : number_format($entry['score'], 2, ',', '.') }}</td>
                    <td>{{ $entry['weighted'] === null ? '—' : number_format($entry['weighted'], 2, ',', '.') }}</td></tr>
            @endforeach
            <tr class="fw-bold"><td>Jumlah</td><td>100%</td><td colspan="2"></td>
                <td>{{ $summary['final'] === null ? 'Belum Lengkap' : number_format($student->nilai_akhir ?? $summary['final'], 2, ',', '.') }}</td></tr>
        </tbody>
    </table></div>
    @if($canFinalize && !$student->finalized_at && $summary['final'] !== null)
    <div class="card-footer">
        <form method="POST" action="{{ route('dosen.pkmd.finalize', $student->id) }}" onsubmit="return confirm('Finalisasi nilai mahasiswa ini? Skor akan dikunci.')">
            @csrf
            <button class="btn btn-success">Finalisasi Nilai</button>
        </form>
    </div>
    @endif
</div>
@endsection
