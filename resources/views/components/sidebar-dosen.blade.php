<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme shadow-sm">
    <div class="app-brand demo justify-content-center py-3">
        <a href="#" class="app-brand-link d-flex align-items-center gap-2">
            <img src="{{ $settings->logo ? asset('storage/' . $settings->logo) : asset('default/logo.ico') }}"
                class="navbar-brand-img" style="height: 40px; width: auto; object-fit: contain;" alt="main_logo">
            <span class="app-brand-text demo menu-text fw-bolder ms-2 text-primary"
                style="font-size: 1.25rem;"></span>
        </a>

        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-block d-xl-none">
            <i class="bx bx-chevron-left bx-sm align-middle"></i>
        </a>
    </div>

    <div class="menu-inner-shadow"></div>

    <ul class="menu-inner py-2">
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text fw-bold text-primary" style="letter-spacing: 0.5px;">Dashboard</span>
        </li>
        <li class="menu-item @if(Route::is('dosen.dashboard')) active @endif">
            <a href="{{ route('dosen.dashboard') }}" class="menu-link">
                <i class="menu-icon bx bxs-dashboard text-info"></i>
                <span class="menu-text fw-medium">Dashboard Utama</span>
            </a>
        </li>

        @php($isSekprodi = auth('dosen')->user()?->programStudiSebagaiSekprodi()->exists())
        @if($isSekprodi)
        <li class="menu-item @if(Route::is('dosen.sekprodi.*') || Route::is('dosen.berkas-program-studi.*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon bx bx-folder-open text-primary"></i><div>Sekprodi</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.berkas-program-studi.*')) active @endif">
                    <a href="{{ route('dosen.berkas-program-studi.index') }}" class="menu-link">
                        <div>Kelola Berkas</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.sekprodi.rps.*')) active @endif">
                    <a href="{{ route('dosen.sekprodi.rps.index') }}" class="menu-link">
                        <div>Download RPS</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.sekprodi.materi.*')) active @endif">
                    <a href="{{ route('dosen.sekprodi.materi.index') }}" class="menu-link">
                        <div>Download Materi</div>
                    </a>
                </li>
                @if(Route::has('dosen.sekprodi.absensi.index'))
                    <li class="menu-item @if(Route::is('dosen.sekprodi.absensi.*')) active @endif">
                        <a href="{{ route('dosen.sekprodi.absensi.index') }}" class="menu-link">
                            <div>Rekap Absensi Dosen</div>
                        </a>
                    </li>
                @endif
                @if(Route::has('dosen.sekprodi.absensi-mahasiswa.index'))
                    <li class="menu-item @if(Route::is('dosen.sekprodi.absensi-mahasiswa.*')) active @endif">
                        <a href="{{ route('dosen.sekprodi.absensi-mahasiswa.index') }}" class="menu-link">
                            <div>Absensi Mahasiswa</div>
                        </a>
                    </li>
                @endif
            </ul>
        </li>
        @else
        <li class="menu-item @if(Route::is('dosen.berkas-program-studi.*')) active @endif">
            <a href="{{ route('dosen.berkas-program-studi.index') }}" class="menu-link">
                <i class="menu-icon bx bxs-folder-open text-primary"></i>
                <div class="fw-medium">Berkas Program Studi</div>
            </a>
        </li>
        @endif

        @if(\App\Support\FieldworkRollout::enabled() && Route::has('dosen.pkmd.index') && auth('dosen')->check() && \App\Http\Controllers\Dosen\PkmdController::menuAccess(auth('dosen')->user()))
            <li class="menu-item @if(Route::is('dosen.pkmd.*')) active @endif">
                <a href="{{ route('dosen.pkmd.index') }}" class="menu-link"><i class="menu-icon bx bx-map"></i><div>PKMD Kebidanan</div></a>
            </li>
        @endif
        @if(\App\Support\FieldworkRollout::enabled() && Route::has('dosen.kkn.index') && !auth('dosen')->user()?->is_waka_akademik)
            <li class="menu-item @if(Route::is('dosen.kkn.*')) active @endif"><a href="{{ route('dosen.kkn.index') }}" class="menu-link"><i class="menu-icon bx bx-map"></i><div>KKN Gizi–Farmasi</div></a></li>
        @endif
        @if(auth('dosen')->user()?->is_waka_akademik && Route::has('dosen.waka-akademik.index'))
            <li class="menu-item @if(Route::is('dosen.waka-akademik.*')) active open @endif">
                <a href="javascript:void(0);" class="menu-link menu-toggle"><i class="menu-icon bx bx-bar-chart-alt-2"></i><div>WAKA 1</div></a>
                <ul class="menu-sub">
                    @if(\App\Support\FieldworkRollout::enabled() && Route::has('dosen.pkmd.index'))
                        <li class="menu-item"><a href="{{ route('dosen.pkmd.index') }}" class="menu-link"><div>Monitoring PKMD</div></a></li>
                    @endif
                    @if(\App\Support\FieldworkRollout::enabled() && Route::has('dosen.kkn.index'))
                        <li class="menu-item @if(Route::is('dosen.kkn.*')) active @endif"><a href="{{ route('dosen.kkn.index') }}" class="menu-link"><div>Monitoring KKN</div></a></li>
                    @endif
                    @foreach(['pengajaran' => 'Monitoring Pengajaran', 'nilai' => 'Monitoring Nilai', 'rps' => 'RPS', 'berkas' => 'Berkas Prodi'] as $wakaModul => $wakaLabel)
                        <li class="menu-item @if(request()->route('modul') === $wakaModul || ($wakaModul === 'nilai' && Route::is('dosen.waka-akademik.nilai'))) active @endif">
                            <a href="{{ route('dosen.waka-akademik.index', $wakaModul) }}" class="menu-link"><div>{{ $wakaLabel }}</div></a>
                        </li>
                    @endforeach
                </ul>
            </li>
        @endif
        @if(auth('dosen')->user()?->programStudiDipimpin()->exists())
        <li class="menu-item @if(Route::is('dosen.kaprodi.*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon bx bx-check-shield"></i><div>Kaprodi</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.kaprodi.monitoring.*')) active @endif">
                    <a href="{{ route('dosen.kaprodi.monitoring.index') }}" class="menu-link"><div>Monitoring Dosen</div></a>
                </li>
                <li class="menu-item @if(Route::is('dosen.kaprodi.absensi.*')) active @endif">
                    <a href="{{ route('dosen.kaprodi.absensi.index') }}" class="menu-link"><div>Rekap Absensi</div></a>
                </li>
                <li class="menu-item @if(Route::is('dosen.kaprodi.nilai.*')) active @endif">
                    <a href="{{ route('dosen.kaprodi.nilai.index') }}" class="menu-link"><div>Pengajuan Nilai</div></a>
                </li>
                <li class="menu-item @if(Route::is('dosen.kaprodi.cuti.*')) active @endif">
                    <a href="{{ route('dosen.kaprodi.cuti.index') }}" class="menu-link"><div>Verifikasi Cuti</div></a>
                </li>
            </ul>
        </li>
        @endif
        <li class="menu-header small text-uppercase mt-3">
            <span class="menu-header-text fw-bold text-primary" style="letter-spacing: 0.5px;">Perkuliahan</span>
        </li>

        <li class="menu-item @if(Route::is('dosen.rps.*')) active @endif">
            <a href="{{ route('dosen.rps.index') }}" class="menu-link">
                <i class="menu-icon bx bx-file text-primary"></i>
                <div data-i18n="RPS" class="fw-medium">RPS</div>
            </a>
        </li>

        <li class="menu-item @if(Route::is('dosen.nilai-dosen.lihat')) active @endif">
            <a href="{{ route('dosen.nilai-dosen.lihat') }}" class="menu-link">
                <i class="menu-icon bx bx-group text-info"></i>
                <div class="fw-medium">Status KRS Bimbingan</div>
            </a>
        </li>

        <li class="menu-item @if(Route::is('dosen.cuti.*')) active @endif">
            <a href="{{ route('dosen.cuti.index') }}" class="menu-link">
                <i class="menu-icon bx bx-calendar-minus text-warning"></i>
                <div class="fw-medium">Cuti Mahasiswa Bimbingan</div>
            </a>
        </li>

        <li class="menu-item @if(Route::is('dosen.kurikulum-krs.*')) active @endif">
            <a href="{{ route('dosen.kurikulum-krs.index') }}" class="menu-link">
                <i class="menu-icon bx bx-book-content text-primary"></i>
                <div class="fw-medium">Kurikulum KRS</div>
            </a>
        </li>

        <!-- <li class="menu-item @if(Route::is('dosen.jadwal*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon bx bxs-book-open text-warning"></i>
                <div data-i18n="Jadwal Mengajar" class="fw-medium">Jadwal Mengajar</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.jadwal.index')) active @endif">
                    <a href="{{ route('dosen.jadwal.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-book-content"></i>
                        <div data-i18n="Teori">Teori</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.jadwal-praktik.index')) active @endif">
                    <a href="{{ route('dosen.jadwal-praktik.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-flask"></i>
                        <div data-i18n="Praktikum">Praktikum</div>
                    </a>
                </li>
            </ul>
        </li> -->

        <li
            class="menu-item @if(Route::is('dosen.absensi.*') or Route::is('dosen.absensi-praktik.*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon bx bxs-user-check text-success"></i>
                <div data-i18n="Absensi & BAP" class="fw-medium">Absensi & BAP</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.absensi.index')) active @endif">
                    <a href="{{ route('dosen.absensi.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-book"></i>
                        <div>Absensi Teori</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.absensi-praktik.*')) active @endif">
                    <a href="{{ route('dosen.absensi-praktik.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-test-tube"></i>
                        <div>Absensi Praktik</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.absensi.cetak.index')) active @endif">
                    <a href="{{ route('dosen.absensi.cetak.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-printer"></i>
                        <div data-i18n="Cetak Laporan">Rekaptulasi Absensi</div>
                    </a>
                </li>
            </ul>
        <li class="menu-item @if(Route::is('dosen.lms.*')) active @endif">
            <a href="{{ route('dosen.lms.index') }}" class="menu-link">
                <i class="menu-icon bx bx-book-reader text-primary"></i>
                <div class="fw-medium">LMS</div>
            </a>
        </li>
        </li>

        <li class="menu-header small text-uppercase mt-3">
            <span class="menu-header-text fw-bold text-primary" style="letter-spacing: 0.5px;">Modul Penilaian</span>
        </li>
        <li class="menu-item @if(Route::is('dosen.nilai-dosen.input') || Route::is('dosen.edom.*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon bx bxs-bar-chart-alt-2" style="color: #696cff;"></i>
                <div data-i18n="Manajemen Nilai" class="fw-medium">Manajemen Nilai</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.nilai-dosen.input')) active @endif">
                    <a href="{{ route('dosen.nilai-dosen.input') }}" class="menu-link">
                        <i class="menu-icon bx bx-edit"></i>
                        <div data-i18n="Input KHS Mahasiswa">Input Nilai Mahasiswa</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.edom.hasil')) active @endif">
                    <a href="{{ route('dosen.edom.hasil') }}" class="menu-link">
                        <i class="menu-icon bx bx-star"></i>
                        <div data-i18n="Hasil Evaluasi (EDOM)">Hasil Evaluasi (EDOM)</div>
                    </a>
                </li>
            </ul>
        </li>

        <li class="menu-header small text-uppercase mt-3">
            <span class="menu-header-text fw-bold text-primary" style="letter-spacing: 0.5px;">Lainnya</span>
        </li>
        <li
            class="menu-item @if(Route::is('dosen.settings.*') || Route::is('dosen.index.berita') || Route::is('dosen.profile.index') || Route::is('dosen.permintaan.*')) active open @endif">
            <a href="javascript:void(0);" class="menu-link menu-toggle">
                <i class="menu-icon tf-icons bx bxs-cog text-secondary"></i>
                <div data-i18n="Pengaturan & Akun" class="fw-medium">Pengaturan & Akun</div>
            </a>
            <ul class="menu-sub">
                <li class="menu-item @if(Route::is('dosen.permintaan.*')) active @endif">
                    <a href="{{ route('dosen.permintaan.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-support"></i>
                        <div>Helpdesk</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.index.berita')) active @endif">
                    <a href="{{ route('dosen.index.berita') }}" class="menu-link">
                        <i class="menu-icon bx bx-news"></i>
                        <div data-i18n="Berita Kampus">Berita Kampus</div>
                    </a>
                </li>
                <li class="menu-item @if(Route::is('dosen.profile.index')) active @endif">
                    <a href="{{ route('dosen.profile.index') }}" class="menu-link">
                        <i class="menu-icon bx bx-user-circle"></i>
                        <span class="menu-text">Profil Saya</span>
                    </a>
                </li>
                <li class="menu-item mt-2 pt-2 border-top">
                    <a href="javascript:void(0);" class="menu-link" onclick="confirmLogout(event)">
                        <i class="menu-icon tf-icons bx bx-power-off text-danger"></i>
                        <span class="menu-text text-danger fw-bold">Keluar Sistem</span>
                    </a>
                    <form method="POST" action="{{ route('dosen.logout') }}" id="logout-form" class="d-none">
                        @csrf
                    </form>
                </li>
            </ul>
        </li>
    </ul>
</aside>
