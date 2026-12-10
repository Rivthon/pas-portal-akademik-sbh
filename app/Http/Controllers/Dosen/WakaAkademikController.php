<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Models\BerkasProgramStudi;
use App\Models\Jadwal;
use App\Models\JadwalPraktik;
use App\Models\Krs;
use App\Models\ProgramStudi;
use App\Models\Rps;
use App\Models\TahunAkademik;
use App\Support\KrsClassResolver;
use App\Support\StoredUpload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WakaAkademikController extends Controller
{
    private const PRODI = [15401, 48201, 13211];

    public function index(Request $request, string $modul = 'pengajaran')
    {
        $data = $request->validate([
            'prodi' => ['nullable', Rule::in(self::PRODI)],
            'ta_id' => ['nullable', 'integer', 'exists:tahun_ajaran,ta_id'],
            'periode' => ['nullable', Rule::in(['umum'])],
            'jenis' => ['nullable', Rule::in(['teori', 'praktik'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $prodi = $data['prodi'] ?? null;
        $tahun = TahunAkademik::orderByDesc('ta_id')->get();
        $taId = $data['ta_id'] ?? ($modul !== 'berkas' && ! $request->has('ta_id') ? $tahun->firstWhere('status_ta', 1)?->ta_id : null);
        $periode = $data['periode'] ?? null;
        $jenis = $data['jenis'] ?? 'teori';
        $search = trim($data['search'] ?? '');
        $ids = $prodi ? [(int) $prodi] : self::PRODI;
        $programs = ProgramStudi::whereIn('jurusan_id', self::PRODI)->orderBy('nama')->get();

        $model = $modul === 'pengajaran' && $jenis === 'praktik' ? JadwalPraktik::class : Jadwal::class;
        if ($modul === 'rps') {
            $query = Rps::with(['kurikulum.mataKuliah', 'kurikulum.programStudi', 'kurikulum.tahunAjaran', 'dosen'])
                ->whereHas('kurikulum', fn ($q) => $q->whereIn('jurusan_id', $ids)
                    ->when($taId, fn ($q) => $q->where('ta_id', $taId)))->orderByDesc('rps_id');
        } elseif ($modul === 'berkas') {
            $query = BerkasProgramStudi::with(['programStudi', 'tahunAkademik', 'pengunggah'])
                ->whereIn('jurusan_id', $ids)->where('aktif', true)
                ->kategoriPeriode($periode ?? ($taId ? (string) $taId : null))->latest('id');
        } else {
            $query = $model::with(['kurikulum.mataKuliah', 'programStudi', 'tahunAjaran'])
                ->whereIn('jurusan_id', $ids)->when($taId, fn ($q) => $q->where('ta_id', $taId))
                ->orderByDesc('ta_id')->orderBy('jurusan_id')->orderBy('id');
            if ($modul === 'pengajaran') {
                $query->with('kurikulum.dosenToMatakuliah.dosen')->withCount('pertemuan');
            } else {
                $query->with('nilaiSubmission.submitter');
            }
        }
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $filter) use ($modul, $like, $jenis, $model) {
                if ($modul === 'berkas') {
                    $filter->where('judul', 'like', $like)->orWhere('nama_file', 'like', $like)
                        ->orWhere('deskripsi', 'like', $like)
                        ->orWhereHas('pengunggah', fn ($q) => $q->where('nama', 'like', $like));

                    return;
                }

                $filter->whereHas('kurikulum.mataKuliah', fn ($q) => $q
                    ->where('nama', 'like', $like)->orWhere('matakuliah_id', 'like', $like));
                if ($modul === 'rps') {
                    $filter->orWhere('nama_file', 'like', $like)
                        ->orWhereHas('dosen', fn ($q) => $q->where('nama', 'like', $like));
                } elseif ($modul === 'nilai') {
                    $filter->orWhereHas('nilaiSubmission.submitter', fn ($q) => $q->where('nama', 'like', $like));
                } else {
                    $filter->orWhereHas('kurikulum.dosenToMatakuliah', fn ($q) => $q
                        ->whereRaw('LOWER(jenis_dosen) = ?', [$jenis])
                        ->whereRaw(
                            "CASE WHEN LOWER(TRIM(dosen_mata_kuliah.jenis_kelas)) IN ('karyawan', 'reguler b') THEN 1 ELSE 0 END = "
                            ."CASE WHEN LOWER(TRIM(".(new $model)->getTable().".jenis_kelas)) IN ('karyawan', 'reguler b') THEN 1 ELSE 0 END"
                        )
                        ->whereHas('dosen', fn ($dosen) => $dosen->where('nama', 'like', $like)));
                }
            });
        }
        $rows = $query->paginate(20)->withQueryString();

        return view('dosen.waka-akademik.index', compact('modul', 'rows', 'programs', 'tahun', 'prodi', 'taId', 'jenis', 'periode', 'search'));
    }

    public function nilaiDetail(Request $request, Jadwal $jadwal)
    {
        $this->ensureProdi($jadwal->jurusan_id);
        $jadwal->load(['kurikulum.mataKuliah', 'programStudi', 'tahunAjaran']);
        $modeQuiz = app(\App\Services\GradebookKhsSyncService::class)->isQuizPeriod((int) $jadwal->ta_id);
        $search = trim($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? '');
        $nilai = Krs::with('mahasiswa:mahasiswa_id,nama,nim,kelas')
            ->where('ta_id', $jadwal->ta_id)->where('kurikulum_id', $jadwal->kurikulum_id)
            ->when($search !== '', fn ($q) => $q->whereHas('mahasiswa', fn ($mhs) => $mhs
                ->where('nama', 'like', '%'.$search.'%')->orWhere('nim', 'like', '%'.$search.'%')))
            ->whereNotNull('disetujui_pada')->get()
            ->filter(fn (Krs $krs) => $krs->mahasiswa && KrsClassResolver::matches($krs, $jadwal, $krs->mahasiswa))
            ->sortBy('mahasiswa.nim');

        return view('dosen.waka-akademik.nilai', compact('jadwal', 'nilai', 'modeQuiz', 'search'));
    }

    public function rps(Rps $rps)
    {
        $this->ensureProdi($rps->kurikulum?->jurusan_id);

        return $this->download($rps->file, $rps->nama_file);
    }

    public function berkas(BerkasProgramStudi $berkas)
    {
        $this->ensureProdi($berkas->jurusan_id);
        abort_unless($berkas->aktif, 404);

        return $this->download($berkas->path, $berkas->nama_file);
    }

    public function lihatRps(Rps $rps)
    {
        $this->ensureProdi($rps->kurikulum?->jurusan_id);
        $path = StoredUpload::absolutePath($rps->file);
        abort_unless($path && mime_content_type($path) === 'application/pdf', 404, 'Pratinjau PDF tidak tersedia.');

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ensureProdi($id): void
    {
        abort_unless(in_array((int) $id, self::PRODI, true), 403);
    }

    private function download(?string $path, ?string $filename)
    {
        abort_unless(StoredUpload::exists($path), 404);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii(basename($filename ?: $path))) ?: 'dokumen';

        return StoredUpload::disk($path)->download($path, $name, ['Cache-Control' => 'private, no-store']);
    }
}
