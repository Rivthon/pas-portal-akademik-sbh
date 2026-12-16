@extends('layouts.master')
@section('title', 'Periode KKN Gizi–Farmasi')
@section('content')
<h4>Periode KKN Gizi–Farmasi</h4>
@include('kkn.alerts')
<div class="card card-body mb-3">
    <form class="row g-3" method="POST" action="{{ route('admin.kkn.createPeriod') }}">
        @csrf
        <label class="col-md-4">Nama periode<input class="form-control" name="nama" value="{{ old('nama') }}" maxlength="150" required></label>
        <label class="col-md-4">Tahun akademik<select class="form-select" name="ta_id" required>
            @foreach($tahun as $ta)<option value="{{ $ta->ta_id }}">{{ $ta->nama }} · {{ $ta->semester }}</option>@endforeach
        </select></label>
        <label class="col-md-4">Koordinator<select class="form-select" name="koordinator_id" required>
            <option value="">Pilih dosen Gizi atau Farmasi</option>
            @foreach($dosen as $item)<option value="{{ $item->dosen_id }}">{{ $item->nama }}</option>@endforeach
        </select></label>
        <label class="col-md-3">Mulai<input class="form-control" type="date" name="mulai" value="{{ old('mulai') }}" required></label>
        <label class="col-md-3">Selesai<input class="form-control" type="date" name="selesai" value="{{ old('selesai') }}" required></label>
        <div class="col-12"><button class="btn btn-primary">Buat Periode</button></div>
    </form>
</div>
<div class="card list-group list-group-flush">
    @forelse($periods as $period)
        <div class="list-group-item"><strong>{{ $period->nama }}</strong><div>{{ $period->mulai }} – {{ $period->selesai }} · Koordinator: {{ $period->koordinator }}</div></div>
    @empty
        <div class="list-group-item text-muted">Belum ada periode KKN.</div>
    @endforelse
</div>
@endsection
