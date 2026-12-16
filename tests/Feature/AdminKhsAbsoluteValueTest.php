<?php

namespace Tests\Feature;

use App\Models\Krs;
use App\Models\BobotNilai;
use App\Models\KhsPublication;
use App\Models\ProgramStudi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminKhsAbsoluteValueTest extends TestCase
{
    use DatabaseTransactions;

    public function test_remedial_replaces_original_only_in_calculation_and_can_be_cleared(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('input-nilai', 'web'));
        $krs = Krs::with('kurikulum.mataKuliah')->whereHas('kurikulum.mataKuliah')->firstOrFail();
        KhsPublication::where('ta_id', $krs->ta_id)->delete();
        $course = $krs->kurikulum->mataKuliah;
        $program = ProgramStudi::find($course->jurusan_id);
        $weights = BobotNilai::where('program_studi_id', $course->jurusan_id)->where('matakuliah_id', $course->matakuliah_id)->first();
        $utsWeight = $weights?->persen_uts ?? $program?->persen_uts ?? 25;
        $uasWeight = $weights?->persen_uas ?? $program?->persen_uas ?? 35;
        $id = $krs->mahasiswa_id;
        $payload = [
            'krs_id' => [$id => $krs->krs_id], 'uts' => [$id => 60], 'uas' => [$id => 75],
            'tugas' => [$id => 0], 'absensi' => [$id => 0], 'praktik' => [$id => 0],
            'nilai_akhir' => [$id => 99], 'remedial_uts' => [$id => 80], 'remedial_uas' => [$id => 0],
        ];
        $url = route('admin.nilai.save');
        $this->withSession(['_token' => 'remedial-test'])->withHeader('X-CSRF-TOKEN', 'remedial-test')->actingAs($admin);
        $this->postJson($url, array_replace($payload, ['remedial_uts' => [$id => 101]]))->assertUnprocessable();
        $this->postJson($url, $payload)->assertOk();
        $krs->refresh();
        $this->assertSame(60.0, (float) $krs->uts);
        $this->assertSame(75.0, (float) $krs->uas);
        $this->assertSame('80.00', $krs->remedial_uts);
        $this->assertSame('0.00', $krs->remedial_uas);
        $this->assertEquals(round(80 * $utsWeight / 100, 2), (float) $krs->akhir);

        $this->postJson($url, array_replace($payload, ['remedial_uts' => [$id => null], 'remedial_uas' => [$id => null]]))->assertOk();
        $krs->refresh();
        $this->assertNull($krs->remedial_uts);
        $this->assertNull($krs->remedial_uas);
        $this->assertEquals(round((60 * $utsWeight + 75 * $uasWeight) / 100, 2), (float) $krs->akhir);
    }

    public function test_edited_absolute_value_is_saved_and_used_for_letter_grade(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('input-nilai', 'web'));
        $krs = Krs::query()
            ->whereHas('kurikulum.mataKuliah')
            ->firstOrFail();
        $mahasiswaId = $krs->mahasiswa_id;

        $response = $this->actingAs($admin)->postJson(route('admin.nilai.save'), [
            'krs_id' => [$mahasiswaId => $krs->krs_id],
            'uts' => [$mahasiswaId => 10],
            'uas' => [$mahasiswaId => 10],
            'tugas' => [$mahasiswaId => 10],
            'absensi' => [$mahasiswaId => 10],
            'praktik' => [$mahasiswaId => 10],
            'nilai_akhir' => [$mahasiswaId => 88.75],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $krs->refresh();

        $this->assertSame(88.75, (float) $krs->akhir);
        $this->assertSame('A', $krs->khs);
    }

    public function test_manual_absolute_zero_is_not_replaced_by_automatic_value(): void
    {
        $admin = User::factory()->create();
        $admin->givePermissionTo(Permission::findOrCreate('input-nilai', 'web'));
        $krs = Krs::query()
            ->whereHas('kurikulum.mataKuliah')
            ->firstOrFail();
        $mahasiswaId = $krs->mahasiswa_id;

        $this->actingAs($admin)->postJson(route('admin.nilai.save'), [
            'krs_id' => [$mahasiswaId => $krs->krs_id],
            'uts' => [$mahasiswaId => 100],
            'uas' => [$mahasiswaId => 100],
            'tugas' => [$mahasiswaId => 100],
            'absensi' => [$mahasiswaId => 100],
            'praktik' => [$mahasiswaId => 100],
            'nilai_akhir' => [$mahasiswaId => 0],
        ])->assertOk();

        $krs->refresh();

        $this->assertSame(0.0, (float) $krs->akhir);
        $this->assertSame('E', $krs->khs);
    }
}
