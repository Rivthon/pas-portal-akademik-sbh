<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ProgramStudi;
use App\Models\TahunAkademik;
use App\Support\PkmdRubric;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PkmdTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pkmd_reviews_are_individual_complete_and_locked_after_finalize(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 00:00:00', 'Asia/Jakarta'));
        $users = Dosen::orderBy('dosen_id')->limit(6)->get();
        [$manager, $first, $second, $third, $speaker, $waka] = $users->all();
        $waka->forceFill(['is_waka_akademik' => true])->save();
        ProgramStudi::whereKey(15401)->update(['kaprodi_dosen_id' => $manager->dosen_id, 'sekprodi_dosen_id' => null]);
        $mhs = Mahasiswa::where('jurusan_id', 15401)->where('status_mhs', 'aktif')->firstOrFail();
        $other = Mahasiswa::where('jurusan_id', '!=', 15401)->where('status_mhs', 'aktif')->firstOrFail();
        $this->withSession(['_token' => 'pkmd-test'])->withHeader('X-CSRF-TOKEN', 'pkmd-test');
        $this->actingAs($manager, 'dosen');
        $this->get(route('dosen.pkmd.index'))->assertOk();
        $this->post(route('dosen.pkmd.create'), [
            'nama' => 'PKMD Uji', 'ta_id' => TahunAkademik::query()->value('ta_id'),
            'mulai' => now()->subDay()->toDateString(), 'selesai' => now()->addDay()->toDateString(),
        ])->assertRedirect();
        $period = DB::table('pkmd_periode')->where('nama', 'PKMD Uji')->value('id');
        $this->get(route('dosen.pkmd.periode', $period))->assertOk();
        $this->post(route('dosen.pkmd.staff', $period), [
            'penilai' => [$first->dosen_id, $second->dosen_id, $third->dosen_id],
            'pemateri' => [$speaker->dosen_id],
        ])->assertRedirect()->assertSessionHas('success');
        $this->post(route('dosen.pkmd.group', $period), ['nama' => 'Kelompok Uji', 'lokasi' => 'Lokasi Uji', 'dpl_id' => $first->dosen_id])
            ->assertRedirect()->assertSessionHas('success');
        $group = DB::table('pkmd_kelompok')->where('periode_id', $period)->value('id');
        $this->postJson(route('dosen.pkmd.enroll', $period), ['kelompok_id' => $group, 'mahasiswa' => [$other->mahasiswa_id]])->assertUnprocessable();
        $this->post(route('dosen.pkmd.enroll', $period), ['kelompok_id' => $group, 'mahasiswa' => [$mhs->mahasiswa_id]])->assertRedirect();
        $student = DB::table('pkmd_peserta')->where('periode_id', $period)->value('id');
        $this->postJson(route('dosen.pkmd.finalize', $student))->assertUnprocessable();
        $this->actingAs($speaker, 'dosen')->postJson(route('dosen.pkmd.save', $student))->assertForbidden();
        $this->actingAs($waka, 'dosen')->get(route('dosen.pkmd.assessment', $student))->assertOk()->assertDontSee('Simpan Penilaian Saya');
        $this->postJson(route('dosen.pkmd.finalize', $student))->assertForbidden();
        foreach ([$first, $second, $third] as $i => $examiner) {
            $scores = array_map(fn ($rubric) => array_fill(0, count($rubric), 80 + 5 * $i), PkmdRubric::RUBRICS);
            $this->actingAs($examiner, 'dosen')->get(route('dosen.pkmd.assessment', $student))->assertOk();
            $this->post(route('dosen.pkmd.save', $student), ['skor' => $scores])->assertRedirect()->assertSessionHas('success');
        }
        $this->actingAs($mhs, 'mahasiswa')->get(route('mahasiswa.pkmd.peserta', $student))->assertOk();
        $this->post(route('mahasiswa.pkmd.store', $student), ['tanggal' => now()->toDateString(), 'jenis' => 'logbook', 'isi' => 'Kegiatan uji'])
            ->assertRedirect()->assertSessionHas('success');
        $entry = DB::table('pkmd_kegiatan')->where('peserta_id', $student)->value('id');
        $this->actingAs($first, 'dosen')->get(route('dosen.pkmd.activities', $student))->assertOk()->assertSee('Kegiatan uji');
        $this->patch(route('dosen.pkmd.review', $entry), ['status' => 'revisi', 'catatan' => 'Perjelas kegiatan'])
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($manager, 'dosen')->post(route('dosen.pkmd.finalize', $student))->assertRedirect()->assertSessionHas('success');
        self::assertEquals(85, DB::table('pkmd_peserta')->where('id', $student)->value('nilai_akhir'));
        $this->actingAs($first, 'dosen')->postJson(route('dosen.pkmd.save', $student), ['skor' => $scores])->assertStatus(409);
    }
}
