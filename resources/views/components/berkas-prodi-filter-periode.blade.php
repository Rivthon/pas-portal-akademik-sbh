@props(['tahunAkademik', 'periode' => null])

<form method="GET" class="card card-body border-0 shadow-sm mb-4">
    <label for="filter-periode-berkas" class="form-label fw-semibold">Kategori Tahun Akademik</label>
    <div class="d-flex flex-wrap gap-2">
        <select id="filter-periode-berkas" name="periode" class="form-select w-auto">
            <option value="">Semua Dokumen</option>
            <option value="umum" @selected($periode === 'umum')>Umum</option>
            @foreach ($tahunAkademik as $ta)
                <option value="{{ $ta->ta_id }}" @selected((string) $periode === (string) $ta->ta_id)>{{ $ta->nama }} — {{ $ta->semester }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-outline-primary">Tampilkan</button>
    </div>
    <small class="text-muted mt-2">Kategori ini tidak membatasi angkatan yang dapat mengakses dokumen.</small>
</form>
