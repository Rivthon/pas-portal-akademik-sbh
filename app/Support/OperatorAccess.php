<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

final class OperatorAccess
{
    public const ROLE = 'Operator';

    public const READ_PERMISSIONS = [
        'program-studi-list', 'dosen-list', 'mahasiswa-list', 'matakuliah-list',
        'ruangan-list', 'tahun-ajaran-list', 'kalender-list', 'kurikulum-list',
        'assign-dosen-list', 'jadwal-list', 'jadwal-praktik-list', 'jadwal-uts-list',
        'jadwal-uas-list', 'jadwal-uap-list', 'krs-list', 'krs-archive-list',
        'absensi-list', 'lms-list', 'rps-list', 'pedoman-akademik-list',
        'evaluasi-list', 'list-nilai', 'nilai-publish-view', 'list-uap', 'laporan-list',
        'pengajuan-transkrip-list', 'cuti-list', 'usage-report-list',
    ];

    public const READ_ROUTES = [
        'admin.home',
        'admin.program-studi.index', 'admin.program-studi.show', 'admin.program-studi.asset',
        'admin.dosen.index', 'admin.dosen.show',
        'admin.mahasiswa.index', 'admin.mahasiswa.show', 'admin.mahasiswa.data', 'admin.mahasiswa.search',
        'admin.matakuliah.index', 'admin.matakuliah.show',
        'admin.ruangan.index', 'admin.ruangan.show',
        'admin.tahun-ajaran.index', 'admin.tahun-ajaran.show',
        'admin.calender.index', 'admin.calender.file',
        'admin.kurikulum.index', 'admin.kurikulum.show', 'admin.kurikulum.filter',
        'admin.index.assign', 'admin.assign.filter', 'admin.assign.kurikulum.filter', 'admin.assign.kurikulum.byTA',
        'admin.jadwal.index', 'admin.jadwal.filter', 'admin.jadwal-keseluruhan.index',
        'admin.jadwal-praktik.index', 'admin.jadwal-praktik.filter',
        'admin.jadwal-uts.index', 'admin.jadwal-uts.filter',
        'admin.jadwal-uas.index', 'admin.jadwal-uas.filter',
        'admin.jadwal-uap.index', 'admin.jadwal-uap.filter',
        'admin.krs-admin.index', 'admin.krs-admin.filter', 'admin.krs-archive.index',
        'admin.absensi.index', 'admin.absensi.filter', 'admin.absensi.show', 'admin.absensi.detail',
        'admin.absensi.riwayat', 'admin.absensi.show-by-jadwal',
        'admin.lms.index', 'admin.lms.show', 'admin.lms.materi.show',
        'admin.rps.index', 'admin.rps.show',
        'admin.pedoman-akademik.index', 'admin.pedoman-akademik.preview',
        'admin.evaluasi.index', 'admin.evaluasi.show',
        'admin.penilaian.index', 'admin.penilaian.overview', 'admin.penilaian.detail',
        'admin.penilaian.getKurikulum', 'admin.penilaian.getDosen',
        'admin.nilai.index', 'admin.nilai.mahasiswa-by-prodi-semester', 'admin.nilai.krs-mahasiswa',
        'admin.cek-nilai.index', 'admin.cek-nilai.filter', 'admin.nilai-publish.index',
        'admin.uap.index', 'admin.uap.getMahasiswa', 'admin.laporan.index',
        'admin.transkrip.index', 'admin.cuti.index', 'admin.cuti.attachment',
        'admin.usage-report.index', 'admin.getBerita',
    ];

    public static function appliesTo(?User $user): bool
    {
        return $user?->getRoleNames()->contains(
            fn (string $role): bool => strcasecmp(trim($role), self::ROLE) === 0
        ) ?? false;
    }

    public static function install(): void
    {
        DB::transaction(function () {
            $permissionsUseAutoId = self::usesAutoId('permissions');
            foreach (self::READ_PERMISSIONS as $name) {
                $permission = Permission::firstOrNew(['name' => $name, 'guard_name' => 'web']);
                if (! $permission->exists) {
                    if (! $permissionsUseAutoId) {
                        $permission->id = ((int) Permission::max('id')) + 1;
                    }
                    $permission->save();
                }
            }

            $role = Role::firstOrNew(['name' => self::ROLE, 'guard_name' => 'web']);
            if (! $role->exists) {
                if (! self::usesAutoId('roles')) {
                    $role->id = ((int) Role::max('id')) + 1;
                }
                $role->save();
            }
            $role->syncPermissions(self::READ_PERMISSIONS);
        });
    }

    private static function usesAutoId(string $table): bool
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }

        $column = collect(DB::select("SHOW COLUMNS FROM {$table}"))->firstWhere('Field', 'id');

        return str_contains((string) ($column->Extra ?? ''), 'auto_increment');
    }
}
