<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Jadwal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WakaAkademikTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_appointed_lecturer_has_read_only_cross_program_monitoring(): void
    {
        $dosen = Dosen::query()->firstOrFail();
        $dosen->forceFill(['is_waka_akademik' => false])->save();
        $jadwal = Jadwal::whereIn('jurusan_id', [15401, 48201, 13211])->firstOrFail();
        $this->actingAs($dosen, 'dosen');
        $this->get(route('dosen.waka-akademik.index'))->assertForbidden();
        $this->get(route('dosen.waka-akademik.nilai', $jadwal))->assertForbidden();

        $dosen->forceFill(['is_waka_akademik' => true])->save();
        $this->actingAs($dosen, 'dosen');
        foreach (['pengajaran', 'nilai', 'rps', 'berkas'] as $modul) {
            $this->get(route('dosen.waka-akademik.index', $modul))
                ->assertOk()->assertSee('Hanya Lihat')
                ->assertSee('D3 KEBIDANAN')->assertSee('S1 FARMASI')->assertSee('S1 GIZI');
        }

        $this->get(route('dosen.waka-akademik.nilai', $jadwal))->assertOk()->assertSee('Nilai Akhir');
        $this->getJson(route('dosen.waka-akademik.index', ['modul' => 'pengajaran', 'prodi' => 99999]))
            ->assertUnprocessable()->assertJsonValidationErrors('prodi');
    }
}
