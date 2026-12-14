@extends($mhs ? 'layouts.mahasiswa' : 'layouts.dosen')
@section('title', 'Kelompok KKN')
@section('content')
<a class="btn btn-sm btn-outline-secondary mb-3" href="{{ $mhs ? route('mahasiswa.kkn.index') : route('dosen.kkn.period', $period->id) }}">Kembali</a>
@if($access === 'koordinator')
    <a class="btn btn-sm btn-outline-primary mb-3" href="{{ route('dosen.kkn.editGroup', $group->id) }}">Edit Kelompok</a>
@endif
<h4>{{ $group->nama }}</h4>
<p class="text-muted">{{ $period->nama }} · {{ $group->lokasi }} · DPL: {{ $dpl ?? '—' }}</p>
@if(in_array($access, ['waka', 'kaprodi'], true))<p><span class="badge bg-label-info">Monitoring · Hanya Lihat</span></p>@endif
@include('kkn.alerts')

@for($stage = 1; $stage <= 3; $stage++)
    @php
        $workshop = $lokakarya->get($stage);
        $examiners = $workshop ? $uji->get($workshop->id, collect()) : collect();
        $graded = $examiners->whereNotNull('nilai');
        $mine = $dosen ? $examiners->firstWhere('dosen_id', $dosen->dosen_id) : null;
        $aspects = $workshop ? json_decode($workshop->aspek, true) : [];
        $myScores = $mine?->skor ? json_decode($mine->skor, true) : [];
        $individualRubric = $workshop ? $individual->get($workshop->id) : null;
        $individualAspects = $individualRubric ? json_decode($individualRubric->aspek, true) : [];
        $hasIndividualScores = $workshop && in_array($workshop->id, $lockedWorkshops, true);
    @endphp
    <details class="card card-body mb-3" open>
        <summary class="fw-semibold">Lokakarya {{ $stage }} · {{ $graded->count() }}/3 penguji selesai</summary>
        @if($graded->count() === 3)
            <p class="mt-2 mb-0">Nilai kelompok: <strong>{{ number_format($graded->avg('nilai'), 2, ',', '.') }}</strong></p>
        @else
            <p class="mt-2 mb-0 text-muted">{{ $workshop ? 'Penilaian belum lengkap.' : 'Penguji dan rubrik belum ditetapkan.' }}</p>
        @endif
        @if($dosen && $workshop)
            <small class="d-block mt-2">Penguji: {{ $examiners->pluck('nama')->join(', ') }}</small>
        @endif
        @if($access === 'koordinator' && $graded->isEmpty() && !$hasIndividualScores)
            <form method="POST" action="{{ route('dosen.kkn.workshop', $group->id) }}" class="row g-2 mt-2">
                @csrf
                <input type="hidden" name="tahap" value="{{ $stage }}">
                @for($i = 0; $i < 3; $i++)
                    <label class="col-md-4">Penguji {{ $i + 1 }}<select class="form-select" name="penguji[]" required>
                        <option value="">Pilih dosen selain DPL</option>
                        @foreach($dosenList as $examiner)
                            <option value="{{ $examiner->dosen_id }}" @selected((int) ($examiners->values()->get($i)?->dosen_id ?? 0) === (int) $examiner->dosen_id)>{{ $examiner->nama }}</option>
                        @endforeach
                    </select></label>
                @endfor
                <label class="col-12">Rubrik (satu aspek per baris, bobot merata)
                    <textarea name="aspek" class="form-control" rows="3" maxlength="2000" required>{{ implode("\n", $aspects ?: ['Kesesuaian program', 'Pelaksanaan dan hasil', 'Presentasi dan tanggapan']) }}</textarea>
                </label>
                <div><button class="btn btn-outline-primary">Simpan Penguji & Rubrik</button></div>
            </form>
        @endif
        @if($mine && $access !== 'waka' && (int) $dosen->dosen_id !== (int) $group->dpl_id)
            <form method="POST" action="{{ route('dosen.kkn.grade', $workshop->id) }}" class="row g-2 mt-2">
                @csrf
                @foreach($aspects as $i => $aspect)
                    <label class="col-md-4">{{ $aspect }}<input class="form-control" type="number" name="skor[]" min="0" max="100" step="0.01" value="{{ $myScores[$i] ?? '' }}" required></label>
                @endforeach
                <div class="col-12"><button class="btn btn-primary">Simpan Nilai Saya</button></div>
            </form>
        @endif
        @if($workshop && ($access === 'koordinator' || ($individualRubric?->aktif && ($access !== 'penguji' || $mine))))
            @include('kkn.individual', [
                'canGradeIndividual' => $mine && $access !== 'waka' && (int) $dosen->dosen_id !== (int) $group->dpl_id,
                'results' => $individualResults->get($workshop->id, collect())->keyBy('mahasiswa_id'),
                'myIndividualScores' => $individualMine->get($workshop->id, collect())->keyBy('mahasiswa_id'),
            ])
        @endif
    </details>
@endfor

