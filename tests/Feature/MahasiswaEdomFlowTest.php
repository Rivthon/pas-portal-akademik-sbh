<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Evaluasi;
use App\Models\Krs;
use App\Models\Setting;
use App\Models\TahunAkademik;
use App\Support\KrsClassResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MahasiswaEdomFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_one_course_flows_through_three_teachers_and_completes_without_comment_or_confirmation(): void
    {
        Setting::query()->update(['edom_enabled' => true]);
        $taId = TahunAkademik::where('status_ta', 1)->firstOrFail()->ta_id;
        $krs = Krs::where('ta_id', $taId)->whereNotNull('disetujui_pada')
            ->whereHas('mahasiswa', fn ($q) => $q->where('status_mhs', 'aktif'))
            ->whereHas('kurikulum.mataKuliah')->firstOrFail();
        $student = $krs->mahasiswa;
        $student->update(['status_edom' => 0]);
        Krs::where('ta_id', $taId)->where('mahasiswa_id', $student->mahasiswa_id)
            ->whereKeyNot($krs->krs_id)->update(['disetujui_pada' => null]);
        DB::table('penilaian')->where('krs_id', $krs->krs_id)->delete();
        DB::table('saran')->where('krs_id', $krs->krs_id)->delete();
        DB::table('dosen_mata_kuliah')->where('kurikulum_id', $krs->kurikulum_id)->delete();
        $teachers = Dosen::orderBy('nama')->orderBy('dosen_id')->limit(3)->get();
        $kelas = KrsClassResolver::forKrs($krs, $student);
        $assignmentId = (int) DB::table('dosen_mata_kuliah')->max('id');
        foreach ($teachers as $teacher) {
            DB::table('dosen_mata_kuliah')->insert([
                'id' => ++$assignmentId,
                'kurikulum_id' => $krs->kurikulum_id, 'dosen_id' => $teacher->dosen_id,
                'jenis_dosen' => 'teori', 'jenis_kelas' => $kelas,
            ]);
        }
        $index = route('mahasiswa.edom.index', ['ta_id' => $taId]);
        $form = route('mahasiswa.edom.form', ['krs_id' => $krs->krs_id, 'ta_id' => $taId]);
        $responses = Evaluasi::pluck('eval_id')->mapWithKeys(fn ($id) => [$id => 4])->all();
        $this->assertNotEmpty($responses);
        $this->actingAs($student, 'mahasiswa')->withSession(['_token' => 'edom-flow-test'])
            ->withHeader('X-CSRF-TOKEN', 'edom-flow-test')->get($index)->assertOk()->assertSee('Mulai Evaluasi');
        foreach ($teachers as $i => $teacher) {
            $post = route('mahasiswa.edom.submit', ['krs_id' => $krs->krs_id, 'dosen_id' => $teacher->dosen_id, 'ta_id' => $taId]);
            $this->get($form)->assertOk()->assertSee($post)->assertSee($i.'/3 selesai')->assertSee('Saran untuk Dosen (opsional)');
            $this->post($post, ['ta_id' => $taId, 'jenis_dosen' => 'teori', 'responses' => $responses])
                ->assertRedirect($i === 2 ? $index : $form)->assertSessionHasNoErrors();
            $this->assertSame($i === 2 ? 1 : 0, (int) $student->fresh()->status_edom);
            $this->assertDatabaseHas('penilaian', ['krs_id' => $krs->krs_id, 'dosen_id' => $teacher->dosen_id]);
            $this->assertDatabaseMissing('saran', ['krs_id' => $krs->krs_id, 'dosen_id' => $teacher->dosen_id]);
        }
        $this->get($index)->assertOk()->assertSee('3/3 evaluasi selesai')->assertDontSee('Konfirmasi Pengisian EDOM');
    }
}
