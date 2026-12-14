@extends('layouts.dosen')
@section('title', isset($editing) ? 'Edit Kelompok KKN' : 'Periode KKN')
@section('content')
<a href="{{ isset($editing) ? route('dosen.kkn.period', $period->id) : route('dosen.kkn.index') }}" class="btn btn-sm btn-outline-secondary mb-3">{{ isset($editing) ? 'Kembali ke Periode' : 'Kembali ke KKN' }}</a>
<h4>{{ isset($editing) ? 'Edit Kelompok: '.$editing->nama : $period->nama }}</h4>
<p class="text-muted">{{ $period->mulai }} – {{ $period->selesai }}</p>
@include('kkn.alerts')
@if($manage)
<details class="card card-body mb-3" @if(isset($editing) || $errors->any()) open @endif>
    <summary class="fw-semibold">{{ isset($editing) ? 'Pengaturan Kelompok' : 'Buat Kelompok Campuran' }}</summary>
    <form id="kkn-group-form" class="row g-3 mt-1" method="POST" action="{{ isset($editing) ? route('dosen.kkn.updateGroup', $editing->id) : route('dosen.kkn.createGroup', $period->id) }}">
        @csrf
        @isset($editing)
            @method('PATCH')
        @endisset
        @php
            $chosen = array_map('strval', (array) (($membersLocked ?? false) ? $memberIds : old('anggota', $memberIds ?? [])));
        @endphp
        <label class="col-md-4">Nama kelompok<input class="form-control" name="nama" maxlength="100" value="{{ old('nama', $editing->nama ?? '') }}" required></label>
        <label class="col-md-4">Lokasi<input class="form-control" name="lokasi" maxlength="255" value="{{ old('lokasi', $editing->lokasi ?? '') }}" required></label>
        <label class="col-md-4">DPL<select class="form-select" name="dpl_id" required>
            <option value="">Pilih satu DPL</option>
            @foreach($dosenList as $dosen)<option value="{{ $dosen->dosen_id }}" @selected((string) old('dpl_id', $editing->dpl_id ?? '') === (string) $dosen->dosen_id)>{{ $dosen->nama }}</option>@endforeach
        </select></label>
        <fieldset class="col-lg-8">
            <legend class="form-label">Anggota (pilih Gizi dan Farmasi)</legend>
            @if($membersLocked ?? false)
                <p class="small text-muted">Susunan anggota terkunci karena kelompok sudah punya kiriman, nilai lokakarya, atau penilaian teman sejawat.</p>
            @endif
            <div id="kkn-student-filters" class="row g-2 mb-2" hidden>
                <label class="col-sm-7">Cari nama atau NIM
                    <input id="kkn-student-search" class="form-control" type="search" placeholder="Ketik nama atau NIM…" autocomplete="off">
                </label>
                <label class="col-sm-5">Filter program studi
                    <select id="kkn-student-prodi" class="form-select">
                        <option value="">Semua prodi</option>
                        <option value="48201">Farmasi</option>
                        <option value="13211">Gizi</option>
                    </select>
                </label>
            </div>
            <div class="border rounded p-2 overflow-auto" style="max-height: 16rem;">
                @forelse($students as $mhs)
                    <div class="px-2 py-1" data-kkn-student data-prodi="{{ $mhs->jurusan_id }}">
                        <label class="d-flex gap-2 align-items-baseline">
                            <input class="form-check-input flex-shrink-0" type="checkbox" name="anggota[]" value="{{ $mhs->mahasiswa_id }}" @checked(in_array((string) $mhs->mahasiswa_id, $chosen, true)) @disabled($membersLocked ?? false)>
                            <span>{{ $mhs->nim }} — {{ $mhs->nama }} <small class="text-muted">({{ (int) $mhs->jurusan_id === 13211 ? 'Gizi' : 'Farmasi' }})</small></span>
                        </label>
                    </div>
                @empty
                    <p class="text-muted mb-0">Tidak ada mahasiswa yang tersedia.</p>
                @endforelse
                <p id="kkn-student-empty" class="text-muted mb-0" hidden>Tidak ada mahasiswa yang cocok dengan pencarian atau filter.</p>
            </div>
            <small id="kkn-student-count" class="text-muted" aria-live="polite"></small>
        </fieldset>
        <label class="col-lg-4">Ketua (wajib termasuk anggota)<select class="form-select" name="ketua_id" required>
            <option value="">Pilih Ketua</option>
            @foreach($students as $mhs)<option value="{{ $mhs->mahasiswa_id }}" @selected((string) old('ketua_id', $editing->ketua_id ?? '') === (string) $mhs->mahasiswa_id)>{{ $mhs->nim }} — {{ $mhs->nama }}</option>@endforeach
        </select></label>
        <div class="col-12"><button class="btn btn-primary">{{ isset($editing) ? 'Simpan Perubahan' : 'Simpan Kelompok' }}</button></div>
    </form>
</details>
@endif
@unless(isset($editing))
<div class="card list-group list-group-flush">
    @forelse($groups as $group)
        <div class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
            <a href="{{ route('dosen.kkn.group', $group->id) }}"><strong>{{ $group->nama }}</strong> · {{ $group->lokasi }}</a>
            @if($manage)
                <a class="btn btn-sm btn-outline-primary" href="{{ route('dosen.kkn.editGroup', $group->id) }}">Edit Kelompok</a>
            @endif
        </div>
    @empty
        <div class="list-group-item text-muted">Belum ada kelompok yang dapat diakses.</div>
    @endforelse
</div>
@endunless
@endsection

@if($manage)
    @push('script')
        <script>
            (() => {
                const form = document.getElementById('kkn-group-form');
                const filters = document.getElementById('kkn-student-filters');
                const search = document.getElementById('kkn-student-search');
                const prodi = document.getElementById('kkn-student-prodi');
                const count = document.getElementById('kkn-student-count');
                const empty = document.getElementById('kkn-student-empty');
                const leader = form.elements.namedItem('ketua_id');
                const leaderPlaceholder = leader.options[0];
                const leaderOptions = Array.from(leader.options).slice(1);
                const students = Array.from(form.querySelectorAll('[data-kkn-student]'), row => ({
                    row,
                    input: row.querySelector('input'),
                    label: row.textContent.toLowerCase()
                }));

                function render() {
                    const terms = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
                    let visible = 0;
                    const selected = new Set();
                    for (const {row, input, label} of students) {
                        row.hidden = (prodi.value !== '' && prodi.value !== row.dataset.prodi)
                            || !terms.every(term => label.includes(term));
                        if (!row.hidden) visible++;
                        if (input.checked) selected.add(input.value);
                    }

                    const previousLeader = leader.value;
                    leader.replaceChildren(leaderPlaceholder, ...leaderOptions.filter(option => selected.has(option.value)));
                    leader.value = selected.has(previousLeader) ? previousLeader : '';
                    empty.hidden = visible > 0 || students.length === 0;
                    count.textContent = `${visible} ditampilkan · ${selected.size} dipilih (termasuk yang tersembunyi oleh filter).`;
                }

                search.addEventListener('input', render);
                search.addEventListener('keydown', event => {
                    if (event.key === 'Enter') event.preventDefault();
                });
                prodi.addEventListener('change', render);
                form.addEventListener('change', event => {
                    if (event.target.name === 'anggota[]') render();
                });
                filters.hidden = false;
                render();
            })();
        </script>
    @endpush
@endif
