@extends('layouts.dosen')
@section('title', 'PKMD Kebidanan')
@section('content')
<h4>PKMD Kebidanan</h4>
@include('pkmd.alerts')
@if($manage)
<details class="card card-body mb-3" @if($errors->any()) open @endif>
    <summary class="fw-semibold">Buat Periode PKMD</summary>
    <form class="row g-3 mt-1" method="POST" action="{{ route('dosen.pkmd.create') }}">
        @csrf
        <label class="col-md-4">Nama periode<input class="form-control" name="nama" maxlength="150" value="{{ old('nama') }}" required></label>
        <label class="col-md-4">Tahun akademik<select class="form-select" name="ta_id" required>
            @foreach($tahun as $ta)<option value="{{ $ta->ta_id }}" @selected((string) old('ta_id') === (string) $ta->ta_id)>{{ $ta->nama }} · {{ $ta->semester }}</option>@endforeach
        </select></label>
        <label class="col-md-2">Mulai<input class="form-control" type="date" name="mulai" value="{{ old('mulai') }}" required></label>
        <label class="col-md-2">Selesai<input class="form-control" type="date" name="selesai" value="{{ old('selesai') }}" required></label>
        <div class="col-12"><button class="btn btn-primary">Buat Periode</button></div>
    </form>
</details>
@endif
<div class="card list-group list-group-flush">
    @forelse($periodes as $period)
        <a class="list-group-item list-group-item-action py-3" href="{{ route('dosen.pkmd.periode', $period->id) }}">
            <strong>{{ $period->nama }}</strong><small class="d-block text-muted">{{ $period->mulai }} – {{ $period->selesai }}</small>
        </a>
    @empty
        <p class="p-3 mb-0 text-muted">Belum ada periode PKMD yang dapat Anda akses.</p>
    @endforelse
</div>
<div class="mt-3">{{ $periodes->links('pagination::bootstrap-5') }}</div>
@endsection
