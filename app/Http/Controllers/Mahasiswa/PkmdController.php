<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dosen\PkmdController as DosenPkmdController;
use App\Support\StoredUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PkmdController extends Controller
{
    public function index(Request $request)
    {
        return view('pkmd.mahasiswa', ['participants' => $this->participants($request)->orderByDesc('p.periode_id')->get()]);
    }

    public function show(Request $request, int $peserta)
    {
        $student = $this->participant($request, $peserta);
        $entries = DB::table('pkmd_kegiatan')->where('peserta_id', $peserta)->latest('id')->paginate(20);
        $canWrite = $this->canWrite($request, $student);

        return view('pkmd.kegiatan', compact('student', 'entries', 'canWrite'));
    }

    public function store(Request $request, int $peserta)
    {
        $student = $this->participant($request, $peserta);
        abort_unless($this->canWrite($request, $student), 403);
        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$student->mulai, 'before_or_equal:'.$student->selesai, 'before_or_equal:today'],
            'jenis' => ['required', Rule::in(['logbook', 'laporan'])],
            'isi' => ['required', 'string', 'max:5000'],
            'file' => ['nullable', 'required_if:jenis,laporan', 'file', 'mimes:pdf', 'max:10240'],
        ]);
        $path = $request->file('file')?->store('pkmd/'.$peserta, 'private');
        abort_if($path === false, 500, 'Berkas belum tersimpan.');
        $data['file'] = $path;
        try {
            DB::table('pkmd_kegiatan')->insert($data + ['peserta_id' => $peserta, 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            if ($path) {
                StoredUpload::delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'Catatan dikirim ke DPL. Jika ini revisi, kiriman sebelumnya tetap tersimpan.');
    }

    public function file(Request $request, int $kegiatan)
    {
        $entry = DB::table('pkmd_kegiatan')->find($kegiatan);
        abort_unless($entry, 404);
        $this->participant($request, $entry->peserta_id);
        abort_unless(StoredUpload::exists($entry->file), 404);

        return StoredUpload::disk($entry->file)->download($entry->file, 'PKMD-'.$kegiatan.'.pdf', ['Cache-Control' => 'private, no-store']);
    }

    private function participant(Request $request, int $id): object
    {
        $student = $this->participants($request)->where('p.id', $id)->first();
        abort_unless($student, 404);

        return $student;
    }

    private function canWrite(Request $request, object $student): bool
    {
        $today = now()->toDateString();

        return strtolower((string) $request->user('mahasiswa')->status_mhs) === 'aktif'
            && $student->finalized_at === null && $today >= $student->mulai && $today <= $student->selesai;
    }

    private function participants(Request $request)
    {
        $mhs = $request->user('mahasiswa');
        abort_unless((int) $mhs->jurusan_id === DosenPkmdController::PRODI, 403);

        return DB::table('pkmd_peserta as p')->join('pkmd_periode as t', 't.id', '=', 'p.periode_id')
            ->join('pkmd_kelompok as k', 'k.id', '=', 'p.kelompok_id')->leftJoin('dosen as d', 'd.dosen_id', '=', 'k.dpl_id')
            ->where('p.mahasiswa_id', $mhs->mahasiswa_id)->select('p.*', 't.nama', 't.mulai', 't.selesai', 'k.nama as kelompok', 'k.lokasi', 'd.nama as dpl');
    }
}
