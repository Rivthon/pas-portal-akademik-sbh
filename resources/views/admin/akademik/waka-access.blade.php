@extends('layouts.master')
@section('title', 'Penugasan WAKA 1')
@section('content')
<div class="card">
    <div class="card-body">
        <h4>Penugasan WAKA 1 Bidang Akademik</h4>
        <p class="text-muted">Pilih satu akun dosen untuk memantau D3 Kebidanan, S1 Farmasi, dan S1 Gizi. Penugasan ini tidak memberikan izin mengubah data akademik.</p>
        @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        <form method="POST" action="{{ route('admin.waka-akademik.update') }}">
            @csrf
            @method('PATCH')
            <label for="waka-dosen" class="form-label">Akun dosen WAKA 1</label>
            <select id="waka-dosen" name="dosen_id" class="form-select mb-3">
                <option value="">Tidak ada penugasan</option>
                @foreach($dosen as $item)
                    <option value="{{ $item->dosen_id }}" @selected((string) old('dosen_id', $dosen->firstWhere('is_waka_akademik', true)?->dosen_id) === (string) $item->dosen_id)>{{ $item->nama }}</option>
                @endforeach
            </select>
            @error('dosen_id')<div class="text-danger mb-2">{{ $message }}</div>@enderror
            <button class="btn btn-primary">Simpan Penugasan</button>
        </form>
    </div>
</div>
@endsection
