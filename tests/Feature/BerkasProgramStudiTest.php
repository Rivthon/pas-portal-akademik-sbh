<?php

namespace Tests\Feature;

use App\Models\BerkasProgramStudi;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\ProgramStudi;
use App\Models\Rps;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BerkasProgramStudiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_sekprodi_can_upload_and_manage_program_files_and_regular_lecturer_cannot(): void
    {
        Storage::fake('private');
        [$program, $sekprodi] = $this->programAndLecturer();
        $program->update(['sekprodi_dosen_id' => $sekprodi->dosen_id]);
        $periode = TahunAkademik::query()->oldest('ta_id')->firstOrFail();

        $this->withSession(['_token' => 'test-berkas-prodi'])->withHeader('X-CSRF-TOKEN', 'test-berkas-prodi')
            ->actingAs($sekprodi, 'dosen')
            ->post(route('dosen.berkas-program-studi.store'), [
                'jurusan_id' => $program->jurusan_id,
                'ta_id' => $periode->ta_id,
                'judul' => 'Form Daftar Sidang',
                'deskripsi' => 'Form resmi untuk pendaftaran sidang.',
                'target' => 'mahasiswa',
                'berkas' => UploadedFile::fake()->create('form-sidang.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $berkas = BerkasProgramStudi::where('judul', 'Form Daftar Sidang')->firstOrFail();
        Storage::disk('private')->assertExists($berkas->path);
        $this->assertEquals($periode->ta_id, $berkas->ta_id);
        $this->patch(route('dosen.berkas-program-studi.periode', $berkas), ['ta_id' => null])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertNull($berkas->fresh()->ta_id);

        $otherLecturer = Dosen::query()->whereKeyNot($sekprodi->dosen_id)
            ->whereDoesntHave('programStudiDipimpin')->whereDoesntHave('programStudiSebagaiSekprodi')->firstOrFail();
        $this->actingAs($otherLecturer, 'dosen')
            ->post(route('dosen.berkas-program-studi.store'), [
                'jurusan_id' => $program->jurusan_id,
                'judul' => 'Tidak Sah',
                'target' => 'semua',
                'berkas' => UploadedFile::fake()->create('tidak-sah.pdf', 20, 'application/pdf'),
            ])
            ->assertForbidden();
        $this->patch(route('dosen.berkas-program-studi.periode', $berkas), ['ta_id' => $periode->ta_id])
            ->assertForbidden();
    }

    public function test_kaprodi_can_upload_only_for_their_program(): void
    {
        Storage::fake('private');
        $kaprodi = Dosen::query()->whereDoesntHave('programStudiDipimpin')
            ->whereDoesntHave('programStudiSebagaiSekprodi')->firstOrFail();
        $program = ProgramStudi::query()->firstOrFail();
        $other = ProgramStudi::query()->whereKeyNot($program->jurusan_id)->firstOrFail();
        $program->update(['kaprodi_dosen_id' => $kaprodi->dosen_id]);

        $this->withSession(['_token' => 'test-kaprodi-berkas'])->withHeader('X-CSRF-TOKEN', 'test-kaprodi-berkas')
            ->actingAs($kaprodi, 'dosen');
        $this->get(route('dosen.berkas-program-studi.index'))->assertOk()->assertSee('formBerkasProdi');
        $payload = [
            'judul' => 'Dokumen uji Kaprodi',
            'target' => 'mahasiswa',
            'berkas' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ];
        $this->postJson(route('dosen.berkas-program-studi.store'), $payload + ['jurusan_id' => $other->jurusan_id])
            ->assertUnprocessable()->assertJsonValidationErrors('jurusan_id');
        $this->post(route('dosen.berkas-program-studi.store'), $payload + ['jurusan_id' => $program->jurusan_id])
            ->assertRedirect()->assertSessionHas('success');

        $file = BerkasProgramStudi::where('judul', $payload['judul'])->firstOrFail();
        $this->get(route('dosen.berkas-program-studi.index'))->assertOk()->assertSee($file->judul);
        $this->get(route('dosen.berkas-program-studi.download', $file))->assertOk();
    }

    public function test_student_only_sees_and_downloads_active_files_for_their_program(): void
    {
        Storage::fake('private');
        [$program, $sekprodi] = $this->programAndLecturer();
        $program->update(['sekprodi_dosen_id' => $sekprodi->dosen_id]);
        $student = Mahasiswa::query()->where('jurusan_id', $program->jurusan_id)->firstOrFail();
        $otherStudent = Mahasiswa::query()->where('jurusan_id', '!=', $program->jurusan_id)->firstOrFail();
        $periode = TahunAkademik::query()->oldest('ta_id')->firstOrFail();
        Storage::disk('private')->put('berkas-program-studi/form-sidang.pdf', '%PDF-1.4 test');
        $berkas = BerkasProgramStudi::create([
            'jurusan_id' => $program->jurusan_id,
            'uploaded_by_dosen_id' => $sekprodi->dosen_id,
            'judul' => 'Form Daftar Sidang Prodi',
            'ta_id' => $periode->ta_id,
            'target' => 'mahasiswa',
            'nama_file' => 'form-sidang.pdf',
            'path' => 'berkas-program-studi/form-sidang.pdf',
            'mime_type' => 'application/pdf',
            'ukuran' => 20,
            'aktif' => true,
        ]);

        $this->actingAs($student, 'mahasiswa')
            ->get(route('mahasiswa.berkas-program-studi.index'))
            ->assertOk()
            ->assertSee('Form Daftar Sidang Prodi');
        $this->get(route('mahasiswa.berkas-program-studi.download', $berkas))->assertOk();
        $this->get(route('mahasiswa.berkas-program-studi.index', ['periode' => $periode->ta_id]))
            ->assertOk()->assertSee('Form Daftar Sidang Prodi');
        $this->get(route('mahasiswa.berkas-program-studi.index', ['periode' => 'umum']))
            ->assertOk()->assertDontSee('Form Daftar Sidang Prodi');

        $this->actingAs($otherStudent, 'mahasiswa')
            ->get(route('mahasiswa.berkas-program-studi.index'))
            ->assertOk()
            ->assertDontSee('Form Daftar Sidang Prodi');
        $this->get(route('mahasiswa.berkas-program-studi.download', $berkas))->assertForbidden();

        Sanctum::actingAs($student, ['mahasiswa']);
        $this->getJson('/api/v1/mahasiswa/berkas-program-studi')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $berkas->id,
                'judul' => 'Form Daftar Sidang Prodi',
                'tersedia' => true,
                'ta_id' => $periode->ta_id,
            ]);
        $this->get('/api/v1/mahasiswa/berkas-program-studi/'.$berkas->id.'/file')->assertOk();

        Sanctum::actingAs($otherStudent, ['mahasiswa']);
        $this->getJson('/api/v1/mahasiswa/berkas-program-studi')
            ->assertOk()
            ->assertJsonMissing(['id' => $berkas->id]);
        $this->get('/api/v1/mahasiswa/berkas-program-studi/'.$berkas->id.'/file')->assertForbidden();
    }

    public function test_admin_program_form_contains_sekprodi_selection(): void
    {
        $admin = User::query()->firstOrFail();
        $program = ProgramStudi::query()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.program-studi.edit', $program))
            ->assertOk()
            ->assertSee('sekprodi_dosen_id');
    }

    public function test_sekprodi_can_download_rps_only_for_managed_program(): void
    {
        Storage::fake('private');
        $rps = Rps::query()
            ->with('kurikulum')
            ->whereNotNull('file')
            ->whereHas('kurikulum.dosenToMatakuliah', fn ($query) => $query
                ->whereRaw('LOWER(jenis_dosen) = ?', ['teori']))
            ->firstOrFail();
        $program = ProgramStudi::query()->findOrFail($rps->kurikulum->jurusan_id);
        $sekprodi = Dosen::query()->firstOrFail();
        $otherLecturer = Dosen::query()->whereKeyNot($sekprodi->dosen_id)->firstOrFail();
        $program->update(['sekprodi_dosen_id' => $sekprodi->dosen_id]);
        Storage::disk('private')->put($rps->file, '%PDF-1.4 RPS test');

        $this->actingAs($sekprodi, 'dosen')
            ->get(route('dosen.sekprodi.rps.index', [
                'program_studi_id' => $program->jurusan_id,
                'ta_id' => $rps->kurikulum->ta_id,
            ]))
            ->assertOk()
            ->assertSee('RPS Program Studi');
        $this->get(route('dosen.sekprodi.rps.download', $rps))->assertOk();

        $this->actingAs($otherLecturer, 'dosen')
            ->get(route('dosen.sekprodi.rps.index'))
            ->assertForbidden();
        $this->get(route('dosen.sekprodi.rps.download', $rps))->assertForbidden();
    }

    private function programAndLecturer(): array
    {
        $program = ProgramStudi::query()
            ->whereHas('mahasiswa')
            ->firstOrFail();
        $lecturer = Dosen::query()->firstOrFail();

        return [$program, $lecturer];
    }
}
