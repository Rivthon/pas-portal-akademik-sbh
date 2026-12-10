<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Rps;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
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
            $this->get(route('dosen.waka-akademik.index', ['modul' => $modul, 'search' => 'wakasearchnomatch87']))
                ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
        }

        $this->get(route('dosen.waka-akademik.nilai', $jadwal))->assertOk()->assertSee('Nilai Akhir');
        $this->get(route('dosen.waka-akademik.nilai', ['jadwal' => $jadwal, 'search' => 'wakasearchnomatch87']))
            ->assertOk()->assertViewHas('nilai', fn ($nilai) => $nilai->isEmpty());
        $this->getJson(route('dosen.waka-akademik.index', ['modul' => 'pengajaran', 'prodi' => 99999]))
            ->assertUnprocessable()->assertJsonValidationErrors('prodi');
    }

    public function test_rps_pdf_preview_is_inline_and_restricted_to_waka(): void
    {
        Storage::fake('private');
        $dosen = Dosen::firstOrFail();
        $rps = Rps::whereHas('kurikulum', fn ($query) => $query->whereIn('jurusan_id', [15401, 48201, 13211]))->firstOrFail();
        $rps->update(['file' => 'rps/waka-test-preview.pdf']);
        Storage::disk('private')->put($rps->file, "%PDF-1.4\n%%EOF\n");

        $dosen->forceFill(['is_waka_akademik' => false])->save();
        $this->actingAs($dosen, 'dosen')->get(route('dosen.waka-akademik.rps.lihat', $rps))->assertForbidden();
        $dosen->forceFill(['is_waka_akademik' => true])->save();
        $this->actingAs($dosen, 'dosen')->get(route('dosen.waka-akademik.rps.lihat', $rps))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline');
    }
}
