<?php

namespace App\Services;

use App\Models\BobotNilai;
use App\Models\Jadwal;
use App\Models\KhsPublication;
use App\Models\Krs;
use App\Models\LmsQuiz;
use App\Models\LmsTugas;
use App\Models\TahunAkademik;
use App\Support\KrsClassResolver;
use App\Support\QuizGradingRollout;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GradebookKhsSyncService
{
    /**
     * Sinkronkan persentase Gradebook (0-100) ke komponen tugas pada KHS.
     * Bobot tugas tidak diterapkan di sini agar tidak dihitung dua kali.
     */
    public function sync(Jadwal $jadwal): array
    {
        $jadwal->loadMissing(['kurikulum.mataKuliah', 'kurikulum.programStudi']);
        $weights = $this->weights($jadwal);

        if (KhsPublication::coversJadwal($jadwal)) {
            return ['synced' => 0, 'total_maksimal' => 0, 'bobot_tugas' => $weights['tugas'], 'reason' => 'KHS sudah diterbitkan BAAK. Batalkan penerbitan sebelum menyinkronkan ulang nilai.'];
        }

        $tugasList = LmsTugas::where('jadwal_id', $jadwal->id)
            ->with(['pengumpulan', 'targetMahasiswa'])
            ->get();
        $quizList = LmsQuiz::where('jadwal_id', $jadwal->id)
            ->with(['soal', 'attempts'])
            ->get();

        $totalMaksimal = (float) $tugasList->sum('nilai_maksimal')
            + (float) $quizList->sum(fn ($quiz) => $quiz->soal->sum('bobot'));
        $jumlahDinilai = $tugasList->sum(fn ($tugas) => $tugas->pengumpulan->whereNotNull('nilai')->count())
            + $quizList->sum(fn ($quiz) => $quiz->attempts
                ->where('status', 'graded')->whereNotNull('nilai_total')->count());

        if ($totalMaksimal <= 0 || $jumlahDinilai <= 0) {
            return [
                'synced' => 0,
                'total_maksimal' => $totalMaksimal,
                'bobot_tugas' => $weights['tugas'],
                'reason' => 'Belum ada nilai tugas atau quiz yang dapat disinkronkan.',
            ];
        }

        $pesertaKrs = Krs::with('mahasiswa')
            ->where('kurikulum_id', $jadwal->kurikulum_id)
            ->where('ta_id', $jadwal->ta_id)
            ->whereNotNull('disetujui_pada')
            ->whereHas('mahasiswa', fn ($query) => $query
                ->whereRaw("LOWER(TRIM(status_mhs)) = 'aktif'"))
            ->get()
            ->filter(fn (Krs $krs) => KrsClassResolver::matches($krs, $jadwal, $krs->mahasiswa));

        $pengumpulan = $tugasList->flatMap->pengumpulan
            ->keyBy(fn ($item) => $item->mahasiswa_id.'-'.$item->tugas_id);
        $attemptQuiz = $quizList->flatMap->attempts
            ->keyBy(fn ($item) => $item->mahasiswa_id.'-'.$item->quiz_id);
        if ($this->isQuizPeriod((int) $jadwal->ta_id)) {
            $components = $this->componentsForJadwal($jadwal, $pesertaKrs, $tugasList, $quizList);
            DB::transaction(function () use ($pesertaKrs, $components) {
                foreach ($pesertaKrs as $krs) {
                    $nilai = $components->get($krs->krs_id);
                    if ($nilai !== null) {
                        $krs->update(['tugas' => $nilai['tugas']]);
                        Krs::whereKey($krs->krs_id)->whereNull('quiz_manual')->update(['quiz' => $nilai['quiz_lms']]);
                    }
                }
            });

            return [
                'synced' => $components->count(),
                'total_maksimal' => $totalMaksimal,
                'bobot_tugas' => $weights['tugas'],
                'mode_quiz' => true,
                'reason' => $components->isEmpty() ? 'Belum ada peserta yang bisa disinkronkan.' : null,
            ];
        }

        DB::transaction(function () use (
            $pesertaKrs, $tugasList, $quizList, $pengumpulan, $attemptQuiz
        ) {
            foreach ($pesertaKrs as $krs) {
                $nilaiDiperoleh = 0;

                $tugasMahasiswa = $tugasList->filter(fn (LmsTugas $tugas) => $tugas
                    ->ditujukanKepada((int) $krs->mahasiswa_id));

                foreach ($tugasMahasiswa as $tugas) {
                    $item = $pengumpulan->get($krs->mahasiswa_id.'-'.$tugas->tugas_id);
                    if ($item && $item->nilai !== null) {
                        $nilaiDiperoleh += (float) $item->nilai;
                    }
                }

                foreach ($quizList as $quiz) {
                    $item = $attemptQuiz->get($krs->mahasiswa_id.'-'.$quiz->quiz_id);
                    if ($item && $item->status === 'graded' && $item->nilai_total !== null) {
                        $nilaiDiperoleh += (float) $item->nilai_total;
                    }
                }

                $totalMaksimalMahasiswa = (float) $tugasMahasiswa->sum('nilai_maksimal')
                    + (float) $quizList->sum(fn ($quiz) => $quiz->soal->sum('bobot'));
                $nilaiTugas = $this->normalizedScore($nilaiDiperoleh, $totalMaksimalMahasiswa);

                // Gradebook LMS hanya merupakan sumber komponen Tugas. Nilai akhir
                // dan huruf mutu dihitung ketika dosen menyimpan/mengajukan nilai
                // lengkap melalui modul Input Nilai, bukan setiap tugas dinilai.
                $krs->update([
                    'tugas' => $nilaiTugas,
                ]);
            }
        });

        return [
            'synced' => $pesertaKrs->count(),
            'total_maksimal' => $totalMaksimal,
            'bobot_tugas' => $weights['tugas'],
            'reason' => null,
        ];
    }

    public function isQuizPeriod(int $taId): bool
    {
        $periode = TahunAkademik::find($taId, ['nama', 'semester', 'quiz_grading_enabled']);

        return $periode !== null && QuizGradingRollout::enabled(
            $periode->nama,
            $periode->semester,
            (bool) $periode->quiz_grading_enabled,
            now('Asia/Jakarta'),
        );
    }

    /**
     * Nilai Quiz dihitung dari kuis yang telah dinilai untuk mahasiswa tersebut.
     * Data publikasi memakai komponen tersimpan, bukan skor LMS yang dapat berubah.
     */
    public function inputComponents(Collection $krsItems): Collection
    {
        $result = collect();
        foreach ($krsItems->groupBy('ta_id') as $taId => $items) {
            $modeQuiz = $this->isQuizPeriod((int) $taId);
            $jadwals = Jadwal::with('kurikulum.mataKuliah')
                ->where('ta_id', $taId)->whereIn('kurikulum_id', $items->pluck('kurikulum_id')->unique())
                ->orderBy('id')->get()->groupBy('kurikulum_id');

            foreach ($items->groupBy('kurikulum_id') as $kurikulumId => $courseItems) {
                $unmatched = $courseItems->keyBy('krs_id');
                foreach ($jadwals->get($kurikulumId, collect()) as $jadwal) {
                    $peserta = $unmatched->filter(fn (Krs $krs) => KrsClassResolver::matches($krs, $jadwal, $krs->mahasiswa));
                    if ($peserta->isEmpty()) {
                        continue;
                    }
                    $unmatched = $unmatched->except($peserta->keys()->all());
                    if (KhsPublication::coversJadwal($jadwal)) {
                        $peserta->each(fn (Krs $krs) => $result->put($krs->krs_id, ['locked' => true]));
                        continue;
                    }
                    if (! $modeQuiz) {
                        continue;
                    }
                    foreach ($this->componentsForJadwal($jadwal, $peserta) as $id => $component) {
                        $result->put($id, $component + ['locked' => false]);
                    }
                }
            }
        }

        return $result;
    }

    public function componentsForJadwal(
        Jadwal $jadwal, Collection $peserta, ?Collection $tugasList = null, ?Collection $quizList = null
    ): Collection {
        $tugasList ??= LmsTugas::where('jadwal_id', $jadwal->id)->with(['pengumpulan', 'targetMahasiswa'])->get();
        $quizList ??= LmsQuiz::where('jadwal_id', $jadwal->id)->with(['soal', 'attempts'])->get();
        $pengumpulan = $tugasList->flatMap->pengumpulan->keyBy(fn ($item) => $item->mahasiswa_id.'-'.$item->tugas_id);
        $attempts = $quizList->flatMap->attempts->where('status', 'graded')->whereNotNull('nilai_total')
            ->keyBy(fn ($item) => $item->mahasiswa_id.'-'.$item->quiz_id);
        $quizMax = $quizList->mapWithKeys(fn ($quiz) => [$quiz->quiz_id => (float) $quiz->soal->sum('bobot')]);

        return $peserta->mapWithKeys(function (Krs $krs) use ($tugasList, $pengumpulan, $attempts, $quizMax) {
            $poinTugas = $maksTugas = $poinQuiz = $maksQuiz = 0.0;
            $adaTugasDinilai = false;
            foreach ($tugasList as $tugas) {
                if (! $tugas->ditujukanKepada((int) $krs->mahasiswa_id)) {
                    continue;
                }
                $maksTugas += (float) $tugas->nilai_maksimal;
                $nilai = $pengumpulan->get($krs->mahasiswa_id.'-'.$tugas->tugas_id)?->nilai;
                $adaTugasDinilai = $adaTugasDinilai || $nilai !== null;
                $poinTugas += (float) $nilai;
            }
            foreach ($quizMax as $quizId => $maksimal) {
                $attempt = $attempts->get($krs->mahasiswa_id.'-'.$quizId);
                if ($attempt && $maksimal > 0) {
                    $poinQuiz += (float) $attempt->nilai_total;
                    $maksQuiz += $maksimal;
                }
            }

            // Nilai Tugas hasil sinkronisasi lama bisa mengandung skor kuis.
            // Jika cocok dengan rumus lama dan belum ada nilai tugas, jangan hitung dua kali.
            $nilaiTugas = $krs->tugas;
            if ($adaTugasDinilai) {
                $nilaiTugas = $this->normalizedScore($poinTugas, $maksTugas);
            } elseif ($maksQuiz > 0 && $krs->quiz === null && $nilaiTugas !== null
                && abs((float) $nilaiTugas - $this->normalizedScore($poinQuiz, $maksTugas + $quizMax->sum())) < 0.01) {
                $nilaiTugas = null;
            }

            $nilaiQuizLms = $maksQuiz > 0 ? $this->normalizedScore($poinQuiz, $maksQuiz) : null;

            return [$krs->krs_id => [
                'quiz' => $krs->quiz_manual ?? $nilaiQuizLms,
                'quiz_lms' => $nilaiQuizLms,
                'tugas' => $nilaiTugas,
            ]];
        });
    }

    public function normalizedScore(float $nilaiDiperoleh, float $totalMaksimal): float
    {
        if ($totalMaksimal <= 0) {
            return 0;
        }

        return round(max(0, min(100, ($nilaiDiperoleh / $totalMaksimal) * 100)), 2);
    }

    public function finalScore(array $scores, array $weights): float
    {
        return round(
            ((float) ($scores['uts'] ?? 0) * (float) ($weights['uts'] ?? 0) / 100)
            + ((float) ($scores['uas'] ?? 0) * (float) ($weights['uas'] ?? 0) / 100)
            + ((float) ($scores['tugas'] ?? 0) * (float) ($weights['tugas'] ?? 0) / 100)
            + ((float) ($scores['praktik'] ?? 0) * (float) ($weights['praktik'] ?? 0) / 100)
            + ((float) ($scores['absensi'] ?? 0) * (float) ($weights['absensi'] ?? 0) / 100),
            2
        );
    }

    public function letterGrade(float $nilai): string
    {
        return match (true) {
            $nilai >= 85.5 => 'A',
            $nilai >= 78.5 => 'AB',
            $nilai >= 74.5 => 'BA',
            $nilai >= 70.5 => 'B',
            $nilai >= 66.5 => 'BC',
            $nilai >= 59.5 => 'C',
            $nilai >= 45.5 => 'D',
            default => 'E',
        };
    }

    private function weights(Jadwal $jadwal): array
    {
        $programStudi = $jadwal->kurikulum?->programStudi;
        $mataKuliah = $jadwal->kurikulum?->mataKuliah;
        $bobotCustom = null;

        if ($programStudi && $mataKuliah && Schema::hasTable('bobot_nilai')) {
            $bobotCustom = BobotNilai::where('program_studi_id', $programStudi->jurusan_id)
                ->where('matakuliah_id', $mataKuliah->matakuliah_id)
                ->first();
        }

        return [
            'uts' => $bobotCustom?->persen_uts ?? $programStudi?->persen_uts ?? 0,
            'uas' => $bobotCustom?->persen_uas ?? $programStudi?->persen_uas ?? 0,
            'tugas' => $bobotCustom?->persen_tugas ?? $programStudi?->persen_tugas ?? 0,
            'absensi' => $bobotCustom?->persen_absen ?? $programStudi?->persen_absen ?? 0,
            'praktik' => $bobotCustom?->persen_praktik ?? $programStudi?->persen_praktik ?? 0,
        ];
    }
}