@if($access !== 'penguji')
    <div class="card card-body mb-3">
        <h5>Teman Sejawat</h5>
        @if($mhs)
            <p class="text-muted">Nilai anggota lain di kelompokmu. Identitas pemberi nilai tidak ditampilkan kepada mahasiswa yang dinilai.</p>
        @endif
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Mahasiswa</th><th>Prodi</th><th>{{ $mhs ? 'Skor yang Anda berikan' : 'Rekap teman sejawat' }}</th></tr></thead>
            <tbody>
            @foreach($members as $member)
                @php
                    $aggregate = $peer->get($member->mahasiswa_id);
                    $isSelf = $mhs && (int) $mhs->mahasiswa_id === (int) $member->mahasiswa_id;
                @endphp
                <tr>
                    <td>
                        {{ $member->nama }} @if((int) $group->ketua_id === (int) $member->mahasiswa_id)<span class="badge bg-label-primary">Ketua</span>@endif
                        <small class="d-block text-muted">NIM: {{ $member->nim }}</small>
                    </td>
                    <td>{{ (int) $member->jurusan_id === 13211 ? 'Gizi' : 'Farmasi' }}</td>
                    <td>
                        @if($mhs && !$isSelf && $open)
                            <form method="POST" action="{{ route('mahasiswa.kkn.peer', $group->id) }}" class="d-flex gap-2">
                                @csrf
                                <input type="hidden" name="dinilai_id" value="{{ $member->mahasiswa_id }}">
                                <input class="form-control form-control-sm w-auto" type="number" name="nilai" aria-label="Nilai {{ $member->nama }}" min="0" max="100" step="0.01" value="{{ $ownPeer->get($member->mahasiswa_id) }}" required>
                                <button class="btn btn-sm btn-outline-primary">Simpan</button>
                            </form>
                        @elseif($mhs)
                            {{ $ownPeer->get($member->mahasiswa_id) ?? '—' }}
                        @elseif((int) ($aggregate?->jumlah ?? 0) === $memberCount - 1)
                            {{ number_format($aggregate->rerata, 2, ',', '.') }}
                        @else
                            Belum lengkap ({{ $aggregate?->jumlah ?? 0 }}/{{ $memberCount - 1 }})
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>

    <div class="card card-body mb-3">
        <h5>Program Kerja, Logbook & Laporan</h5>
        @if($open)
            <form method="POST" enctype="multipart/form-data" action="{{ route('mahasiswa.kkn.submit', $group->id) }}" class="row g-2 mb-3">
                @csrf
                <label class="col-md-6">Jenis kiriman<select class="form-select" name="jenis">
                    <option value="logbook">Logbook Individu</option>
                    @if((int) $group->ketua_id === (int) $mhs->mahasiswa_id)
                        <option value="program" @selected(old('jenis') === 'program')>Program Kerja Kelompok</option>
                        <option value="laporan" @selected(old('jenis') === 'laporan')>Laporan Kelompok</option>
                    @endif
                </select></label>
                <label class="col-md-6">Tanggal kegiatan<input class="form-control" type="date" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required></label>
                <label class="col-12">Uraian<textarea name="isi" maxlength="5000" class="form-control" required>{{ old('isi') }}</textarea></label>
                <label class="col-md-8">Lampiran PDF (maks. 10 MB, wajib untuk laporan)<input class="form-control" type="file" name="file" accept=".pdf"></label>
                <p class="small text-muted mb-0">Hindari mencantumkan identitas atau data kesehatan warga. Untuk revisi, kirim ulang dan sebutkan nomor kiriman sebelumnya.</p>
                <div><button class="btn btn-primary">Kirim ke DPL</button></div>
            </form>
        @endif
        @forelse($submissions as $entry)
            <article class="border rounded p-3 my-2">
                <strong>#{{ $entry->id }} · {{ ucfirst($entry->jenis) }} · {{ $entry->tanggal }}</strong>
                @if($entry->jenis === 'logbook')<small class="d-block">{{ $members->firstWhere('mahasiswa_id', $entry->mahasiswa_id)?->nama ?? '—' }}</small>@endif
                <p class="my-2" style="white-space:pre-wrap">{{ $entry->isi }}</p>
                <span class="badge bg-label-info">{{ ucfirst($entry->status) }}</span>
                @if($entry->file)<a href="{{ route($mhs ? 'mahasiswa.kkn.file' : 'dosen.kkn.file', $entry->id) }}" class="ms-2">Unduh Lampiran</a>@endif
                @if($entry->catatan)<p class="small text-muted mt-2 mb-0">Catatan DPL: {{ $entry->catatan }}</p>@endif
                @if($access === 'dpl' || ($access === 'koordinator' && (int) $dosen->dosen_id === (int) $group->dpl_id))
                    <form method="POST" action="{{ route('dosen.kkn.review', $entry->id) }}" class="row g-2 mt-2">
                        @csrf @method('PATCH')
                        <label class="col-md-3">Tinjauan<select name="status" class="form-select"><option value="disetujui">Setujui</option><option value="revisi" @selected($entry->status === 'revisi')>Minta Revisi</option></select></label>
                        <label class="col-md-6">Catatan<input class="form-control" name="catatan" maxlength="2000" value="{{ $entry->catatan }}"></label>
                        <div class="col-md-3 align-self-end"><button class="btn btn-outline-primary">Simpan Tinjauan</button></div>
                    </form>
                @endif
            </article>
        @empty
            <p class="text-muted mb-0">Belum ada kiriman.</p>
        @endforelse
        <div class="mt-2">{{ $submissions->links('pagination::bootstrap-5') }}</div>
    </div>
@endif
@endsection
