<?php

namespace App\Http\Controllers;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use App\Support\StoredUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KknController extends Controller
{
    public const PRODI = [13211, 48201];

    public function admin()
    {
        return view('kkn.admin', [
            'tahun' => TahunAkademik::orderByDesc('ta_id')->get(),
            'dosen' => $this->eligibleLecturers()->orderBy('nama')->get(['dosen_id', 'nama']),
            'periods' => DB::table('kkn_periode as p')->leftJoin('dosen as d', 'd.dosen_id', '=', 'p.koordinator_id')
                ->orderByDesc('p.id')->get(['p.*', 'd.nama as koordinator']),
        ]);
    }

    public function createPeriod(Request $request)
    {
        $data = $request->validate([
            'ta_id' => ['required', 'integer', 'exists:tahun_ajaran,ta_id'],
            'nama' => ['required', 'string', 'max:150'],
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
            'koordinator_id' => ['required', 'integer', $this->lecturerRule()],
        ]);
        DB::table('kkn_periode')->insert($data);

        return back()->with('success', 'Periode dan koordinator KKN disimpan.');
    }

    public function dosen(Request $request)
    {
        $dosen = $request->user('dosen');
        $id = $dosen->dosen_id;
        $prodi = $dosen->programStudiDipimpin()->whereIn('jurusan_id', self::PRODI)->pluck('jurusan_id');
        $periods = DB::table('kkn_periode')->when(! $dosen->is_waka_akademik && $prodi->isEmpty(), fn ($q) => $q->where(fn ($q) => $q
            ->where('koordinator_id', $id)
            ->orWhereIn('id', DB::table('kkn_kelompok')->select('periode_id')->where('dpl_id', $id))
            ->orWhereIn('id', DB::table('kkn_kelompok as g')->join('kkn_lokakarya as l', 'l.kelompok_id', '=', 'g.id')
                ->join('kkn_uji as u', 'u.lokakarya_id', '=', 'l.id')->where('u.dosen_id', $id)->select('g.periode_id'))))
            ->latest('id')->paginate(15);

        return view('kkn.index', compact('periods'));
    }

    public function mahasiswa(Request $request)
    {
        $mhs = $request->user('mahasiswa');
        abort_unless(in_array((int) $mhs->jurusan_id, self::PRODI, true), 403);
        $groups = DB::table('kkn_peserta as m')->join('kkn_kelompok as g', 'g.id', '=', 'm.kelompok_id')
            ->join('kkn_periode as p', 'p.id', '=', 'g.periode_id')->where('m.mahasiswa_id', $mhs->mahasiswa_id)
            ->orderByDesc('p.id')->get(['g.id', 'g.nama', 'g.lokasi', 'p.nama as periode']);

        return view('kkn.index', compact('groups'));
    }

    public function period(Request $request, int $periode)
    {
        $period = $this->find('kkn_periode', $periode);
        $dosen = $request->user('dosen');
        $manage = ! $dosen->is_waka_akademik && (int) $period->koordinator_id === (int) $dosen->dosen_id;
        $groups = DB::table('kkn_kelompok')->where('periode_id', $periode)->orderBy('nama')->get()
            ->filter(fn ($g) => $this->staffAccess($dosen, $g, $period) !== null);
        abort_unless($manage || $dosen->is_waka_akademik || $groups->isNotEmpty(), 403);
        $dosenList = $manage ? $this->eligibleLecturers()->orderBy('nama')->get(['dosen_id', 'nama']) : collect();
        $students = $manage ? Mahasiswa::whereIn('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')
            ->whereNotIn('mahasiswa_id', DB::table('kkn_peserta')->where('periode_id', $periode)->select('mahasiswa_id'))
            ->orderBy('nama')->get(['mahasiswa_id', 'nama', 'nim', 'jurusan_id']) : collect();

        return view('kkn.period', compact('period', 'groups', 'manage', 'dosenList', 'students'));
    }

