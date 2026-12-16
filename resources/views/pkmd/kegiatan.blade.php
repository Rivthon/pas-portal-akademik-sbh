@extends(isset($canWrite) ? 'layouts.mahasiswa' : 'layouts.dosen')
@section('title', 'Logbook dan Laporan PKMD')
@section('content')
<a class="btn btn-sm btn-outline-secondary mb-3" href="{{ isset($canWrite) ? route('mahasiswa.pkmd.index') : route('dosen.pkmd.periode', $student->periode_id) }}">Kembali</a>
<h4>Logbook & Laporan PKMD</h4>
<p class="text-muted">{{ $student->nama }} · Kelompok {{ $student->kelompok }}</p>
@include('pkmd.alerts')
@if($canWrite ?? false)
    <form class="card card-body mb-3" method="POST" enctype="multipart/form-data" action="{{ route('mahasiswa.pkmd.store', $student->id) }}">
        @csrf
        <div class="row g-2 mb-2">
            <label class="col-md-6">Jenis<select name="jenis" class="form-select"><option value="logbook">Logbook</option><option value="laporan" @selected(old('jenis') === 'laporan')>Laporan</option></select></label>
            <label class="col-md-6">Tanggal kegiatan<input type="date" name="tanggal" class="form-control" min="{{ $student->mulai }}" max="{{ $student->selesai }}" value="{{ old('tanggal', now()->toDateString()) }}" required></label>
        </div>
        <label>Uraian<textarea name="isi" maxlength="5000" class="form-control" rows="3" required>{{ old('isi') }}</textarea></label>
        <label class="mt-2">Lampiran PDF (maks. 10 MB, wajib untuk laporan)<input type="file" name="file" accept=".pdf" class="form-control"></label>
        <small class="text-muted mb-3">Jangan sertakan identitas atau data kesehatan warga yang tidak diperlukan. Untuk revisi, kirim entri baru dan sebutkan nomor entri yang direvisi.</small>
        <div><button class="btn btn-primary">Kirim ke DPL</button></div>
    </form>
@endif
@forelse($entries as $entry)
    <div class="card card-body mb-3">
        <h6>#{{ $entry->id }} · {{ ucfirst($entry->jenis) }} · {{ $entry->tanggal }}</h6>
        <p class="mb-2" style="white-space: pre-wrap">{{ $entry->isi }}</p>
        <div class="mb-2"><span class="badge bg-label-info">{{ ucfirst($entry->status) }}</span>
            @if($entry->file)<a class="ms-2" href="{{ route(isset($canWrite) ? 'mahasiswa.pkmd.file' : 'dosen.pkmd.file', $entry->id) }}">Unduh Lampiran</a>@endif
        </div>
        @if($entry->catatan)<p class="text-muted mb-2">Catatan DPL: {{ $entry->catatan }}</p>@endif
        @if($canReview ?? false)
            <form class="row g-2" method="POST" action="{{ route('dosen.pkmd.review', $entry->id) }}">
                @csrf @method('PATCH')
                <label class="col-md-3">Tinjauan<select class="form-select" name="status"><option value="disetujui">Setujui</option><option value="revisi" @selected($entry->status === 'revisi')>Minta Revisi</option></select></label>
                <label class="col-md-7">Catatan<input class="form-control" name="catatan" maxlength="2000" value="{{ $entry->catatan }}"></label>
                <div class="col-md-2 align-self-end"><button class="btn btn-outline-primary">Simpan</button></div>
            </form>
        @endif
    </div>
@empty
    <div class="alert alert-info">Belum ada logbook atau laporan yang dikirim.</div>
@endforelse
{{ $entries->links('pagination::bootstrap-5') }}
@endsection
