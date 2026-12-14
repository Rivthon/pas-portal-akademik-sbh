<div class="border-top pt-3 mt-3">
    <h6>Penilaian Individu</h6>
    @if($access === 'koordinator')
        <details class="mb-3">
            <summary>Pengaturan individu · {{ $individualRubric?->aktif ? 'Aktif' : 'Nonaktif' }}</summary>
            <form method="POST" action="{{ route('dosen.kkn.individualRubric', $workshop->id) }}" class="row g-2 mt-1">
                @csrf
                @method('PATCH')
                <label class="col-md-4">Mode
                    <select class="form-select" name="aktif">
                        <option value="0" @selected(!$individualRubric?->aktif)>Kelompok saja</option>
                        <option value="1" @selected($individualRubric?->aktif)>Kelompok dan individu</option>
                    </select>
                </label>
                <label class="col-md-8">Rubrik individu (satu aspek per baris, bobot merata)
                    <textarea class="form-control" name="aspek" rows="3" maxlength="2000" @readonly($hasIndividualScores)>{{ implode("\n", $individualAspects ?: ['Penguasaan materi', 'Kemampuan menjawab pertanyaan', 'Kontribusi dalam presentasi']) }}</textarea>
                </label>
                <p class="small text-muted mb-0">Menonaktifkan penilaian individu tidak menghapus skor yang sudah disimpan.</p>
                <div><button class="btn btn-sm btn-outline-primary">Simpan Pengaturan Individu</button></div>
            </form>
        </details>
    @endif

    @if($individualRubric?->aktif)
        <p class="small text-muted">Nilai individu terpisah dari nilai kelompok dan muncul setelah tiga penguji selesai menilai mahasiswa tersebut.</p>
        @foreach($individualMembers as $participant)
            @php
                $result = $results->get($participant->mahasiswa_id);
                $saved = $myIndividualScores->get($participant->mahasiswa_id);
                $values = $saved ? json_decode($saved->skor, true) : [];
            @endphp
            <div class="border rounded px-3 py-2 mb-2">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <span><strong>{{ $participant->nama }}</strong> <small class="text-muted">{{ $participant->nim }}</small></span>
                    @if((int) ($result?->jumlah ?? 0) === 3)
                        <span>Nilai individu: <strong>{{ number_format($result->rerata, 2, ',', '.') }}</strong></span>
                    @else
                        <span class="text-muted">Belum lengkap ({{ $result?->jumlah ?? 0 }}/3)</span>
                    @endif
                </div>
                @if($canGradeIndividual)
                    <details class="mt-2">
                        <summary>{{ $saved ? 'Edit Nilai Individu Saya' : 'Isi Nilai Individu' }}</summary>
                        <form method="POST" action="{{ route('dosen.kkn.gradeIndividual', $workshop->id) }}" class="row g-2 my-1">
                            @csrf
                            <input type="hidden" name="mahasiswa_id" value="{{ $participant->mahasiswa_id }}">
                            @foreach($individualAspects as $i => $aspect)
                                <label class="col-md-4">{{ $aspect }}<input class="form-control" type="number" name="skor[]" min="0" max="100" step="0.01" value="{{ $values[$i] ?? '' }}" required></label>
                            @endforeach
                            <div class="col-12"><button class="btn btn-sm btn-primary">Simpan Nilai Individu</button></div>
                        </form>
                    </details>
                @endif
            </div>
        @endforeach
    @endif
</div>