    public function createGroup(Request $request, int $periode)
    {
        $this->requireCoordinator($request, $periode);
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:100', Rule::unique('kkn_kelompok')->where('periode_id', $periode)],
            'lokasi' => ['required', 'string', 'max:255'],
            'dpl_id' => ['required', 'integer', $this->lecturerRule()],
            'ketua_id' => ['required', 'integer'],
            'anggota' => ['required', 'array', 'min:2', 'max:100'],
            'anggota.*' => ['required', 'integer', 'distinct', Rule::exists('mahasiswa', 'mahasiswa_id')
                ->whereIn('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')],
        ]);
        $ids = array_map('intval', $data['anggota']);
        if (! in_array((int) $data['ketua_id'], $ids, true) || Mahasiswa::whereIn('mahasiswa_id', $ids)->distinct()->count('jurusan_id') !== 2) {
            throw ValidationException::withMessages(['anggota' => 'Pilih anggota Gizi dan Farmasi. Ketua wajib termasuk dalam daftar anggota.']);
        }
        DB::transaction(function () use ($periode, $data, $ids) {
            DB::table('kkn_periode')->lockForUpdate()->find($periode);
            if (DB::table('kkn_peserta')->where('periode_id', $periode)->whereIn('mahasiswa_id', $ids)->exists()) {
                throw ValidationException::withMessages(['anggota' => 'Ada mahasiswa yang sudah masuk kelompok lain pada periode ini.']);
            }
            $id = DB::table('kkn_kelompok')->insertGetId(['periode_id' => $periode] + collect($data)->except('anggota')->all());
            DB::table('kkn_peserta')->insert(array_map(fn ($mhs) => ['periode_id' => $periode, 'kelompok_id' => $id, 'mahasiswa_id' => $mhs], $ids));
        });

        return back()->with('success', 'Kelompok campuran dan DPL berhasil disimpan.');
    }

    public function editGroup(Request $request, int $kelompok)
    {
        $editing = $this->find('kkn_kelompok', $kelompok);
        $this->requireCoordinator($request, $editing->periode_id);
        $period = $this->find('kkn_periode', $editing->periode_id);
        $membersLocked = $this->hasGroupActivity($kelompok);
        $memberIds = $this->members($kelompok)->pluck('m.mahasiswa_id')->map(fn ($id) => (int) $id)->all();
        $students = $membersLocked ? $this->members($kelompok)->get() : Mahasiswa::where(fn ($q) => $q
            ->whereIn('mahasiswa_id', $memberIds)
            ->orWhere(fn ($q) => $q->whereIn('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')
                ->whereNotIn('mahasiswa_id', DB::table('kkn_peserta')->where('periode_id', $period->id)->select('mahasiswa_id'))))
            ->orderBy('nama')->get(['mahasiswa_id', 'nama', 'nim', 'jurusan_id']);
        $dosenList = Dosen::where(fn ($q) => $q->where('dosen_id', $editing->dpl_id)
            ->orWhere(fn ($q) => $q->whereIn('jurusan_id', self::PRODI)->where('is_waka_akademik', false)
                ->whereNotIn('dosen_id', $this->groupExaminers($kelompok)->select('u.dosen_id'))))
            ->orderBy('nama')->get(['dosen_id', 'nama']);

        return view('kkn.period', ['manage' => true] + compact('editing', 'period', 'membersLocked', 'memberIds', 'students', 'dosenList'));
    }

    public function updateGroup(Request $request, int $kelompok)
    {
        $group = $this->find('kkn_kelompok', $kelompok);
        $this->requireCoordinator($request, $group->periode_id);
        DB::transaction(function () use ($request, $group, $kelompok) {
            DB::table('kkn_periode')->lockForUpdate()->find($group->periode_id);
            $current = DB::table('kkn_kelompok')->lockForUpdate()->find($kelompok);
            $oldIds = DB::table('kkn_peserta')->where('kelompok_id', $kelompok)->pluck('mahasiswa_id')->map(fn ($id) => (int) $id)->all();
            $locked = $this->hasGroupActivity($kelompok);
            $data = $request->validate([
                'nama' => ['required', 'string', 'max:100', Rule::unique('kkn_kelompok')->where('periode_id', $group->periode_id)->ignore($kelompok)],
                'lokasi' => ['required', 'string', 'max:255'],
                'dpl_id' => ['required', 'integer'],
                'ketua_id' => ['required', 'integer'],
                'anggota' => [$locked ? 'sometimes' : 'required', 'array', 'list', 'min:2', 'max:100'],
                'anggota.*' => ['required', 'integer', 'distinct'],
            ]);
            $ids = isset($data['anggota']) ? array_map('intval', $data['anggota']) : $oldIds;
            $added = array_values(array_diff($ids, $oldIds));
            $removed = array_values(array_diff($oldIds, $ids));
            if ($locked && ($added || $removed)) {
                throw ValidationException::withMessages(['anggota' => 'Susunan anggota sudah terkunci karena ada aktivitas KKN. Muat ulang halaman untuk melanjutkan.']);
            }
            if (! in_array((int) $data['ketua_id'], $ids, true)) {
                throw ValidationException::withMessages(['ketua_id' => 'Ketua wajib termasuk anggota kelompok.']);
            }
            if (($added || $removed) && (Mahasiswa::whereIn('mahasiswa_id', $ids)->whereIn('jurusan_id', self::PRODI)->distinct()->count('jurusan_id') !== 2
                || Mahasiswa::whereIn('mahasiswa_id', $added)->whereIn('jurusan_id', self::PRODI)->where('status_mhs', 'aktif')->count() !== count($added)
                || DB::table('kkn_peserta')->where('periode_id', $group->periode_id)->whereIn('mahasiswa_id', $added)->exists())) {
                throw ValidationException::withMessages(['anggota' => 'Kelompok wajib berisi Gizi dan Farmasi. Anggota baru harus aktif dan belum masuk kelompok lain pada periode ini.']);
            }
            if ((int) $data['dpl_id'] !== (int) $current->dpl_id && (! $this->eligibleLecturers()->whereKey($data['dpl_id'])->exists()
                || $this->groupExaminers($kelompok)->where('u.dosen_id', $data['dpl_id'])->exists())) {
                throw ValidationException::withMessages(['dpl_id' => 'Pilih DPL yang memenuhi syarat dan bukan penguji kelompok ini.']);
            }
            DB::table('kkn_kelompok')->where('id', $kelompok)->update(collect($data)->except('anggota')->all());
            if ($removed) {
                DB::table('kkn_peserta')->where('kelompok_id', $kelompok)->whereIn('mahasiswa_id', $removed)->delete();
            }
            if ($added) {
                DB::table('kkn_peserta')->insert(array_map(fn ($id) => ['periode_id' => $group->periode_id, 'kelompok_id' => $kelompok, 'mahasiswa_id' => $id], $added));
            }
        });

        return redirect()->route('dosen.kkn.period', $group->periode_id)->with('success', 'Perubahan kelompok KKN disimpan.');
    }

    private function groupExaminers(int $kelompok)
    {
        return DB::table('kkn_uji as u')->join('kkn_lokakarya as l', 'l.id', '=', 'u.lokakarya_id')->where('l.kelompok_id', $kelompok);
    }

    private function hasGroupActivity(int $kelompok): bool
    {
        return DB::table('kkn_kiriman')->where('kelompok_id', $kelompok)->exists()
            || DB::table('kkn_sejawat')->where('kelompok_id', $kelompok)->exists()
            || $this->groupExaminers($kelompok)->whereNotNull('u.nilai')->exists()
            || DB::table('kkn_nilai_individu as n')->join('kkn_lokakarya as l', 'l.id', '=', 'n.lokakarya_id')
                ->where('l.kelompok_id', $kelompok)->exists();
    }

    public function group(Request $request, int $kelompok)
    {
        $group = $this->find('kkn_kelompok', $kelompok);
        $period = $this->find('kkn_periode', $group->periode_id);
        $dosen = $request->routeIs('dosen.kkn.*') ? $request->user('dosen') : null;
        $mhs = $dosen ? null : $request->user('mahasiswa');
        $access = $dosen ? $this->staffAccess($dosen, $group, $period) : 'mahasiswa';
        abort_unless($access !== null, 403);
        if ($mhs) {
            $this->requireMember($mhs, $kelompok);
        }
        $members = $this->members($kelompok)->get();
        $memberCount = $members->count();
        $individualMembers = $members;
        $scopeIds = $access === 'kaprodi' ? $dosen->programStudiDipimpin()->whereIn('jurusan_id', self::PRODI)->pluck('jurusan_id')->all() : self::PRODI;
        $members = $access === 'penguji' ? collect() : $members->whereIn('jurusan_id', $scopeIds)->values();
        $lokakarya = DB::table('kkn_lokakarya')->where('kelompok_id', $kelompok)->get()->keyBy('tahap');
        $uji = DB::table('kkn_uji as u')->join('dosen as d', 'd.dosen_id', '=', 'u.dosen_id')
            ->whereIn('lokakarya_id', $lokakarya->pluck('id'))->get(['u.*', 'd.nama'])->groupBy('lokakarya_id');
        $individualMembers = $mhs ? $individualMembers->where('mahasiswa_id', $mhs->mahasiswa_id) : $individualMembers->whereIn('jurusan_id', $scopeIds);
        $individual = DB::table('kkn_rubrik_individu')->whereIn('lokakarya_id', $lokakarya->pluck('id'))->get()->keyBy('lokakarya_id');
        $individualScores = DB::table('kkn_nilai_individu')->whereIn('lokakarya_id', $individual->where('aktif', true)->keys())
            ->whereIn('mahasiswa_id', $individualMembers->pluck('mahasiswa_id'));
        $individualResults = (clone $individualScores)->selectRaw('lokakarya_id, mahasiswa_id, AVG(nilai) AS rerata, COUNT(*) AS jumlah')
            ->groupBy('lokakarya_id', 'mahasiswa_id')->get()->groupBy('lokakarya_id');
        $individualMine = $dosen ? $individualScores->where('dosen_id', $dosen->dosen_id)->get()->groupBy('lokakarya_id') : collect();
        $lockedWorkshops = DB::table('kkn_nilai_individu')->whereIn('lokakarya_id', $individual->keys())->distinct()->pluck('lokakarya_id')->all();
        $peer = in_array($access, ['koordinator', 'dpl', 'kaprodi', 'waka'], true)
            ? DB::table('kkn_sejawat')->where('kelompok_id', $kelompok)->whereIn('dinilai_id', $members->pluck('mahasiswa_id'))
                ->selectRaw('dinilai_id, AVG(nilai) AS rerata, COUNT(*) AS jumlah')->groupBy('dinilai_id')->get()->keyBy('dinilai_id') : collect();
        $ownPeer = $mhs ? DB::table('kkn_sejawat')->where('kelompok_id', $kelompok)->where('penilai_id', $mhs->mahasiswa_id)
            ->pluck('nilai', 'dinilai_id') : collect();
        $submissions = $access === 'penguji' ? collect() : DB::table('kkn_kiriman')->where('kelompok_id', $kelompok)
            ->when($mhs || $access === 'kaprodi', fn ($q) => $q->where(fn ($q) => $q->where('jenis', '!=', 'logbook')
                ->orWhereIn('mahasiswa_id', $mhs ? [$mhs->mahasiswa_id] : $members->pluck('mahasiswa_id'))))->latest('id')->paginate(15);
        $dosenList = $access === 'koordinator' ? $this->eligibleLecturers()->whereKeyNot($group->dpl_id)->orderBy('nama')->get(['dosen_id', 'nama']) : collect();

        $dpl = Dosen::whereKey($group->dpl_id)->value('nama');
        $open = $mhs && strtolower((string) $mhs->status_mhs) === 'aktif'
            && now()->toDateString() >= $period->mulai && now()->toDateString() <= $period->selesai;

        return view('kkn.group', compact('group', 'period', 'dosen', 'mhs', 'access', 'members', 'memberCount', 'lokakarya',
            'uji', 'peer', 'ownPeer', 'submissions', 'dosenList', 'dpl', 'open', 'individualMembers', 'individual',
            'individualResults', 'individualMine', 'lockedWorkshops'));
    }

    public function workshop(Request $request, int $kelompok)
    {
        $g = $this->find('kkn_kelompok', $kelompok);
        $this->requireCoordinator($request, $g->periode_id);
        $data = $request->validate([
            'tahap' => ['required', 'integer', 'between:1,3'],
            'penguji' => ['required', 'array', 'list', 'size:3'],
            'penguji.*' => ['required', 'integer', 'distinct', $this->lecturerRule(), Rule::notIn([$g->dpl_id])],
            'aspek' => ['required', 'string', 'max:2000'],
        ]);
        $aspects = array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['aspek']))));
        if (count($aspects) < 1 || count($aspects) > 10 || max(array_map('mb_strlen', $aspects)) > 150) {
            throw ValidationException::withMessages(['aspek' => 'Isi 1–10 aspek, satu per baris (maksimal 150 karakter per aspek).']);
        }
        DB::transaction(function () use ($kelompok, $data, $aspects) {
            $current = DB::table('kkn_kelompok')->lockForUpdate()->find($kelompok);
            if (in_array((int) $current->dpl_id, array_map('intval', $data['penguji']), true)) {
                throw ValidationException::withMessages(['penguji' => 'DPL tidak boleh menguji kelompoknya sendiri.']);
            }
            $workshop = DB::table('kkn_lokakarya')->where('kelompok_id', $kelompok)->where('tahap', $data['tahap'])->first();
            if ($workshop && (DB::table('kkn_uji')->where('lokakarya_id', $workshop->id)->whereNotNull('nilai')->exists()
                || DB::table('kkn_nilai_individu')->where('lokakarya_id', $workshop->id)->exists())) {
                throw ValidationException::withMessages(['penguji' => 'Rubrik dan penguji terkunci setelah penilaian dimulai.']);
            }
            $key = ['kelompok_id' => $kelompok, 'tahap' => $data['tahap']];
            DB::table('kkn_lokakarya')->updateOrInsert($key, ['aspek' => json_encode($aspects, JSON_THROW_ON_ERROR)]);
            $id = DB::table('kkn_lokakarya')->where($key)->value('id');
            DB::table('kkn_uji')->where('lokakarya_id', $id)->delete();
            DB::table('kkn_uji')->insert(array_map(fn ($dosen) => ['lokakarya_id' => $id, 'dosen_id' => $dosen], $data['penguji']));
        });

        return back()->with('success', 'Rubrik dan tiga penguji disimpan.');
    }

    public function grade(Request $request, int $lokakarya)
    {
        $l = $this->find('kkn_lokakarya', $lokakarya);
        $dosen = $request->user('dosen');
        DB::transaction(function () use ($request, $l, $dosen) {
            $g = DB::table('kkn_kelompok')->lockForUpdate()->find($l->kelompok_id);
            $current = $this->find('kkn_lokakarya', $l->id);
            $assigned = DB::table('kkn_uji')->where('lokakarya_id', $l->id)->where('dosen_id', $dosen->dosen_id);
            abort_unless(! $dosen->is_waka_akademik && (int) $g->dpl_id !== (int) $dosen->dosen_id && $assigned->exists(), 403);
            $count = count(json_decode($current->aspek, true, flags: JSON_THROW_ON_ERROR));
            $data = $request->validate(['skor' => ['required', 'array', 'list', 'size:'.$count],
                'skor.*' => ['required', 'numeric', 'between:0,100', 'decimal:0,2']]);
            $assigned->update(['skor' => json_encode($data['skor'], JSON_THROW_ON_ERROR), 'nilai' => round(array_sum($data['skor']) / $count, 2)]);
        });

        return back()->with('success', 'Nilai lokakarya disimpan.');
    }

    public function individualRubric(Request $request, int $lokakarya)
    {
        $workshop = $this->find('kkn_lokakarya', $lokakarya);
        $group = $this->find('kkn_kelompok', $workshop->kelompok_id);
        $this->requireCoordinator($request, $group->periode_id);
        $data = $request->validate(['aktif' => ['required', 'boolean'], 'aspek' => ['nullable', 'string', 'max:2000']]);
        DB::transaction(function () use ($group, $lokakarya, $data) {
            DB::table('kkn_kelompok')->lockForUpdate()->find($group->id);
            $rubrics = DB::table('kkn_rubrik_individu');
            $rubric = (clone $rubrics)->where('lokakarya_id', $lokakarya)->first();
            if (! $data['aktif']) {
                (clone $rubrics)->where('lokakarya_id', $lokakarya)->update(['aktif' => false]);

                return;
            }
            $aspects = isset($data['aspek'])
                ? array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['aspek'])), fn ($label) => $label !== ''))
                : ($rubric ? json_decode($rubric->aspek, true, flags: JSON_THROW_ON_ERROR) : []);
            if (count($aspects) < 1 || count($aspects) > 10 || max(array_map('mb_strlen', $aspects)) > 150) {
                throw ValidationException::withMessages(['aspek' => 'Isi 1–10 aspek individu, satu per baris (maksimal 150 karakter per aspek).']);
            }
            if ($rubric && DB::table('kkn_nilai_individu')->where('lokakarya_id', $lokakarya)->exists()
                && $aspects !== json_decode($rubric->aspek, true, flags: JSON_THROW_ON_ERROR)) {
                throw ValidationException::withMessages(['aspek' => 'Rubrik individu terkunci karena sudah ada nilai. Anda tetap bisa menonaktifkannya.']);
            }
            $rubrics->updateOrInsert(['lokakarya_id' => $lokakarya], ['aktif' => true, 'aspek' => json_encode($aspects, JSON_THROW_ON_ERROR)]);
        });

        return back()->with('success', $data['aktif'] ? 'Penilaian individu diaktifkan.' : 'Penilaian individu dinonaktifkan. Nilai tersimpan tetap disimpan.');
    }

    public function gradeIndividual(Request $request, int $lokakarya)
    {
        $workshop = $this->find('kkn_lokakarya', $lokakarya);
        $dosen = $request->user('dosen');
        DB::transaction(function () use ($request, $workshop, $lokakarya, $dosen) {
            $group = DB::table('kkn_kelompok')->lockForUpdate()->find($workshop->kelompok_id);
            abort_unless(! $dosen->is_waka_akademik && (int) $group->dpl_id !== (int) $dosen->dosen_id
                && DB::table('kkn_uji')->where(['lokakarya_id' => $lokakarya, 'dosen_id' => $dosen->dosen_id])->exists(), 403);
            $rubric = DB::table('kkn_rubrik_individu')->where('lokakarya_id', $lokakarya)->where('aktif', true)->first();
            abort_unless($rubric, 409, 'Penilaian individu belum aktif.');
            $count = count(json_decode($rubric->aspek, true, flags: JSON_THROW_ON_ERROR));
            $data = $request->validate([
                'mahasiswa_id' => ['required', 'integer', Rule::exists('kkn_peserta', 'mahasiswa_id')->where('kelompok_id', $group->id)],
                'skor' => ['required', 'array', 'list', 'size:'.$count],
                'skor.*' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            ]);
            DB::table('kkn_nilai_individu')->updateOrInsert([
                'lokakarya_id' => $lokakarya, 'dosen_id' => $dosen->dosen_id, 'mahasiswa_id' => $data['mahasiswa_id'],
            ], ['skor' => json_encode($data['skor'], JSON_THROW_ON_ERROR), 'nilai' => round(array_sum($data['skor']) / $count, 2)]);
        });

        return back()->with('success', 'Nilai individu disimpan.');
    }

    public function peer(Request $request, int $kelompok)
    {
        $mhs = $request->user('mahasiswa');
        $this->requireMember($mhs, $kelompok);
        $g = $this->find('kkn_kelompok', $kelompok);
        $this->requireOpen($mhs, $g);
        $data = $request->validate([
            'dinilai_id' => ['required', 'integer', Rule::notIn([$mhs->mahasiswa_id]),
                Rule::exists('kkn_peserta', 'mahasiswa_id')->where('kelompok_id', $kelompok)],
            'nilai' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
        ]);
        DB::transaction(function () use ($kelompok, $mhs, $data) {
            DB::table('kkn_kelompok')->lockForUpdate()->find($kelompok);
            $this->requireMember($mhs, $kelompok);
            if (! DB::table('kkn_peserta')->where(['kelompok_id' => $kelompok, 'mahasiswa_id' => $data['dinilai_id']])->exists()) {
                throw ValidationException::withMessages(['dinilai_id' => 'Mahasiswa ini bukan lagi anggota kelompok.']);
            }
            DB::table('kkn_sejawat')->upsert([['kelompok_id' => $kelompok, 'penilai_id' => $mhs->mahasiswa_id] + $data],
                ['kelompok_id', 'penilai_id', 'dinilai_id'], ['nilai']);
        });

        return back()->with('success', 'Penilaian teman sejawat disimpan.');
    }

    public function submit(Request $request, int $kelompok)
    {
        $mhs = $request->user('mahasiswa');
        $this->requireMember($mhs, $kelompok);
        $g = $this->find('kkn_kelompok', $kelompok);
        $this->requireOpen($mhs, $g);
        $period = $this->find('kkn_periode', $g->periode_id);
        $data = $request->validate([
            'jenis' => ['required', Rule::in(['program', 'laporan', 'logbook'])],
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$period->mulai, 'before_or_equal:'.$period->selesai, 'before_or_equal:today'],
            'isi' => ['required', 'string', 'max:5000'],
            'file' => ['nullable', 'required_if:jenis,laporan', 'file', 'mimes:pdf', 'extensions:pdf', 'max:10240'],
        ]);
        abort_unless($data['jenis'] === 'logbook' || (int) $g->ketua_id === (int) $mhs->mahasiswa_id, 403);
        $path = $request->file('file')?->store('kkn/'.$kelompok, 'private');
        abort_if($path === false, 500, 'Berkas belum tersimpan.');
        try {
            DB::transaction(function () use ($kelompok, $mhs, $data, $path) {
                $current = DB::table('kkn_kelompok')->lockForUpdate()->find($kelompok);
                $this->requireMember($mhs, $kelompok);
                abort_unless($data['jenis'] === 'logbook' || (int) $current->ketua_id === (int) $mhs->mahasiswa_id, 403);
                DB::table('kkn_kiriman')->insert(array_replace($data, [
                    'kelompok_id' => $kelompok, 'mahasiswa_id' => $mhs->mahasiswa_id,
                    'file' => $path, 'created_at' => now(), 'updated_at' => now(),
                ]));
            });
        } catch (\Throwable $error) {
            if ($path) {
                StoredUpload::delete($path);
            }
            throw $error;
        }

        return back()->with('success', 'Kiriman tersimpan. Kiriman sebelumnya tetap ada.');
    }

    public function review(Request $request, int $kiriman)
    {
        $entry = $this->find('kkn_kiriman', $kiriman);
        $g = $this->find('kkn_kelompok', $entry->kelompok_id);
        $dosen = $request->user('dosen');
        abort_unless(! $dosen->is_waka_akademik && (int) $dosen->dosen_id === (int) $g->dpl_id, 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['disetujui', 'revisi'])],
            'catatan' => ['required_if:status,revisi', 'nullable', 'string', 'max:2000'],
        ]);
        DB::table('kkn_kiriman')->where('id', $kiriman)->update($data + ['updated_at' => now()]);

        return back()->with('success', 'Tinjauan DPL disimpan.');
    }

    public function file(Request $request, int $kiriman)
    {
        $entry = $this->find('kkn_kiriman', $kiriman);
        $g = $this->find('kkn_kelompok', $entry->kelompok_id);
        if ($request->routeIs('mahasiswa.kkn.*')) {
            $mhs = $request->user('mahasiswa');
            $this->requireMember($mhs, $g->id);
            abort_if($entry->jenis === 'logbook' && (int) $entry->mahasiswa_id !== (int) $mhs->mahasiswa_id, 403);
        } else {
            $dosen = $request->user('dosen');
            $access = $this->staffAccess($dosen, $g, $this->find('kkn_periode', $g->periode_id));
            abort_unless(in_array($access, ['koordinator', 'dpl', 'kaprodi', 'waka'], true), 403);
            if ($access === 'kaprodi' && $entry->jenis === 'logbook') {
                abort_unless($dosen->programStudiDipimpin()->whereIn('jurusan_id', self::PRODI)
                    ->where('jurusan_id', Mahasiswa::whereKey($entry->mahasiswa_id)->value('jurusan_id'))->exists(), 403);
            }
        }
        abort_unless(StoredUpload::exists($entry->file), 404);

        return StoredUpload::disk($entry->file)->download($entry->file, 'KKN-'.$kiriman.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    private function eligibleLecturers()
    {
        return Dosen::whereIn('jurusan_id', self::PRODI)->where('is_waka_akademik', false);
    }

    private function lecturerRule()
    {
        return Rule::exists('dosen', 'dosen_id')->whereIn('jurusan_id', self::PRODI)->where('is_waka_akademik', false);
    }

    private function members(int $id)
    {
        return DB::table('kkn_peserta as p')->join('mahasiswa as m', 'm.mahasiswa_id', '=', 'p.mahasiswa_id')
            ->where('p.kelompok_id', $id)->orderBy('m.nama')->select('m.mahasiswa_id', 'm.nama', 'm.nim', 'm.jurusan_id');
    }

    private function find(string $table, int $id): object
    {
        $row = DB::table($table)->find($id);
        abort_unless($row, 404);

        return $row;
    }

    private function requireCoordinator(Request $request, int $id): void
    {
        $dosen = $request->user('dosen');
        abort_unless(! $dosen->is_waka_akademik && (int) $this->find('kkn_periode', $id)->koordinator_id === (int) $dosen->dosen_id, 403);
    }

    private function requireMember(Mahasiswa $mhs, int $id): void
    {
        abort_unless(in_array((int) $mhs->jurusan_id, self::PRODI, true)
            && DB::table('kkn_peserta')->where('kelompok_id', $id)->where('mahasiswa_id', $mhs->mahasiswa_id)->exists(), 403);
    }

    private function requireOpen(Mahasiswa $mhs, object $g): void
    {
        $p = $this->find('kkn_periode', $g->periode_id);
        $today = now()->toDateString();
        abort_unless(strtolower((string) $mhs->status_mhs) === 'aktif' && $today >= $p->mulai && $today <= $p->selesai, 403, 'Periode pengisian KKN tidak aktif.');
    }

    private function staffAccess(Dosen $dosen, object $g, object $p): ?string
    {
        $id = (int) $dosen->dosen_id;
        if ($dosen->is_waka_akademik) return 'waka';
        if ((int) $p->koordinator_id === $id) return 'koordinator';
        if ((int) $g->dpl_id === $id) return 'dpl';
        $prodi = $dosen->programStudiDipimpin()->whereIn('jurusan_id', self::PRODI)->pluck('jurusan_id');
        if ($this->members($g->id)->whereIn('m.jurusan_id', $prodi)->exists()) return 'kaprodi';
        if (DB::table('kkn_uji as u')->join('kkn_lokakarya as l', 'l.id', '=', 'u.lokakarya_id')
            ->where('l.kelompok_id', $g->id)->where('u.dosen_id', $id)->exists()) return 'penguji';

        return null;
    }
}
