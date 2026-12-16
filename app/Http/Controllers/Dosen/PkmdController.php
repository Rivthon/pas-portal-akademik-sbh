<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use App\Support\PkmdRubric;
use App\Support\StoredUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class PkmdController extends Controller
{
    public const PRODI = 15401;

    public static function manages(Dosen $dosen): bool
    {
        return $dosen->programStudiDipimpin()->where('jurusan_id', self::PRODI)->exists()
            || $dosen->programStudiSebagaiSekprodi()->where('jurusan_id', self::PRODI)->exists();
    }

    public static function menuAccess(Dosen $dosen): bool
    {
        return self::manages($dosen) || (Schema::hasTable('pkmd_petugas')
            && (DB::table('pkmd_petugas')->where('dosen_id', $dosen->dosen_id)->exists()
                || DB::table('pkmd_kelompok')->where('dpl_id', $dosen->dosen_id)->exists()));
    }

    public function index(Request $request)
    {
        $dosen = $request->user('dosen');
        $manage = self::manages($dosen);
        abort_unless($dosen->is_waka_akademik || self::menuAccess($dosen), 403);
        $periodes = DB::table('pkmd_periode')->when(! $manage && ! $dosen->is_waka_akademik, fn ($q) => $q
            ->where(function ($q) use ($dosen) {
                $q->whereIn('id', DB::table('pkmd_petugas')->select('periode_id')->where('dosen_id', $dosen->dosen_id))
                    ->orWhereIn('id', DB::table('pkmd_kelompok')->select('periode_id')->where('dpl_id', $dosen->dosen_id));
            }))->latest('id')->paginate(15);

        return view('pkmd.index', ['periodes' => $periodes, 'manage' => $manage, 'tahun' => $manage ? TahunAkademik::orderByDesc('ta_id')->get() : collect()]);
    }

    public function createPeriod(Request $request)
    {
        $this->requireManager($request);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'], 'ta_id' => ['required', 'integer', 'exists:tahun_ajaran,ta_id'],
            'mulai' => ['required', 'date_format:Y-m-d'], 'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);
        $id = DB::table('pkmd_periode')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('dosen.pkmd.periode', $id)->with('success', 'Periode PKMD dibuat.');
    }

    public function period(Request $request, int $periode)
    {
        $period = $this->findPeriod($periode);
        $dosen = $request->user('dosen');
        $manage = self::manages($dosen);
        $petugas = DB::table('pkmd_petugas')->join('dosen', 'dosen.dosen_id', '=', 'pkmd_petugas.dosen_id')
            ->where('periode_id', $periode)->orderBy('nama')->get(['pkmd_petugas.dosen_id', 'nama', 'peran']);
        $reviewer = $petugas->where('peran', 'penilai')->contains('dosen_id', $dosen->dosen_id);
        $groups = DB::table('pkmd_kelompok')->leftJoin('dosen', 'dosen.dosen_id', '=', 'pkmd_kelompok.dpl_id')
            ->where('periode_id', $periode)->get(['pkmd_kelompok.*', 'dosen.nama as dpl']);
        $ownGroups = $groups->where('dpl_id', $dosen->dosen_id)->pluck('id');
        abort_unless($manage || $dosen->is_waka_akademik || $ownGroups->isNotEmpty() || $petugas->contains('dosen_id', $dosen->dosen_id), 403);
        $peserta = DB::table('pkmd_peserta as p')->join('mahasiswa as m', 'm.mahasiswa_id', '=', 'p.mahasiswa_id')
            ->join('pkmd_kelompok as k', 'k.id', '=', 'p.kelompok_id')
            ->where('p.periode_id', $periode)->where('m.jurusan_id', self::PRODI)
            ->when(! $manage && ! $reviewer && ! $dosen->is_waka_akademik, fn ($q) => $q->whereIn('p.kelompok_id', $ownGroups))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.mb_substr($request->string('search')->toString(), 0, 100).'%';
                $q->where(fn ($q) => $q->where('m.nama', 'like', $term)->orWhere('m.nim', 'like', $term));
            })->orderBy('m.nama')->select('p.*', 'm.nama', 'm.nim', 'k.nama as kelompok')
            ->paginate(20)->withQueryString();

        $lecturers = $manage ? Dosen::orderBy('nama')->get(['dosen_id', 'nama']) : collect();
        $suggestedReviewers = $this->suggestedStaff($lecturers, ['lia indria sari', 'triswanti', 'devi kurniati']);
        $suggestedSpeakers = array_merge($suggestedReviewers,
            $this->suggestedStaff($lecturers, ['mukhlisiana ahmad', 'lala jamilah', 'dendy widianto']));

        return view('pkmd.periode', [
            'period' => $period, 'manage' => $manage, 'petugas' => $petugas, 'groups' => $groups, 'peserta' => $peserta,
            'lecturers' => $lecturers, 'suggestedStaff' => ['penilai' => $suggestedReviewers, 'pemateri' => $suggestedSpeakers],
            'students' => $manage ? Mahasiswa::where('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')
                ->whereNotIn('mahasiswa_id', DB::table('pkmd_peserta')->select('mahasiswa_id')->where('periode_id', $periode))
                ->orderBy('nama')->get(['mahasiswa_id', 'nama', 'nim']) : collect(),
            'canSeeScores' => $manage || $reviewer || $dosen->is_waka_akademik, 'canExport' => $manage || $dosen->is_waka_akademik,
        ]);
    }

    private function suggestedStaff($lecturers, array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            $matches = $lecturers->filter(fn ($dosen) => preg_match('/\b'.preg_quote($name, '/').'\b/i', $dosen->nama));
            if ($matches->count() === 1) {
                $ids[] = $matches->first()->dosen_id;
            }
        }

        return $ids;
    }

    public function staff(Request $request, int $periode)
    {
        $this->requireManager($request);
        $data = $request->validate([
            'penilai' => ['required', 'array', 'size:3'], 'penilai.*' => ['required', 'integer', 'distinct', 'exists:dosen,dosen_id'],
            'pemateri' => ['nullable', 'array', 'max:30'], 'pemateri.*' => ['required', 'integer', 'distinct', 'exists:dosen,dosen_id'],
        ]);
        DB::transaction(function () use ($periode, $data) {
            $this->findPeriod($periode, true);
            $existing = $this->reviewers($periode);
            $new = array_map('intval', $data['penilai']);
            sort($existing);
            sort($new);
            if ($existing !== $new && DB::table('pkmd_penilaian')->whereIn('peserta_id',
                DB::table('pkmd_peserta')->select('id')->where('periode_id', $periode))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['penilai' => 'Penilai tidak dapat diganti setelah penilaian dimulai.']);
            }
            foreach (['penilai', 'pemateri'] as $role) {
                DB::table('pkmd_petugas')->where('periode_id', $periode)->where('peran', $role)->delete();
                foreach ($data[$role] ?? [] as $id) {
                    DB::table('pkmd_petugas')->insert(['periode_id' => $periode, 'peran' => $role, 'dosen_id' => $id]);
                }
            }
        });

        return back()->with('success', 'Penilai dan pemateri disimpan.');
    }

    public function group(Request $request, int $periode)
    {
        $this->requireManager($request);
        $this->findPeriod($periode);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('pkmd_kelompok')->where('periode_id', $periode)],
            'lokasi' => ['required', 'string', 'max:255'], 'dpl_id' => ['required', 'integer', 'exists:dosen,dosen_id'],
        ]);
        DB::table('pkmd_kelompok')->insert($data + ['periode_id' => $periode]);

        return back()->with('success', 'Kelompok ditambahkan.');
    }

    public function enroll(Request $request, int $periode)
    {
        $this->requireManager($request);
        $this->findPeriod($periode);
        $data = $request->validate([
            'kelompok_id' => ['required', 'integer', Rule::exists('pkmd_kelompok', 'id')->where('periode_id', $periode)],
            'mahasiswa' => ['required', 'array', 'max:100'],
            'mahasiswa.*' => ['required', 'integer', 'distinct', Rule::exists('mahasiswa', 'mahasiswa_id')->where('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')],
        ]);
        DB::transaction(function () use ($data, $periode) {
            $this->findPeriod($periode, true);
            foreach ($data['mahasiswa'] as $id) {
                if (! DB::table('pkmd_peserta')->where('periode_id', $periode)->where('mahasiswa_id', $id)->exists()) {
                    DB::table('pkmd_peserta')->insert(['periode_id' => $periode, 'mahasiswa_id' => $id, 'kelompok_id' => $data['kelompok_id']]);
                }
            }
        });

        return back()->with('success', 'Peserta ditambahkan. Peserta yang sudah terdaftar tidak dipindahkan.');
    }

    public function assessment(Request $request, int $peserta)
    {
        $student = $this->participant($peserta);
        $dosen = $request->user('dosen');
        $reviewers = $this->reviewers($student->periode_id);
        $canGrade = in_array((int) $dosen->dosen_id, $reviewers, true);
        abort_unless($canGrade || self::manages($dosen) || $dosen->is_waka_akademik, 403);
        $scores = $this->scores($peserta);
        $mine = $scores[$dosen->dosen_id] ?? [];
        $summary = PkmdRubric::summary($reviewers, $scores);
        $canFinalize = self::manages($dosen);
        $notes = DB::table('pkmd_penilaian')->where('peserta_id', $peserta)->where('dosen_id', $dosen->dosen_id)->value('catatan');

        return view('pkmd.penilaian', compact('student', 'canGrade', 'canFinalize', 'mine', 'summary', 'notes'));
    }

    public function saveAssessment(Request $request, int $peserta)
    {
        $student = $this->participant($peserta);
        $id = (int) $request->user('dosen')->dosen_id;
        abort_unless(in_array($id, $this->reviewers($student->periode_id), true), 403);
        $rules = ['catatan' => ['nullable', 'string', 'max:2000'], 'skor' => ['required', 'array:'.implode(',', array_keys(PkmdRubric::RUBRICS))]];
        foreach (PkmdRubric::RUBRICS as $key => $rubric) {
            $rules['skor.'.$key] = ['present', 'array', 'size:'.count($rubric)];
            foreach ($rubric as $i => $unused) {
                $rules["skor.$key.$i"] = ['present', 'nullable', 'numeric', 'between:0,100', 'decimal:0,2'];
            }
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($student, $peserta, $id, $data) {
            $this->findPeriod($student->periode_id, true);
            abort_unless(in_array($id, $this->reviewers($student->periode_id), true), 403);
            $locked = DB::table('pkmd_peserta')->lockForUpdate()->find($peserta);
            abort_if($locked->finalized_at !== null, 409, 'Nilai PKMD sudah difinalisasi.');
            DB::table('pkmd_penilaian')->upsert([
                'peserta_id' => $peserta, 'dosen_id' => $id, 'skor' => json_encode($data['skor'], JSON_THROW_ON_ERROR),
                'catatan' => $data['catatan'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ], ['peserta_id', 'dosen_id'], ['skor', 'catatan', 'updated_at']);
        });
        activity_log('nilai_pkmd', 'Penilai menyimpan penilaian PKMD peserta #'.$peserta);

        return back()->with('success', 'Penilaian Anda disimpan.');
    }

    public function finalize(Request $request, int $peserta)
    {
        $this->requireManager($request);
        $student = $this->participant($peserta);
        DB::transaction(function () use ($request, $peserta, $student) {
            $this->findPeriod($student->periode_id, true);
            $locked = DB::table('pkmd_peserta')->lockForUpdate()->find($peserta);
            abort_if($locked->finalized_at !== null, 409);
            $summary = PkmdRubric::summary($this->reviewers($student->periode_id), $this->scores($peserta));
            if ($summary['final'] === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['nilai' => 'Ketiga penilai harus melengkapi semua komponen terlebih dahulu.']);
            }
            DB::table('pkmd_peserta')->where('id', $peserta)->update([
                'nilai_akhir' => $summary['final'], 'finalized_at' => now(), 'finalized_by' => $request->user('dosen')->dosen_id,
            ]);
        });
        activity_log('finalisasi_pkmd', 'Pengelola memfinalisasi nilai PKMD peserta #'.$peserta);

        return back()->with('success', 'Nilai akhir PKMD difinalisasi.');
    }

    public function activities(Request $request, int $peserta)
    {
        $student = $this->participant($peserta);
        $dosen = $request->user('dosen');
        $canReview = (int) $student->dpl_id === (int) $dosen->dosen_id;
        abort_unless($canReview || self::manages($dosen) || $dosen->is_waka_akademik
            || in_array((int) $dosen->dosen_id, $this->reviewers($student->periode_id), true), 403);
        $entries = DB::table('pkmd_kegiatan')->where('peserta_id', $peserta)->latest('id')->paginate(20);

        return view('pkmd.kegiatan', compact('student', 'entries', 'canReview'));
    }

    public function export(Request $request, int $periode)
    {
        $dosen = $request->user('dosen');
        abort_unless(self::manages($dosen) || $dosen->is_waka_akademik, 403);
        $this->findPeriod($periode);
        $rows = DB::table('pkmd_peserta as p')->join('mahasiswa as m', 'm.mahasiswa_id', '=', 'p.mahasiswa_id')
            ->join('pkmd_kelompok as k', 'k.id', '=', 'p.kelompok_id')
            ->where('p.periode_id', $periode)->where('m.jurusan_id', self::PRODI)
            ->orderBy('m.nim')->get(['m.nim', 'm.nama', 'k.nama as kelompok', 'p.nilai_akhir', 'p.finalized_at']);

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['NIM', 'Nama', 'Kelompok', 'Nilai Akhir', 'Status'], ',', '"', '');
            foreach ($rows as $row) {
                $values = array_map(function ($value) {
                    $value = (string) $value;

                    return preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value) ? "'".$value : $value;
                }, [$row->nim, $row->nama, $row->kelompok, $row->nilai_akhir, $row->finalized_at ? 'Final' : 'Belum Final']);
                fputcsv($output, $values, ',', '"', '');
            }
            fclose($output);
        }, 'rekap-pkmd-'.$periode.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function review(Request $request, int $kegiatan)
    {
        $entry = DB::table('pkmd_kegiatan')->find($kegiatan);
        abort_unless($entry, 404);
        $student = $this->participant($entry->peserta_id);
        abort_unless((int) $student->dpl_id === (int) $request->user('dosen')->dosen_id, 403);
        $data = $request->validate(['status' => ['required', Rule::in(['disetujui', 'revisi'])],
            'catatan' => ['required_if:status,revisi', 'nullable', 'string', 'max:2000']]);
        DB::table('pkmd_kegiatan')->where('id', $kegiatan)->update($data + ['updated_at' => now()]);

        return back()->with('success', 'Tinjauan kegiatan disimpan.');
    }

    public function file(Request $request, int $kegiatan)
    {
        $entry = DB::table('pkmd_kegiatan')->find($kegiatan);
        abort_unless($entry, 404);
        $student = $this->participant($entry->peserta_id);
        $dosen = $request->user('dosen');
        abort_unless(self::manages($dosen) || $dosen->is_waka_akademik || (int) $student->dpl_id === (int) $dosen->dosen_id
            || in_array((int) $dosen->dosen_id, $this->reviewers($student->periode_id), true), 403);
        abort_unless(StoredUpload::exists($entry->file), 404);

        return StoredUpload::disk($entry->file)->download($entry->file, 'PKMD-'.$kegiatan.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    private function requireManager(Request $request): void
    {
        abort_unless(self::manages($request->user('dosen')), 403);
    }

    private function findPeriod(int $id, bool $lock = false): object
    {
        $query = DB::table('pkmd_periode');
        $period = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($period, 404);

        return $period;
    }

    private function participant(int $id): object
    {
        $student = DB::table('pkmd_peserta as p')->join('mahasiswa as m', 'm.mahasiswa_id', '=', 'p.mahasiswa_id')
            ->join('pkmd_kelompok as k', 'k.id', '=', 'p.kelompok_id')->where('m.jurusan_id', self::PRODI)
            ->where('p.id', $id)->first(['p.*', 'm.nama', 'm.nim', 'k.nama as kelompok', 'k.dpl_id']);
        abort_unless($student, 404);

        return $student;
    }

    private function reviewers(int $periode): array
    {
        return DB::table('pkmd_petugas')->where('periode_id', $periode)->where('peran', 'penilai')
            ->pluck('dosen_id')->map(fn ($id) => (int) $id)->all();
    }

    private function scores(int $peserta): array
    {
        return DB::table('pkmd_penilaian')->where('peserta_id', $peserta)->pluck('skor', 'dosen_id')
            ->map(fn ($data) => json_decode($data, true, flags: JSON_THROW_ON_ERROR))->all();
    }
}
