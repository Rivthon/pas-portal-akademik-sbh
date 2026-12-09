<?php

namespace App\Http\Controllers\Admin\Penilaian;

use App\Http\Controllers\Controller;
use App\Models\KhsPublication;
use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Models\ProgramStudi;
use App\Models\TahunAkademik;
use Illuminate\Http\Request;

class NilaiController extends Controller
{
    public function index()
    {
        // Ambil semua program studi
        $programStudi = ProgramStudi::all();

        return view('admin.penilaian.nilai.index', [
            'programStudi' => $programStudi,
            'tahunAjaran' => $this->periodeAkademik()->reverse()->values(),
        ]);
    }

    public function getMahasiswaByProdiSemester(Request $request)
    {
        $data = $request->validate([
            'jurusan_id' => 'required|exists:program_studi,jurusan_id',
            'semester' => 'nullable|integer|min:1|max:14',
            'ta_id' => 'nullable|integer|exists:tahun_ajaran,ta_id',
        ]);

        $periode = $this->periodeSampai(isset($data['ta_id']) ? (int) $data['ta_id'] : null);
        $mahasiswa = Mahasiswa::where('jurusan_id', $data['jurusan_id'])
            ->whereHas('krs', function ($query) use ($data, $periode) {
                $query->whereNotNull('krs.khs')->whereRaw("TRIM(krs.khs) != ''")
                    ->whereIn('krs.ta_id', KhsPublication::query()->select('ta_id')
                        ->where('program_studi_id', $data['jurusan_id'])->whereIn('ta_id', $periode))
                    ->when($data['semester'] ?? null, fn ($q, $semester) => $q
                        ->whereHas('kurikulum.mataKuliah', fn ($mk) => $mk->where('smt', $semester)));
            })
            ->orderBy('nama')
            ->get(['mahasiswa_id', 'nama', 'nim']);

        return response()->json($mahasiswa);
    }

    public function getKRSByMahasiswa(Request $request, $mahasiswaId)
    {
        $data = $request->validate([
            'ta_id' => 'nullable|integer|exists:tahun_ajaran,ta_id',
        ]);

        try {
            // Validasi input mahasiswaId
            if (! $mahasiswaId || ! is_numeric($mahasiswaId)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'ID Mahasiswa tidak valid.',
                ], 400);
            }

            $mahasiswa = Mahasiswa::find($mahasiswaId);
            $krs = $mahasiswa ? Krs::with(['kurikulum.mataKuliah', 'tahunAjaran'])
                ->where('krs.mahasiswa_id', $mahasiswaId)
                ->whereIn('krs.ta_id', $this->periodeSampai(isset($data['ta_id']) ? (int) $data['ta_id'] : null))
                ->whereNotNull('krs.khs')
                ->whereRaw("TRIM(krs.khs) != ''")
                ->get() : collect();

            $krsData = ($mahasiswa ? KhsPublication::filterPublishedKrs($krs, $mahasiswa) : $krs)
                ->filter(fn (Krs $item) => $item->kurikulum?->mataKuliah !== null)
                ->map(fn (Krs $item) => [
                    'semester' => $item->kurikulum->mataKuliah->smt,
                    'sks' => $item->kurikulum->mataKuliah->sks,
                    'nama_mata_kuliah' => $item->kurikulum->mataKuliah->nama,
                    'kode_mk' => $item->kurikulum->mataKuliah->matakuliah_id,
                    'khs' => $item->khs,
                    'akhir' => $item->akhir,
                    'uas' => $item->uas,
                    'tahun_ajaran' => $item->tahunAjaran?->nama,
                    'ta_id' => $item->ta_id,
                ])
                ->sortBy('semester', SORT_NUMERIC)->groupBy('semester');

            // Cek apakah data ditemukan
            if ($krsData->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Belum ada nilai yang diterbitkan BAAK sampai periode ini.',
                ], 404);
            }

            // Kembalikan data dalam format JSON
            return response()->json([
                'status' => 'success',
                'message' => 'Data KRS berhasil ditemukan.',
                'data' => $krsData,
            ]);

        } catch (\Exception $e) {
            // Tangani error, log error jika diperlukan
            \Log::error('Error fetching KRS data: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan saat mengambil data KRS.',
            ], 500);
        }
    }

    private function periodeAkademik(): \Illuminate\Support\Collection
    {
        return TahunAkademik::all()->sortBy([
            fn ($a, $b) => strcmp(str_replace('/', '-', $a->nama), str_replace('/', '-', $b->nama)),
            fn ($a, $b) => (strtolower($a->semester) === 'genap') <=> (strtolower($b->semester) === 'genap'),
            ['ta_id', 'asc'],
        ])->values();
    }

    private function periodeSampai(?int $taId): array
    {
        $periode = $this->periodeAkademik();
        if ($taId !== null) {
            $index = $periode->search(fn ($ta) => (int) $ta->ta_id === $taId);
            $periode = $index === false ? collect() : $periode->take($index + 1);
        }

        return $periode->pluck('ta_id')->all();
    }
}
