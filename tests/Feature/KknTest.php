<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\TahunAkademik;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KknTest extends TestCase
{
    use DatabaseTransactions;

    public function test_mixed_groups_workshop_scores_and_student_access(): void
    {
        [$manager, $dpl, $first, $second, $third, $waka] = Dosen::whereIn('jurusan_id', [13211, 48201])
            ->where('is_waka_akademik', false)->orderBy('dosen_id')->limit(6)->get()->all();
        $waka->forceFill(['is_waka_akademik' => true])->save();
        $leader = Mahasiswa::where('jurusan_id', 13211)->where('status_mhs', 'aktif')->firstOrFail();
        $member = Mahasiswa::where('jurusan_id', 48201)->where('status_mhs', 'aktif')->firstOrFail();
        $outsider = Mahasiswa::where('jurusan_id', 48201)->where('status_mhs', 'aktif')->whereKeyNot($member->getKey())->firstOrFail();
        $period = DB::table('kkn_periode')->insertGetId([
            'ta_id' => TahunAkademik::query()->value('ta_id'), 'nama' => 'KKN Uji', 'koordinator_id' => $manager->getKey(),
            'mulai' => now()->subDay()->toDateString(), 'selesai' => now()->addDay()->toDateString(),
        ]);
        $this->withSession(['_token' => 'kkn-test'])->withHeader('X-CSRF-TOKEN', 'kkn-test');
        $this->actingAs($manager, 'dosen')->get(route('dosen.kkn.period', $period))->assertOk()
            ->assertSee('Cari nama atau NIM')->assertSee('Filter program studi')
            ->assertSee('data-prodi="13211"', false)->assertSee('data-prodi="48201"', false);
        $groupUrl = route('dosen.kkn.createGroup', $period);
        $data = ['nama' => 'Kelompok Uji', 'lokasi' => 'Desa Uji', 'dpl_id' => $dpl->getKey(), 'ketua_id' => $leader->getKey()];
        $this->postJson($groupUrl, $data + ['anggota' => [$member->getKey(), $outsider->getKey()]])->assertUnprocessable();
        $this->post($groupUrl, $data + ['anggota' => [$leader->getKey(), $member->getKey()]])->assertRedirect()->assertSessionHas('success');
        $group = DB::table('kkn_kelompok')->where('periode_id', $period)->value('id');
        $edit = route('dosen.kkn.editGroup', $group);
        $update = route('dosen.kkn.updateGroup', $group);
        $this->get(route('dosen.kkn.period', $period))->assertOk()->assertSee('Edit Kelompok');
        $this->get($edit)->assertOk()->assertSee('Simpan Perubahan')->assertSee($member->nim);
        $edited = array_replace($data, ['lokasi' => 'Desa Baru', 'anggota' => [$leader->getKey(), $outsider->getKey()]]);
        $this->patch($update, $edited)->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('kkn_peserta', ['kelompok_id' => $group, 'mahasiswa_id' => $outsider->getKey()]);
        $this->assertDatabaseMissing('kkn_peserta', ['kelompok_id' => $group, 'mahasiswa_id' => $member->getKey()]);
        $this->patch($update, array_replace($edited, ['anggota' => [$leader->getKey(), $member->getKey()]]))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($dpl, 'dosen')->get($edit)->assertForbidden();
        $this->patchJson($update, $edited)->assertForbidden();
        $this->actingAs($manager, 'dosen');
        $workshopUrl = route('dosen.kkn.workshop', $group);
        $rubric = ['tahap' => 1, 'aspek' => "Pelaksanaan\nPresentasi"];
        $this->postJson($workshopUrl, $rubric + ['penguji' => [$dpl->getKey(), $second->getKey(), $third->getKey()]])->assertUnprocessable();
        $this->post($workshopUrl, $rubric + ['penguji' => [$first->getKey(), $second->getKey(), $third->getKey()]])
            ->assertRedirect()->assertSessionHas('success');
        $this->patchJson($update, array_replace($edited, ['dpl_id' => $first->getKey(), 'anggota' => [$leader->getKey(), $member->getKey()]]))
            ->assertUnprocessable()->assertJsonValidationErrors('dpl_id');
        $workshop = DB::table('kkn_lokakarya')->where('kelompok_id', $group)->value('id');
        $grade = route('dosen.kkn.grade', $workshop);
        $staffView = route('dosen.kkn.group', $group);
        $this->actingAs($dpl, 'dosen')->postJson($grade, ['skor' => [100, 100]])->assertForbidden();
        foreach ([$first, $second, $third] as $i => $examiner) {
            $this->actingAs($examiner, 'dosen')->get($staffView)->assertOk()->assertSee('Simpan Nilai Saya');
            $this->post($grade, ['skor' => [79 + 5 * $i, 81 + 5 * $i]])->assertRedirect()->assertSessionHas('success');
        }
        $this->actingAs($waka, 'dosen')->get($staffView)->assertOk()->assertSee('85,00')
            ->assertSee('NIM: '.$leader->nim)->assertSee('NIM: '.$member->nim)->assertDontSee('Simpan Nilai Saya');
        $this->postJson($workshopUrl, [])->assertForbidden();

        $studentView = route('mahasiswa.kkn.group', $group);
        $peer = route('mahasiswa.kkn.peer', $group);
        $submit = route('mahasiswa.kkn.submit', $group);
        $this->actingAs($outsider, 'mahasiswa')->get($studentView)->assertForbidden();
        $this->actingAs($leader, 'mahasiswa')->get($studentView)->assertOk()->assertSee('85,00');
        $this->postJson($peer, ['dinilai_id' => $leader->getKey(), 'nilai' => 90])->assertUnprocessable();
        $this->post($peer, ['dinilai_id' => $member->getKey(), 'nilai' => 92.75])->assertRedirect()->assertSessionHas('success');
        $this->post($submit, ['jenis' => 'program', 'tanggal' => now()->toDateString(), 'isi' => 'Program kelompok uji'])->assertRedirect()->assertSessionHas('success');
        $this->post($submit, ['jenis' => 'logbook', 'tanggal' => now()->toDateString(), 'isi' => 'Logbook privat uji'])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($member, 'mahasiswa')->get($studentView)->assertOk()->assertSee('Program kelompok uji')->assertDontSee('Logbook privat uji')->assertDontSee('92.75');
        $this->postJson($submit, ['jenis' => 'program', 'tanggal' => now()->toDateString(), 'isi' => 'Bukan ketua'])->assertForbidden();
        $this->actingAs($manager, 'dosen')->get($edit)->assertOk()->assertSee('Susunan anggota terkunci');
        $this->patchJson($update, $edited)->assertUnprocessable()->assertJsonValidationErrors('anggota');
        $this->patch($update, array_replace($data, ['lokasi' => 'Lokasi Final', 'ketua_id' => $member->getKey()]))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('kkn_kelompok', ['id' => $group, 'lokasi' => 'Lokasi Final', 'ketua_id' => $member->getKey()]);
        $this->assertDatabaseHas('kkn_kiriman', ['kelompok_id' => $group, 'isi' => 'Program kelompok uji']);
    }
}
