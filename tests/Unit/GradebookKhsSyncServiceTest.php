<?php

namespace Tests\Unit;

use App\Models\Jadwal;
use App\Models\Krs;
use App\Models\LmsQuiz;
use App\Models\LmsQuizAttempt;
use App\Models\LmsQuizSoal;
use App\Models\LmsPengumpulanTugas;
use App\Models\LmsTugas;
use App\Services\GradebookKhsSyncService;
use PHPUnit\Framework\TestCase;

class GradebookKhsSyncServiceTest extends TestCase
{
    public function test_quiz_points_are_separate_from_tasks_and_pending_attempts_are_excluded(): void
    {
        $krs = new Krs(['mahasiswa_id' => 1, 'tugas' => 85, 'absen' => 90]);
        $krs->krs_id = 1;

        $tugas = new LmsTugas(['nilai_maksimal' => 100]);
        $tugas->tugas_id = 1;
        $tugas->setRelation('pengumpulan', collect([
            new LmsPengumpulanTugas(['tugas_id' => 1, 'mahasiswa_id' => 1, 'nilai' => 60]),
        ]));

        $quizList = collect([[1, 30, 20, 'graded'], [2, 70, 60, 'graded'], [3, 50, null, 'submitted']])
            ->map(function ($data) {
                [$id, $max, $score, $status] = $data;
                $quiz = new LmsQuiz;
                $quiz->quiz_id = $id;
                $quiz->setRelation('soal', collect([new LmsQuizSoal(['bobot' => $max])]));
                $quiz->setRelation('attempts', collect([new LmsQuizAttempt([
                    'quiz_id' => $id, 'mahasiswa_id' => 1, 'status' => $status, 'nilai_total' => $score,
                ])]));

                return $quiz;
            });

        $result = (new GradebookKhsSyncService)->componentsForJadwal(new Jadwal, collect([$krs]), collect([$tugas]), $quizList);

        $this->assertSame(['quiz' => 80.0, 'quiz_lms' => 80.0, 'tugas' => 60.0], $result->get(1));
        $this->assertEquals(90, $krs->absen);

        $krs->quiz_manual = 0;
        $result = (new GradebookKhsSyncService)->componentsForJadwal(new Jadwal, collect([$krs]), collect([$tugas]), $quizList);
        $this->assertSame(['quiz' => 0, 'quiz_lms' => 80.0, 'tugas' => 60.0], $result->get(1));
    }

    public function test_gradebook_is_normalized_before_khs_weight_is_applied(): void
    {
        $service = new GradebookKhsSyncService;

        $nilaiTugas = $service->normalizedScore(160, 200);
        $nilaiAkhir = $service->finalScore(
            ['tugas' => $nilaiTugas],
            ['tugas' => 25]
        );

        $this->assertSame(80.0, $nilaiTugas);
        $this->assertSame(20.0, $nilaiAkhir);
    }

    public function test_normalized_gradebook_score_is_limited_to_zero_and_one_hundred(): void
    {
        $service = new GradebookKhsSyncService;

        $this->assertSame(100.0, $service->normalizedScore(120, 100));
        $this->assertSame(0.0, $service->normalizedScore(-10, 100));
        $this->assertSame(0.0, $service->normalizedScore(10, 0));
    }

    public function test_letter_grade_matches_existing_khs_thresholds(): void
    {
        $service = new GradebookKhsSyncService;

        $this->assertSame('A', $service->letterGrade(85.5));
        $this->assertSame('AB', $service->letterGrade(78.5));
        $this->assertSame('E', $service->letterGrade(45.49));
    }
}
