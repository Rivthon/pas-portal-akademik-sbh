<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Evaluasi;
use App\Models\KhsPublication;
use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use App\Services\EdomCompletionService;
use App\Support\KrsClassResolver;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RealRashid\SweetAlert\Facades\Alert;

class EdomController extends Controller
{
    public function index(Request $request)
    {
        $mahasiswa = Auth::guard('mahasiswa')->user();

        if (! $mahasiswa) {
            return redirect()->back()->with('error', 'Mahasiswa tidak ditemukan.');
        }

        $tahunAkademikAktif = TahunAkademik::where('status_ta', 1)
            ->first(['ta_id', 'nama', 'semester', 'status_ta']);

        if (! $tahunAkademikAktif) {
            return redirect()->back()->with('error', 'Tidak ada Tahun Akademik aktif.');
        }

        $requestedTaId = $request->integer('ta_id');
        $selectedTaId = $requestedTaId ?: (int) $tahunAkademikAktif->ta_id;
        $activeTA = TahunAkademik::find($selectedTaId);

        if (! $activeTA) {
            abort(404, 'Tahun Akademik tidak ditemukan.');
        }

        // TA selain TA aktif hanya boleh diakses jika mahasiswa memiliki KRS pada TA tersebut.
        if ($requestedTaId && ! Krs::where('mahasiswa_id', $mahasiswa->mahasiswa_id)
            ->where('ta_id', $selectedTaId)
            ->exists()) {
            abort(404, 'Data EDOM untuk Tahun Akademik tersebut tidak ditemukan.');
        }

        $mahasiswaId = $mahasiswa->mahasiswa_id;
        $isHistorical = (int) $activeTA->ta_id !== (int) $tahunAkademikAktif->ta_id;

        // Seluruh data EDOM wajib berasal dari KRS pada TA yang sedang dipilih.
        $krsData = Krs::with([
            'kurikulum.mataKuliah',
            'kurikulum.dosenToMatakuliah.dosen',
        ])
            ->where('mahasiswa_id', $mahasiswaId)
            ->where('ta_id', $selectedTaId)
            ->whereNotNull('disetujui_pada')
            ->get();

        // Pada periode lama, hanya KRS yang sudah dicakup penerbitan KHS BAAK
        // yang boleh ditampilkan dan diisi EDOM-nya.
        if ($isHistorical) {
            $krsData = KhsPublication::filterPublishedKrs($krsData, $mahasiswa);
        }

        $existingRatings = DB::table('penilaian')
            ->where('mahasiswa_id', $mahasiswaId)
            ->whereIn('krs_id', $krsData->pluck('krs_id'))
            ->select('krs_id', 'dosen_id', 'kurikulum_id', 'jenis_dosen', 'jenis_kelas')
            ->distinct()
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->krs_id.'|'.$this->edomKey($row->dosen_id, $row->kurikulum_id, $row->jenis_dosen, $row->jenis_kelas) => true,
            ]);

        $krsList = $krsData->map(function ($krs) use ($existingRatings, $mahasiswa) {
            $searchKelas = KrsClassResolver::forKrs($krs, $mahasiswa);
            $dosenAssignments = collect($krs->kurikulum?->dosenToMatakuliah)
                ->filter(function ($dtm) use ($searchKelas) {
                    $jenisKelas = strtolower((string) ($dtm->jenis_kelas ?? ''));
                    $jenisDosen = strtolower((string) ($dtm->jenis_dosen ?? ''));

                    if ($jenisDosen === 'teori') {
                        return $jenisKelas === $searchKelas;
                    }

                    if ($jenisDosen === 'praktik') {
                        return $jenisKelas === $searchKelas || ($searchKelas === 'reguler' && $jenisKelas === '');
                    }

                    return $jenisKelas === $searchKelas;
                });

            return [
                'krs_id' => $krs->krs_id,
                'kurikulum_id' => $krs->kurikulum_id,
                'kode_matakuliah' => $krs->kurikulum?->mataKuliah?->matakuliah_id,
                'nama_matakuliah' => $krs->kurikulum?->mataKuliah?->nama ?? 'Tidak ada data',
                'dosen' => $dosenAssignments
                    ->map(function ($dtm) use ($existingRatings, $krs) {
                        $dosenId = (int) ($dtm->dosen?->dosen_id ?? 0);
                        $jenisDosen = strtolower(trim((string) ($dtm->jenis_dosen ?? '')));
                        $jenisKelas = $this->normalizeJenisKelas($dtm->jenis_kelas);

                        return [
                            'id' => $dosenId,
                            'nama' => $dtm->dosen?->nama ?? 'Tidak ada data',
                            'jenis_dosen' => $jenisDosen,
                            'jenis_kelas' => $jenisKelas,
                            'is_rated' => $existingRatings->has(
                                $krs->krs_id.'|'.$this->edomKey($dosenId, $krs->kurikulum_id, $jenisDosen, $jenisKelas)
                            ),
                        ];
                    })
                    ->filter(fn ($dosen) => $dosen['id'] > 0)
                    ->unique(fn ($dosen) => $dosen['id'].'_'.$dosen['jenis_dosen'])
                    ->values(),
            ];
        });

        $allFilled = $krsList->isNotEmpty() && $krsList->every(function ($item) {
            return collect($item['dosen'])->isNotEmpty()
                && collect($item['dosen'])->every(fn ($dosen) => $dosen['is_rated']);
        });
        if ($allFilled && ! $isHistorical && ! $mahasiswa->status_edom
            && app(EdomCompletionService::class)->isComplete($mahasiswa, $selectedTaId)) {
            $mahasiswa->update(['status_edom' => 1]);
        }

        activity_log(
            'akses_edom',
            'Mahasiswa mengakses EDOM Tahun Akademik '.$activeTA->nama.' '.$activeTA->semester
        );

        return view('mahasiswa.edom.index', compact(
            'mahasiswa',
            'activeTA',
            'tahunAkademikAktif',
            'selectedTaId',
            'isHistorical',
            'krsList',
            'allFilled'
        ));
    }

    public function form(Request $request, $krs_id)
    {
        try {
            // Ambil data KRS berdasarkan id dengan relasi terkait
            $krs = Krs::with(['kurikulum.mataKuliah', 'kurikulum.programStudi', 'tahunAjaran'])
                ->where('mahasiswa_id', auth('mahasiswa')->id())
                ->whereNotNull('disetujui_pada')
                ->findOrFail($krs_id);

            abort_if(
                $request->filled('ta_id') && (int) $request->integer('ta_id') !== (int) $krs->ta_id,
                404,
                'Data EDOM tidak sesuai dengan Tahun Akademik yang dipilih.'
            );

            $mahasiswa = $request->user('mahasiswa');
            $roster = $this->courseRoster($krs, $mahasiswa);
            $pending = $roster->where('is_rated', false)->values();
            $current = $request->filled('dosen_id')
                ? $pending->first(fn ($row) => $row['id'] === $request->integer('dosen_id')
                    && $row['jenis_dosen'] === strtolower(trim((string) $request->input('jenis_dosen'))))
                : $pending->first();
            if (! $current) {
                return redirect()->route('mahasiswa.edom.index', ['ta_id' => $krs->ta_id]);
            }
            $dosen_id = $current['id'];
            $jenis_dosen = $current['jenis_dosen'];

            // Ambil data dosen berdasarkan id
            $dosen = Dosen::findOrFail($dosen_id);

            // Ambil kurikulum_id dari KRS
            $kurikulum_id = $krs->kurikulum_id;

            $jenis_kelas = KrsClassResolver::forKrs($krs, auth('mahasiswa')->user());

            // Pastikan dosen memang ditugaskan pada metode dan kelas mahasiswa ini.
            $dosenData = DB::table('dosen_mata_kuliah')
                ->where('kurikulum_id', $kurikulum_id)
                ->where('dosen_id', $dosen_id)
                ->whereRaw('LOWER(jenis_dosen) = ?', [$jenis_dosen])
                ->where(function ($query) use ($jenis_kelas, $jenis_dosen) {
                    $query->whereRaw('LOWER(COALESCE(jenis_kelas, "")) = ?', [$jenis_kelas]);
                    if ($jenis_kelas === 'reguler' && $jenis_dosen === 'praktik') {
                        $query->orWhereNull('jenis_kelas')->orWhere('jenis_kelas', '');
                    }
                })
                ->select('dosen_id', 'jenis_dosen', 'jenis_kelas')
                ->first();

            if (! $dosenData) {
                return redirect()
                    ->route('mahasiswa.edom.index', array_filter(['ta_id' => $request->integer('ta_id')]))
                    ->with('error', 'Jenis dosen tidak ditemukan.');
            }

            // Masukkan jenis_dosen ke dalam $dosen
            $dosen->jenis_dosen = $dosenData->jenis_dosen;
            $jenis_kelas = $this->normalizeJenisKelas($dosenData->jenis_kelas) ?? $jenis_kelas;

            // Ambil semua pertanyaan dari tabel evaluasi
            $evaluasis = Evaluasi::all();

            // Return view dengan data lengkap
            return view('mahasiswa.edom.form', [
                'krs' => $krs,
                'dosen' => $dosen,
                'evaluasis' => $evaluasis,
                'jenis_dosen' => $dosenData->jenis_dosen,
                'jenis_kelas' => $jenis_kelas,
                'courseRoster' => $roster,
                'hasNext' => $pending->count() > 1,
                'title' => 'Formulir EDOM', // Judul halaman
            ]);
        } catch (ModelNotFoundException $e) {
            // Redirect kembali jika data tidak ditemukan
            return redirect()
                ->route('mahasiswa.edom.index', array_filter(['ta_id' => $request->integer('ta_id')]))
                ->with('error', 'Data tidak ditemukan atau tidak valid.');
        }
    }

    public function submit(Request $request, $krs_id, $dosen_id)
    {
        $mahasiswaId = auth('mahasiswa')->id();
        $jenisDosen = strtolower(trim((string) $request->input('jenis_dosen')));

        // Cari data KRS berdasarkan ID
        $krs = Krs::with('kurikulum')
            ->where('mahasiswa_id', $mahasiswaId)
            ->whereNotNull('disetujui_pada')
            ->find($krs_id);
        if (! $krs || ! Dosen::find($dosen_id)) {
            return redirect()
                ->route('mahasiswa.edom.index', array_filter(['ta_id' => $request->integer('ta_id')]))
                ->with('error', 'Data tidak valid.');
        }
        abort_if($request->filled('ta_id') && $request->integer('ta_id') !== (int) $krs->ta_id, 404);

        // Ambil `kurikulum_id` dari `KRS`
        $kurikulum_id = $krs->kurikulum_id;
        $jenisKelas = KrsClassResolver::forKrs($krs, auth('mahasiswa')->user());

        $assignment = DB::table('dosen_mata_kuliah')
            ->where('kurikulum_id', $kurikulum_id)
            ->where('dosen_id', $dosen_id)
            ->whereRaw('LOWER(jenis_dosen) = ?', [$jenisDosen])
            ->where(function ($query) use ($jenisKelas, $jenisDosen) {
                $query->whereRaw('LOWER(COALESCE(jenis_kelas, "")) = ?', [$jenisKelas]);
                if ($jenisKelas === 'reguler' && $jenisDosen === 'praktik') {
                    $query->orWhereNull('jenis_kelas')->orWhere('jenis_kelas', '');
                }
            })
            ->first(['jenis_dosen', 'jenis_kelas']);

        if (! $assignment) {
            return redirect()
                ->route('mahasiswa.edom.index', array_filter(['ta_id' => $request->integer('ta_id')]))
                ->with('error', 'Penugasan dosen tidak sesuai dengan kelas mahasiswa.');
        }

        $jenisDosen = strtolower((string) $assignment->jenis_dosen);
        $jenisKelas = $this->normalizeJenisKelas($assignment->jenis_kelas) ?? $jenisKelas;

        // 🛡️ Proteksi duplikasi: cek apakah sudah pernah submit untuk kombinasi ini
        $existingRating = DB::table('penilaian')
            ->where('mahasiswa_id', $mahasiswaId)
            ->where('krs_id', $krs->krs_id)
            ->where('dosen_id', $dosen_id)
            ->where('kurikulum_id', $kurikulum_id)
            ->where('jenis_dosen', $jenisDosen)
            ->where('jenis_kelas', $jenisKelas);

        if ($existingRating->exists()) {
            Alert::error('Error', 'Anda sudah mengisi evaluasi untuk dosen ini. Data tidak dapat diubah.');

            return redirect()->route('mahasiswa.edom.index', array_filter(['ta_id' => $request->integer('ta_id')]));
        }

        // Validasi input form
        $validatedData = $request->validate([
            'responses' => 'required|array',
            'responses.*' => 'required|in:1,2,3,4,5',
            'suggestion' => 'nullable|string|max:255',
        ]);

        $expectedEvaluationIds = Evaluasi::query()
            ->pluck('eval_id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values();
        $submittedEvaluationIds = collect(array_keys($validatedData['responses']))
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($expectedEvaluationIds->isEmpty() || $submittedEvaluationIds->all() !== $expectedEvaluationIds->all()) {
            throw ValidationException::withMessages([
                'responses' => 'Seluruh pertanyaan EDOM yang valid wajib dijawab.',
            ]);
        }

        // 🔒 Gunakan DB Transaction untuk konsistensi data
        DB::beginTransaction();
        try {
            $mahasiswa = Mahasiswa::query()->lockForUpdate()->findOrFail($mahasiswaId);
            if ($existingRating->exists()) {
                DB::rollBack();

                return redirect()->route('mahasiswa.edom.form', ['krs_id' => $krs->krs_id, 'ta_id' => $krs->ta_id]);
            }
            // Batch insert semua penilaian sekaligus (1 query, bukan N query)
            $penilaianData = [];
            $now = now();

            foreach ($validatedData['responses'] as $evaluasi_id => $nilai) {
                $penilaianData[] = [
                    'mahasiswa_id' => $mahasiswaId,
                    'dosen_id' => $dosen_id,
                    'krs_id' => $krs_id,
                    'kurikulum_id' => $kurikulum_id,
                    'evaluasi_id' => $evaluasi_id,
                    'nilai' => $nilai,
                    'jenis_dosen' => $jenisDosen,
                    'jenis_kelas' => $jenisKelas,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('penilaian')->insert($penilaianData);

            if (filled($validatedData['suggestion'] ?? null)) {
                DB::table('saran')->insert([
                    'mahasiswa_id' => $mahasiswaId,
                    'dosen_id' => $dosen_id,
                    'krs_id' => $krs_id,
                    'kurikulum_id' => $kurikulum_id,
                    'saran' => $validatedData['suggestion'],
                    'jenis_dosen' => $jenisDosen,
                    'jenis_kelas' => $jenisKelas,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (TahunAkademik::whereKey($krs->ta_id)->where('status_ta', 1)->exists()
                && app(EdomCompletionService::class)->isComplete($mahasiswa, $krs->ta_id)) {
                $mahasiswa->update(['status_edom' => 1]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error saat menyimpan EDOM:', [
                'mahasiswa_id' => $mahasiswaId,
                'dosen_id' => $dosen_id,
                'krs_id' => $krs_id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Terjadi kesalahan saat menyimpan data. Silakan coba lagi.')
                ->withInput();
        }

        activity_log('submit_edom', 'Mahasiswa mengisi EDOM untuk dosen ID: '.$dosen_id);
        $hasNext = $this->courseRoster($krs, $mahasiswa)->contains('is_rated', false);

        return $hasNext
            ? redirect()->route('mahasiswa.edom.form', ['krs_id' => $krs->krs_id, 'ta_id' => $krs->ta_id])
                ->with('success', 'Penilaian tersimpan. Silakan lanjut ke pengajar berikutnya.')
            : redirect()->route('mahasiswa.edom.index', ['ta_id' => $krs->ta_id])
                ->with('success', 'Penilaian mata kuliah ini selesai.');
    }

    public function konfirmasiEdom(Request $request, EdomCompletionService $edomCompletion)
    {
        $mahasiswa = Auth::guard('mahasiswa')->user();

        if (! $mahasiswa) {
            return redirect()->route('mahasiswa.edom.index')->with('error', 'Mahasiswa tidak ditemukan.');
        }

        $tahunAkademikAktif = TahunAkademik::where('status_ta', 1)->first();
        $selectedTaId = $request->integer('ta_id') ?: (int) ($tahunAkademikAktif?->ta_id ?? 0);
        $selectedTA = TahunAkademik::find($selectedTaId);
        $redirectParameters = array_filter(['ta_id' => $selectedTaId]);

        if (! $selectedTA) {
            return redirect()->route('mahasiswa.edom.index')
                ->with('error', 'Tahun Akademik EDOM tidak ditemukan.');
        }

        $krsRecords = Krs::with('kurikulum.mataKuliah')
            ->where('mahasiswa_id', $mahasiswa->mahasiswa_id)
            ->where('ta_id', $selectedTaId)
            ->whereNotNull('disetujui_pada')
            ->get();

        if ((int) $selectedTA->status_ta !== 1) {
            $krsRecords = KhsPublication::filterPublishedKrs($krsRecords, $mahasiswa);
        }

        $krsList = $krsRecords->pluck('krs_id');

        if ($krsList->isEmpty()) {
            Alert::error('Error', 'KRS pada Tahun Akademik yang dipilih tidak ditemukan.')->persistent('Close');

            return redirect()->route('mahasiswa.edom.index', $redirectParameters);
        }

        $edomStatus = $edomCompletion->status($mahasiswa, $selectedTaId);
        if (! $edomStatus['complete']) {
            Alert::error(
                'Error',
                $edomStatus['required'] === 0
                    ? 'Tidak ada data dosen untuk KRS pada Tahun Akademik ini.'
                    : 'Anda belum mengisi semua EDOM. Masih ada '.$edomStatus['remaining'].' dosen yang belum dinilai.'
            )->persistent('Close');

            return redirect()->route('mahasiswa.edom.index', $redirectParameters);
        }

        // status_edom adalah status semester aktif; EDOM historis cukup dibuktikan
        // oleh data penilaian per kurikulum agar tidak mengubah status TA berjalan.
        if ((int) $selectedTA->status_ta === 1) {
            $mahasiswa->update(['status_edom' => 1]);
        }

        activity_log(
            'konfirmasi_edom',
            'Mahasiswa mengkonfirmasi EDOM Tahun Akademik '.$selectedTA->nama.' '.$selectedTA->semester
        );
        Alert::success('Berhasil', 'Konfirmasi EDOM berhasil!');

        return redirect()->route('mahasiswa.edom.index', $redirectParameters);
    }

    private function normalizeJenisKelas(?string $jenisKelas): string
    {
        return match (strtolower(trim((string) $jenisKelas))) {
            'karyawan', 'reguler b' => 'karyawan',
            default => 'reguler',
        };
    }

    private function courseRoster(Krs $krs, Mahasiswa $mahasiswa)
    {
        $kelas = KrsClassResolver::forKrs($krs, $mahasiswa);
        $ratings = DB::table('penilaian')->where('krs_id', $krs->krs_id)
            ->where('mahasiswa_id', $mahasiswa->mahasiswa_id)
            ->get(['dosen_id', 'kurikulum_id', 'jenis_dosen', 'jenis_kelas'])
            ->mapWithKeys(fn ($row) => [$this->edomKey($row->dosen_id, $row->kurikulum_id, $row->jenis_dosen, $row->jenis_kelas) => true]);

        return DB::table('dosen_mata_kuliah as a')->join('dosen as d', 'd.dosen_id', '=', 'a.dosen_id')
            ->where('a.kurikulum_id', $krs->kurikulum_id)
            ->where(function ($query) use ($kelas) {
                $query->whereRaw("LOWER(COALESCE(a.jenis_kelas, '')) = ?", [$kelas]);
                if ($kelas === 'reguler') {
                    $query->orWhere(fn ($q) => $q->whereRaw('LOWER(a.jenis_dosen) = ?', ['praktik'])
                        ->whereRaw("COALESCE(a.jenis_kelas, '') = ''"));
                }
            })
            ->orderBy('a.jenis_dosen')->orderBy('d.nama')->orderBy('a.dosen_id')
            ->get(['a.dosen_id', 'a.jenis_dosen', 'a.jenis_kelas', 'd.nama'])
            ->map(fn ($row) => [
                'id' => (int) $row->dosen_id,
                'nama' => $row->nama,
                'jenis_dosen' => strtolower(trim((string) $row->jenis_dosen)),
                'is_rated' => $ratings->has($this->edomKey($row->dosen_id, $krs->kurikulum_id, $row->jenis_dosen, $row->jenis_kelas)),
            ])->unique(fn ($row) => $row['id'].'|'.$row['jenis_dosen'])->values();
    }

    private function edomKey($dosenId, $kurikulumId, ?string $jenisDosen, ?string $jenisKelas): string
    {
        return implode('|', [
            (int) $dosenId,
            (int) $kurikulumId,
            strtolower(trim((string) $jenisDosen)),
            $this->normalizeJenisKelas($jenisKelas),
        ]);
    }
}
