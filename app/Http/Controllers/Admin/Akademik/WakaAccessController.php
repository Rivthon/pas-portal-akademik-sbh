<?php

namespace App\Http\Controllers\Admin\Akademik;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WakaAccessController extends Controller
{
    public function index()
    {
        return view('admin.akademik.waka-access', [
            'dosen' => Dosen::orderBy('nama')->get(['dosen_id', 'nama', 'is_waka_akademik']),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['dosen_id' => ['present', 'nullable', 'integer', 'exists:dosen,dosen_id']]);

        DB::transaction(function () use ($data) {
            Dosen::where('is_waka_akademik', true)->update(['is_waka_akademik' => false]);
            if ($data['dosen_id'] !== null) {
                Dosen::findOrFail($data['dosen_id'])->forceFill(['is_waka_akademik' => true])->save();
            }
        });
        activity_log('ubah_akses_waka_akademik', 'Super Admin memperbarui penugasan WAKA 1.');

        return back()->with('success', 'Penugasan WAKA 1 berhasil disimpan.');
    }
}
