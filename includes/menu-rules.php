<?php
/**
 * Mesin aturan tampil/sembunyi menu sidebar dan kartu beranda per role.
 *
 * - Kondisi (menuRuleConditions) adalah fakta bernama yang dihitung dari kode,
 *   atau turunan yang disusun dari kondisi lain. Kondisi tidak dapat dibuat bebas
 *   dari luar kode.
 * - Item (menuRuleItems) adalah setiap menu sidebar / kartu beranda beserta aturan
 *   bawaannya. Aturan bawaan setara dengan logika lama di sidebar dan dashboard.
 * - Aturan: string kunci kondisi, atau array {"all":[...], "any":[...], "none":[...]}
 *   yang anggotanya boleh berupa aturan bersarang. Aturan kosong berarti selalu tampil.
 *
 * Menyembunyikan menu BUKAN pembatasan akses: gerbang akses tiap halaman tetap berlaku.
 */

const MENU_RULE_ROLES = ['admin', 'dosen', 'mahasiswa'];

/** Katalog kondisi. 'rule' = kondisi turunan; tanpa 'rule' = fakta yang dihitung dari data. */
function menuRuleConditions(): array {
    static $conditions = null;
    if ($conditions !== null) return $conditions;
    $conditions = [
        // ── Mahasiswa: fakta dari data ─────────────────────────────────────────
        'pretes_terdaftar'            => ['role' => 'mahasiswa', 'label' => 'Pernah terdaftar pretes'],
        'pretes_aktif'                => ['role' => 'mahasiswa', 'label' => 'Terjadwal pretes (periode pretes aktif)'],
        'lulus_pretes'                => ['role' => 'mahasiswa', 'label' => 'Lulus pretes'],
        'daftar_pretes_dibuka'        => ['role' => 'mahasiswa', 'label' => 'Pendaftaran pretes dibuka untuknya'],
        'sertifikat_pretes_tersedia'  => ['role' => 'mahasiswa', 'label' => 'Pengambilan sertifikat pretes tersedia'],
        'tutorial_terdaftar'          => ['role' => 'mahasiswa', 'label' => 'Terdaftar tutorial'],
        'tutorial_aktif'              => ['role' => 'mahasiswa', 'label' => 'Terjadwal tutorial (periode tutorial aktif)'],
        'pendaftaran_tutorial_dibuka' => ['role' => 'mahasiswa', 'label' => 'Pendaftaran Tutorial Reguler dibuka (gelombang aktif belum diplot & ada pengumuman)'],
        'pendaftaran_rpl_dibuka'      => ['role' => 'mahasiswa', 'label' => 'Pendaftaran Tutorial RPL dibuka (periode aktif, dalam jadwal)'],
        'pretes_terdaftar_periode_aktif' => ['role' => 'mahasiswa', 'label' => 'Sudah terdaftar pada periode pretes yang sedang dibuka'],
        'lulus_tutorial'              => ['role' => 'mahasiswa', 'label' => 'Pernah lulus Tutorial Reguler (status lulus / bersertifikat)'],
        'tutorial_peserta_periode_ini' => ['role' => 'mahasiswa', 'label' => 'Sudah terdaftar Tutorial Reguler pada tahun ajaran sekarang'],
        'tutorial_peserta_berlaku'    => ['role' => 'mahasiswa', 'label' => 'Peserta Tutorial Reguler periode sekarang (tahun ajaran ini, atau mengulang karena belum lulus)'],
        'sertifikat_tutorial_tersedia'=> ['role' => 'mahasiswa', 'label' => 'Scan pengambilan sertifikat tutorial tersedia'],
        'program_rpl'                 => ['role' => 'mahasiswa', 'label' => 'Mahasiswa program RPL'],
        'rpl_terdaftar'               => ['role' => 'mahasiswa', 'label' => 'Terdaftar Tutorial RPL'],
        'rpl_lulus'                   => ['role' => 'mahasiswa', 'label' => 'Lulus Tutorial RPL'],
        'jumat_pertama'               => ['role' => 'mahasiswa', 'label' => "Hari ini Jum'at pertama bulan ini"],
        // Fakta yang dihitung halaman beranda (ikut dikirim lewat MenuRuleContext::with).
        'beranda_akun_mahasiswa'      => ['role' => 'mahasiswa', 'label' => 'Akun ber-role mahasiswa', 'page' => true],
        'beranda_tryout_dibuka'       => ['role' => 'mahasiswa', 'label' => 'Tryout pretes sedang dibuka untuknya', 'page' => true],
        'beranda_jadwal_alkhidmah'    => ['role' => 'mahasiswa', 'label' => 'Punya jadwal wajib Al Khidmah', 'page' => true],
        'beranda_tutorial_reguler'    => ['role' => 'mahasiswa', 'label' => 'Punya pendaftaran tutorial reguler tahun berjalan', 'page' => true],
        'beranda_akun_penguji_sistem' => ['role' => 'mahasiswa', 'label' => 'Akun uji sistem (NIM 12345)', 'page' => true],
        'beranda_pendaftaran_pretes'  => ['role' => 'mahasiswa', 'label' => 'Punya data pendaftaran pretes', 'page' => true],
        'beranda_pretes_selesai'      => ['role' => 'mahasiswa', 'label' => 'Periode pretesnya sudah selesai', 'page' => true],
        'beranda_cbt_terkumpul'       => ['role' => 'mahasiswa', 'label' => 'CBT pretes resmi sudah dikumpulkan', 'page' => true],

        // ── Mahasiswa: kondisi turunan ─────────────────────────────────────────
        'menu_pretes_tampil' => [
            'role' => 'mahasiswa',
            'label' => 'Tahap pretes berlaku (terdaftar pretes, bukan peserta tutorial aktif/RPL)',
            'rule' => ['all' => ['pretes_terdaftar'], 'none' => [
                'tutorial_aktif',
                ['all' => ['program_rpl'], 'any' => ['rpl_terdaftar', 'rpl_lulus']],
            ]],
        ],
        'sedang_pretes' => [
            'role' => 'mahasiswa',
            'label' => 'Sedang menjalani pretes',
            'rule' => ['all' => ['menu_pretes_tampil', 'pretes_aktif']],
        ],
        'menu_tutorial_tampil' => [
            'role' => 'mahasiswa',
            'label' => 'Tahap tutorial reguler berlaku',
            'rule' => [
                'none' => ['program_rpl', 'sedang_pretes'],
                'any' => ['tutorial_terdaftar', ['all' => ['pretes_terdaftar'], 'none' => ['lulus_pretes']]],
            ],
        ],

        // ── Tutor (role dosen) ────────────────────────────────────────────────
        'penguji_pretes_terjadwal' => ['role' => 'dosen', 'label' => 'Terjadwal sebagai penguji pretes'],
        'tutor_rpl'                => ['role' => 'dosen', 'label' => 'Tutor Tutorial RPL'],

        // ── Admin ─────────────────────────────────────────────────────────────
        'periode_pretes_aktif'   => ['role' => 'admin', 'label' => 'Ada periode pretes aktif', 'page' => true],
        'periode_tutorial_aktif' => ['role' => 'admin', 'label' => 'Ada periode tutorial aktif', 'page' => true],
    ];
    return $conditions;
}

/** Item admin sidebar: semuanya tampil secara bawaan. [kunci, grup, label, file tujuan] */
function menuRuleAdminSidebarItems(): array {
    return [
        ['dashboard', 'Menu Utama', 'Dashboard Admin', 'admin/dashboard.php'],
        ['pretes_pengaturan_tutor', 'Pretes Reguler', 'Pengaturan Tutor', 'admin/pretes-pengaturan-tutor.php'],
        ['pretes_dosen', 'Pretes Reguler', 'Penguji & Kuota Pretes', 'admin/pretes-dosen.php'],
        ['pretes_jadwal', 'Pretes Reguler', 'Kelola Jadwal Pretes', 'admin/pretes-jadwal.php'],
        ['pretes_peserta', 'Pretes Reguler', 'Data Peserta Pretes', 'admin/pretes-peserta.php'],
        ['pretes_nilai', 'Pretes Reguler', 'Nilai Rinci & Absensi Pretes', 'admin/pretes-nilai.php'],
        ['pretes_tugas', 'Pretes Reguler', 'Kelola Tugas Pretes', 'admin/pretes-tugas.php'],
        ['pretes_cbt', 'Pretes Reguler', 'Bank Soal & Hasil CBT', 'pretes-ujian.php?cbt_bank=1'],
        ['pretes_rekap_nilai', 'Pretes Reguler', 'Rekapitulasi Nilai Pretes', 'admin/pretes-rekap-nilai.php'],
        ['pretes_rpl_pengaturan_tutor', 'Pretes RPL', 'Pengaturan Tutor', 'admin/pretes-rpl-pengaturan-tutor.php'],
        ['pretes_rpl_dosen', 'Pretes RPL', 'Penguji & Kuota Pretes', 'admin/pretes-rpl-dosen.php'],
        ['pretes_rpl_jadwal', 'Pretes RPL', 'Kelola Jadwal Pretes', 'admin/pretes-rpl-jadwal.php'],
        ['pretes_rpl_peserta', 'Pretes RPL', 'Data Peserta Pretes', 'admin/pretes-rpl-peserta.php'],
        ['pretes_rpl_nilai', 'Pretes RPL', 'Nilai Rinci & Absensi Pretes', 'admin/pretes-rpl-nilai.php'],
        ['pretes_rpl_tugas', 'Pretes RPL', 'Kelola Tugas Pretes', 'admin/pretes-rpl-tugas.php'],
        ['pretes_rpl_cbt', 'Pretes RPL', 'Bank Soal & Hasil CBT', 'pretes-ujian.php?cbt_bank=1&program=rpl'],
        ['pretes_rpl_rekap_nilai', 'Pretes RPL', 'Rekapitulasi Nilai Pretes', 'admin/pretes-rpl-rekap-nilai.php'],
        ['tutorial_kelas', 'Tutorial Reguler', 'Kelola Kelas Tutorial', 'admin/tutorial-kelas.php'],
        ['tutorial_pendaftaran_kolektif', 'Tutorial Reguler', 'Pendaftaran Kolektif', 'admin/tutorial-pendaftaran-kolektif.php'],
        ['tutorial_data_pendaftar', 'Tutorial Reguler', 'Data Pendaftar', 'admin/tutorial-data-pendaftar.php'],
        ['tutorial_pengaturan_generate', 'Tutorial Reguler', 'Pengaturan & Generate', 'admin/tutorial-pengaturan-generate.php'],
        ['tutorial_hasil_plotting', 'Tutorial Reguler', 'Hasil Plotting & Jadwal', 'admin/tutorial-hasil-plotting.php'],
        ['tutorial_rekap_absensi', 'Tutorial Reguler', 'Rekap Kehadiran', 'admin/tutorial-rekap-absensi.php'],
        ['tutorial_cbt', 'Tutorial Reguler', 'Ujian Tulis Tutorial (CBT)', 'admin/tutorial-cbt.php'],
        ['tutorial_rekap_nilai', 'Tutorial Reguler', 'Rekapitulasi Nilai', 'rekap-nilai.php'],
        ['tutorial_rpl_periode', 'Tutorial RPL', 'Periode Pendaftaran RPL', 'admin/tutorial-rpl-periode.php'],
        ['tutorial_rpl_pendaftaran', 'Tutorial RPL', 'Data Pendaftar Tutorial RPL', 'admin/tutorial-rpl-pendaftaran.php'],
        ['tutorial_rpl_pengaturan_generate', 'Tutorial RPL', 'Pengaturan & Generate RPL', 'admin/tutorial-rpl-pengaturan-generate.php'],
        ['tutorial_rpl_kelas', 'Tutorial RPL', 'Kelola Kelompok & Tutor', 'admin/tutorial-rpl-kelas.php'],
        ['tutorial_rpl_tugas', 'Tutorial RPL', 'Kelola Tugas Tutorial RPL', 'admin/tutorial-rpl-tugas.php'],
        ['tutorial_rpl_presensi', 'Tutorial RPL', 'Verifikasi Tugas & Presensi', 'admin/tutorial-rpl-presensi.php'],
        ['tutorial_rpl_cbt', 'Tutorial RPL', 'Ujian Tulis Tutorial (CBT)', 'admin/tutorial-rpl-cbt.php'],
        ['tutorial_rpl_nilai', 'Tutorial RPL', 'Rekapitulasi Nilai RPL', 'admin/tutorial-rpl-nilai.php'],
        ['kelola_nilai', 'Manajemen Sertifikat', 'Kelola Nilai (Lama)', 'admin/kelola-nilai.php'],
        ['pengambilan_sertifikat', 'Manajemen Sertifikat', 'Pengambilan Sertifikat', 'admin/pengambilan-sertifikat.php'],
        ['keuangan_rencana', 'Keuangan', 'Rencana Anggaran', 'admin/keuangan.php?view=rencana-anggaran'],
        ['keuangan_transaksi', 'Keuangan', 'Transaksi (In/Out)', 'admin/keuangan.php?view=transaksi'],
        ['keuangan_bisyarah', 'Keuangan', 'Bisyarah', 'admin/keuangan.php?view=bisyarah'],
        ['keuangan_laporan', 'Keuangan', 'Laporan', 'admin/keuangan.php?view=laporan'],
        ['users', 'Pengguna & Fasilitas', 'Kelola Pengguna', 'admin/users.php'],
        ['ruangan', 'Pengguna & Fasilitas', 'Kelola Ruangan', 'admin/ruangan.php'],
        ['absensi_alkhidmah', 'Pengguna & Fasilitas', 'Absensi Al Khidmah', 'admin/absensi-alkhidmah.php'],
        ['rekap_alkhidmah', 'Pengguna & Fasilitas', 'Rekap Kehadiran Al Khidmah', 'admin/rekap-alkhidmah.php'],
        ['inventaris_surat', 'Administrasi & Layanan', 'Inventaris Surat', 'admin/inventaris-surat.php'],
        ['jaminan', 'Administrasi & Layanan', 'Jaminan Mahasiswa', 'admin/jaminan.php'],
        ['pengumuman', 'Sistem & Pengumuman', 'Kelola Pengumuman', 'admin/pengumuman.php'],
        ['log_aktivitas', 'Sistem & Pengumuman', 'Log Aktivitas', 'admin/log-aktivitas.php'],
        ['backup_restore', 'Sistem & Pengumuman', 'Backup & Restore', 'admin/backup-restore.php'],
        ['manajemen_menu', 'Sistem & Pengumuman', 'Manajemen Menu', 'admin/manajemen-menu.php'],
    ];
}

/** Katalog item beserta aturan bawaan. */
function menuRuleItems(): array {
    static $items = null;
    if ($items !== null) return $items;
    $always = [];
    $items = [
        // ── Mahasiswa: sidebar ────────────────────────────────────────────────
        'mhs.sidebar.dashboard'           => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Dashboard', 'label' => 'Dashboard', 'rule' => $always],
        // Pendaftaran terbuka bebas selama periode dibuka untuk programnya (Semua/RPL/Reguler); tidak
        // menunggu sudah pernah mendaftar. Sembunyi bila sudah lulus pretes atau sudah terdaftar di periode itu.
        'mhs.sidebar.pretes_daftar'       => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Pretes', 'label' => 'Daftar Pretes',
            'rule' => ['all' => ['daftar_pretes_dibuka'], 'none' => ['lulus_pretes', 'pretes_terdaftar_periode_aktif']]],
        'mhs.sidebar.pretes_peserta'      => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Pretes', 'label' => 'Peserta & Jadwal Pretes', 'rule' => 'menu_pretes_tampil'],
        'mhs.sidebar.pretes_hasil'        => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Pretes', 'label' => 'Hasil Pretes', 'rule' => 'menu_pretes_tampil'],
        'mhs.sidebar.pretes_sertifikat'   => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Pretes', 'label' => 'Scan Pengambilan Sertifikat (Pretes)',
            'rule' => ['all' => ['lulus_pretes', 'menu_pretes_tampil', ['none' => ['menu_tutorial_tampil']], 'sertifikat_pretes_tersedia']]],
        'mhs.sidebar.rpl_info'            => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial RPL', 'label' => 'Info & Kelas RPL', 'rule' => 'program_rpl'],
        // Hanya mahasiswa RPL, saat periode RPL dibuka; bebas dari tutorial bila sudah lulus pretes (kriteria RPL: CBT).
        'mhs.sidebar.rpl_daftar'          => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial RPL', 'label' => 'Daftar Tutorial RPL',
            'rule' => ['all' => ['program_rpl', 'pendaftaran_rpl_dibuka'], 'none' => ['rpl_lulus', 'rpl_terdaftar', 'lulus_pretes']]],
        // Tutorial Reguler: bebas saat dibuka, tanpa menunggu pernah mendaftar pretes. Tidak untuk RPL (salah program),
        // yang sudah lulus pretes (kriteria Reguler: CBT & praktik) atau tutorial, atau sudah terdaftar tahun ajaran ini.
        'mhs.sidebar.tutorial_pendaftaran'=> ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial', 'label' => 'Pendaftaran Tutorial',
            'rule' => ['all' => ['pendaftaran_tutorial_dibuka'], 'none' => ['program_rpl', 'lulus_pretes', 'lulus_tutorial', 'tutorial_aktif', 'tutorial_peserta_periode_ini', 'sedang_pretes']]],
        'mhs.sidebar.tutorial_info'       => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial', 'label' => 'Info Tutorial', 'rule' => 'menu_tutorial_tampil'],
        // Rincian nilai & kelulusan butuh catatan pendaftaran tutorial (alumni tetap dapat melihat riwayatnya);
        // peserta pretes yang belum mendaftar tutorial tidak melihat halaman yang pasti kosong.
        'mhs.sidebar.tutorial_rincian_nilai' => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial', 'label' => 'Rincian Nilai',
            'rule' => ['all' => ['menu_tutorial_tampil', 'tutorial_terdaftar']]],
        'mhs.sidebar.tutorial_kelulusan'  => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial', 'label' => 'Kelulusan Tutorial',
            'rule' => ['all' => ['menu_tutorial_tampil', 'tutorial_terdaftar']]],
        'mhs.sidebar.tutorial_sertifikat' => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Tutorial', 'label' => 'Scan Pengambilan Sertifikat (Tutorial)',
            'rule' => ['all' => ['menu_tutorial_tampil', 'sertifikat_tutorial_tersedia']]],
        // Scan QR absensi di ruang ujian: tampil selama mahasiswa terdaftar pada periode pretes yang sedang dibuka
        // (sebelumnya terbalik: disembunyikan saat pretes berjalan dan baru muncul setelah selesai).
        'mhs.sidebar.absensi_pretes'      => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Absensi', 'label' => 'Absensi Pretes',
            'rule' => ['all' => ['pretes_terdaftar_periode_aktif'], 'none' => ['lulus_pretes']]],
        // Absensi tutorial hanya untuk peserta periode sekarang (tahun ajaran ini atau mengulang), bukan alumni lama.
        'mhs.sidebar.absensi_tutorial'    => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Absensi', 'label' => 'Absensi Tutorial',
            'rule' => ['all' => ['menu_tutorial_tampil', 'tutorial_terdaftar', 'tutorial_peserta_berlaku'], 'none' => ['sedang_pretes']]],
        // Absensi al Khidmah dibuka untuk semua mahasiswa (keputusan pengguna 2026-12-06), tanpa syarat.
        'mhs.sidebar.absensi_alkhidmah'   => ['role' => 'mahasiswa', 'area' => 'sidebar', 'group' => 'Absensi', 'label' => 'Absensi al Khidmah',
            'rule' => $always],

        // ── Mahasiswa: kartu beranda ──────────────────────────────────────────
        'mhs.card.tryout_wajib'       => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Pemberitahuan', 'label' => 'Wajib Mengikuti Tryout Pretes',
            // Sama dengan logika lama: dihitung sebelum header, hanya dikecualikan peserta tutorial aktif.
            'rule' => ['all' => [['none' => ['tutorial_aktif']], 'beranda_tryout_dibuka']]],
        'mhs.card.alkhidmah_jumat'    => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Pemberitahuan', 'label' => "Pengingat Absensi Al Khidmah (Jum'at awal bulan)",
            'rule' => ['all' => ['jumat_pertama'], 'none' => ['beranda_jadwal_alkhidmah']]],
        'mhs.card.stat_pretes'        => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Statistik', 'label' => 'Pretes Terdaftar & Status Pretes', 'rule' => 'menu_pretes_tampil'],
        'mhs.card.stat_tutorial'      => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Statistik', 'label' => 'Status Tutorial', 'rule' => $always],
        'mhs.card.jadwal_alkhidmah'   => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Tutorial', 'label' => 'Jadwal Wajib Al Khidmah', 'rule' => 'beranda_jadwal_alkhidmah'],
        'mhs.card.cbt_tutorial_reguler' => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Tutorial', 'label' => 'Ujian Tulis Tutorial Reguler (CBT)',
            'rule' => ['all' => ['beranda_akun_mahasiswa'], 'none' => ['program_rpl'], 'any' => ['beranda_tutorial_reguler', 'beranda_akun_penguji_sistem']]],
        'mhs.card.jadwal_pretes'      => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Pretes', 'label' => 'Jadwal & Status Pretes',
            'rule' => ['all' => ['menu_pretes_tampil', 'beranda_pendaftaran_pretes'], 'none' => ['beranda_pretes_selesai', 'beranda_cbt_terkumpul']]],
        'mhs.card.hasil_cbt_pretes'   => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Pretes', 'label' => 'Hasil CBT Pretes',
            'rule' => ['all' => ['menu_pretes_tampil', 'beranda_pendaftaran_pretes', 'beranda_cbt_terkumpul']]],
        'mhs.card.pretes_selesai'     => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Pretes', 'label' => 'Pretes Telah Selesai',
            'rule' => ['all' => ['menu_pretes_tampil', 'beranda_pendaftaran_pretes', 'beranda_pretes_selesai'], 'none' => ['beranda_cbt_terkumpul']]],
        'mhs.card.tutorial_terdaftar' => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Tutorial', 'label' => 'Pendaftaran Tutorial Saya', 'rule' => 'beranda_tutorial_reguler'],
        'mhs.card.pengumuman'         => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Informasi', 'label' => 'Pengumuman Terbaru', 'rule' => $always],
        // Tombol & banner scan absensi di dalam kartu "Jadwal & Status Pretes" (aturan lama saling meniadakan sehingga tidak pernah tampil).
        'mhs.card.absensi'            => ['role' => 'mahasiswa', 'area' => 'card', 'group' => 'Absensi', 'label' => 'Scan Absensi Pretes (dalam kartu Jadwal Pretes)',
            'rule' => ['all' => ['pretes_terdaftar_periode_aktif'], 'none' => ['lulus_pretes']]],

        // ── Tutor (role dosen): sidebar ───────────────────────────────────────
        'dosen.sidebar.dashboard'       => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Dashboard', 'label' => 'Dashboard Dosen', 'rule' => $always],
        'dosen.sidebar.pretes'          => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Penilaian & Absensi Pretes', 'rule' => 'penguji_pretes_terjadwal'],
        'dosen.sidebar.pretes_rekap'    => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Rekapitulasi Nilai Pretes', 'rule' => 'penguji_pretes_terjadwal'],
        'dosen.sidebar.kelas'           => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Kelas Anda', 'rule' => $always],
        'dosen.sidebar.diktat'          => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Diktat Tutorial', 'rule' => $always],
        'dosen.sidebar.rekap_nilai'     => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Rekapitulasi Nilai', 'rule' => $always],
        'dosen.sidebar.tutorial_rpl'    => ['role' => 'dosen', 'area' => 'sidebar', 'group' => 'Akademik', 'label' => 'Tutorial RPL', 'rule' => 'tutor_rpl'],

        // ── Tutor (role dosen): kartu beranda ─────────────────────────────────
        'dosen.card.statistik'          => ['role' => 'dosen', 'area' => 'card', 'group' => 'Statistik', 'label' => 'Kelas, Mahasiswa & Diktat', 'rule' => $always],
        'dosen.card.info_pretes'        => ['role' => 'dosen', 'area' => 'card', 'group' => 'Pretes', 'label' => 'Info Absensi & Input Nilai Pretes', 'rule' => 'penguji_pretes_terjadwal'],
        'dosen.card.diktat'             => ['role' => 'dosen', 'area' => 'card', 'group' => 'Tutorial', 'label' => 'Banner Diktat Tutorial', 'rule' => $always],
        'dosen.card.kelas_terbaru'      => ['role' => 'dosen', 'area' => 'card', 'group' => 'Tutorial', 'label' => 'Kelas Terbaru', 'rule' => $always],

        // ── Admin: kartu beranda ─────────────────────────────────────────────
        'admin.card.chip_pretes'        => ['role' => 'admin', 'area' => 'card', 'group' => 'Sambutan', 'label' => 'Penanda periode pretes aktif', 'rule' => 'periode_pretes_aktif'],
        'admin.card.chip_tutorial'      => ['role' => 'admin', 'area' => 'card', 'group' => 'Sambutan', 'label' => 'Penanda periode tutorial aktif', 'rule' => 'periode_tutorial_aktif'],
        'admin.card.statistik'          => ['role' => 'admin', 'area' => 'card', 'group' => 'Statistik', 'label' => 'Statistik LPPAI', 'rule' => $always],
        'admin.card.aksi_cepat'         => ['role' => 'admin', 'area' => 'card', 'group' => 'Aksi', 'label' => 'Aksi Cepat Administrasi', 'rule' => $always],
        'admin.card.pendaftaran_terbaru'=> ['role' => 'admin', 'area' => 'card', 'group' => 'Pendaftaran', 'label' => 'Pendaftar Terbaru per Periode Aktif', 'rule' => $always],
    ];
    foreach (menuRuleAdminSidebarItems() as [$key, $group, $label, $href]) {
        $items['admin.sidebar.' . $key] = ['role' => 'admin', 'area' => 'sidebar', 'group' => $group, 'label' => $label, 'href' => $href, 'rule' => $always];
    }
    return $items;
}

/** Konteks kondisi satu pengguna. Fakta dievaluasi malas (lazy) dan disimpan per konteks. */
final class MenuRuleContext {
    public string $role;
    public int $userId;
    private array $facts;
    private array $overrides;
    private array $resolved = [];
    private array $resolving = [];

    /** @param array $overrides aturan tersimpan dari tabel menu_rules (lihat menuRuleOverrides) */
    public function __construct(string $role, array $facts, int $userId = 0, array $overrides = []) {
        $this->role = $role;
        $this->facts = $facts;
        $this->userId = $userId;
        $this->overrides = $overrides;
    }

    public function overrides(): array {
        return $this->overrides;
    }

    /** Konteks baru dengan fakta tambahan dari halaman (mis. data beranda). */
    public function with(array $facts): self {
        $copy = clone $this;
        foreach ($facts as $key => $value) {
            $copy->facts[$key] = $value;
            unset($copy->resolved[$key]);
        }
        // Kondisi turunan bisa bergantung pada fakta baru: hitung ulang.
        foreach (menuRuleConditions() as $key => $definition) {
            if (isset($definition['rule'])) unset($copy->resolved[$key]);
        }
        return $copy;
    }

    public function fact(string $key): bool {
        if (array_key_exists($key, $this->resolved)) return $this->resolved[$key];
        if (isset($this->resolving[$key])) {
            throw new LogicException("Kondisi menu melingkar: {$key}");
        }
        $this->resolving[$key] = true;
        try {
            $definition = menuRuleConditions()[$key] ?? null;
            if ($definition === null) {
                error_log("Kondisi menu tidak dikenal: {$key}");
                $value = false;
            } elseif (isset($definition['rule'])) {
                $value = menuRuleEvaluate($definition['rule'], $this);
            } else {
                $raw = $this->facts[$key] ?? false;
                if ($raw instanceof Closure) {
                    try {
                        $raw = $raw();
                    } catch (Throwable $error) {
                        error_log("Kondisi menu {$key} gagal dihitung: " . $error->getMessage());
                        $raw = false;
                    }
                }
                $value = (bool)$raw;
            }
        } finally {
            unset($this->resolving[$key]);
        }
        return $this->resolved[$key] = $value;
    }
}

/** Evaluasi aturan: string kondisi, atau {all, any, none} bersarang. Aturan kosong = selalu tampil. */
function menuRuleEvaluate($rule, MenuRuleContext $ctx): bool {
    if (is_string($rule)) return $ctx->fact($rule);
    if (!is_array($rule)) return (bool)$rule;
    foreach ($rule['all'] ?? [] as $part) {
        if (!menuRuleEvaluate($part, $ctx)) return false;
    }
    $any = $rule['any'] ?? [];
    if ($any) {
        $matched = false;
        foreach ($any as $part) {
            if (menuRuleEvaluate($part, $ctx)) { $matched = true; break; }
        }
        if (!$matched) return false;
    }
    foreach ($rule['none'] ?? [] as $part) {
        if (menuRuleEvaluate($part, $ctx)) return false;
    }
    return true;
}

function menuRuleVisible(string $itemKey, MenuRuleContext $ctx): bool {
    $item = menuRuleItems()[$itemKey] ?? null;
    if ($item === null) {
        // Item tidak dikenal tetap tampil agar salah ketik tidak menyembunyikan menu diam-diam.
        error_log("Item menu tidak dikenal: {$itemKey}");
        return true;
    }
    if ($item['role'] !== $ctx->role) return false;
    $effective = menuRuleEffective($itemKey, $ctx->overrides());
    if ($effective['mode'] === 'sembunyi') return false;
    return menuRuleEvaluate($effective['rule'], $ctx);
}

// ── Aturan tersimpan (tabel menu_rules) ─────────────────────────────────────
// mode: tampil (selalu tampil), sembunyi (selalu sembunyi), bersyarat (rule_json {all,any,none}).
// Tanpa baris = ikuti aturan bawaan di kode. Hanya tampil/sembunyi; urutan & label tidak diatur.

const MENU_RULE_MODES = [
    'bawaan' => 'Ikuti aturan bawaan',
    'tampil' => 'Selalu tampil',
    'sembunyi' => 'Selalu sembunyi',
    'bersyarat' => 'Tampil bila kondisi terpenuhi',
];

/** Item yang tidak boleh diubah agar admin tidak terkunci dari halaman ini. */
const MENU_RULE_LOCKED = ['admin.sidebar.dashboard', 'admin.sidebar.manajemen_menu'];

function menuRulesEnsureTable(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS menu_rules (
        item_key VARCHAR(120) NOT NULL PRIMARY KEY,
        mode VARCHAR(20) NOT NULL,
        rule_json TEXT NULL,
        updated_by INT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
    )");
}

/**
 * Aturan tersimpan per item. Tabel belum ada / gagal dibaca = tidak ada aturan tersimpan
 * (aturan bawaan dipakai). Halaman biasa tidak pernah membuat tabel.
 */
function menuRuleOverrides(?PDO $db): array {
    if (!$db) return [];
    try {
        $rows = $db->query('SELECT item_key, mode, rule_json, updated_by, updated_at FROM menu_rules')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $error) {
        return [];
    }
    $overrides = [];
    foreach ($rows as $row) {
        $rule = null;
        if ($row['rule_json'] !== null && $row['rule_json'] !== '') {
            $decoded = json_decode((string)$row['rule_json'], true);
            $rule = is_array($decoded) ? $decoded : false;
        }
        $overrides[(string)$row['item_key']] = [
            'mode' => (string)$row['mode'],
            'rule' => $rule,
            'updated_by' => $row['updated_by'] !== null ? (int)$row['updated_by'] : null,
            'updated_at' => $row['updated_at'],
        ];
    }
    return $overrides;
}

/** Kondisi yang boleh dipakai untuk satu role (fakta, fakta halaman, dan turunan). */
function menuRuleConditionsForRole(string $role): array {
    return array_filter(menuRuleConditions(), static fn(array $condition) => $condition['role'] === $role);
}

/**
 * Kondisi yang hanya dihitung di halaman beranda (fakta 'page', atau turunan yang memakainya).
 * Di halaman lain nilainya selalu tidak terpenuhi, sehingga tidak cocok untuk menu sidebar.
 */
function menuRuleConditionIsPageOnly(string $key, array $seen = []): bool {
    $condition = menuRuleConditions()[$key] ?? null;
    if ($condition === null) return false;
    if (!empty($condition['page'])) return true;
    if (!isset($condition['rule']) || isset($seen[$key])) return false;
    $seen[$key] = true;
    $uses = static function ($rule) use (&$uses, $seen): bool {
        if (is_string($rule)) return menuRuleConditionIsPageOnly($rule, $seen);
        if (!is_array($rule)) return false;
        foreach (['all', 'any', 'none'] as $part) {
            foreach ($rule[$part] ?? [] as $entry) {
                if ($uses($entry)) return true;
            }
        }
        return false;
    };
    return $uses($condition['rule']);
}

/** Kondisi yang boleh dipakai satu area: menu sidebar tanpa kondisi khusus beranda. */
function menuRuleConditionsForArea(string $role, string $area): array {
    $conditions = menuRuleConditionsForRole($role);
    if ($area !== 'sidebar') return $conditions;
    return array_filter($conditions, static fn($condition, $key) => !menuRuleConditionIsPageOnly($key), ARRAY_FILTER_USE_BOTH);
}

/**
 * Validasi aturan bersyarat dari formulir: {all, any, none} berisi kunci kondisi role yang sama.
 * Untuk menu sidebar ($area = 'sidebar'), kondisi khusus beranda ditolak.
 * @return string[] pesan galat (kosong = sah)
 */
function menuRuleValidate(string $role, $rule, string $area = ''): array {
    if (!is_array($rule)) return ['Format aturan tidak sah.'];
    $errors = [];
    $allowed = menuRuleConditionsForRole($role);
    $total = 0;
    foreach ($rule as $part => $keys) {
        if (!in_array($part, ['all', 'any', 'none'], true)) {
            $errors[] = 'Bagian aturan tidak dikenal.';
            continue;
        }
        if (!is_array($keys)) {
            $errors[] = 'Format aturan tidak sah.';
            continue;
        }
        foreach ($keys as $key) {
            if (!is_string($key) || !isset($allowed[$key])) {
                $errors[] = 'Kondisi tidak dikenal untuk role ini: ' . (is_string($key) ? $key : '?');
                continue;
            }
            if ($area === 'sidebar' && menuRuleConditionIsPageOnly($key)) {
                $errors[] = 'Kondisi "' . $allowed[$key]['label'] . '" hanya dihitung di halaman beranda, sehingga tidak dapat dipakai untuk menu sidebar.';
                continue;
            }
            $total++;
        }
    }
    if (!$errors && $total === 0) $errors[] = 'Pilih minimal satu kondisi, atau gunakan "Selalu tampil".';
    return array_values(array_unique($errors));
}

/** Rapikan aturan formulir: hanya bagian berisi, kunci unik, urutan sesuai katalog. */
function menuRuleNormalize(array $rule): array {
    $order = array_keys(menuRuleConditions());
    $normalized = [];
    foreach (['all', 'any', 'none'] as $part) {
        $keys = array_values(array_intersect($order, array_unique((array)($rule[$part] ?? []))));
        if ($keys) $normalized[$part] = $keys;
    }
    return $normalized;
}

/**
 * Aturan yang berlaku untuk item: aturan tersimpan bila sah, selain itu aturan bawaan.
 * @return array{mode:string, rule:mixed, source:string, invalid:bool}
 */
function menuRuleEffective(string $itemKey, array $overrides): array {
    $item = menuRuleItems()[$itemKey] ?? null;
    $default = ['mode' => 'bawaan', 'rule' => $item['rule'] ?? [], 'source' => 'bawaan', 'invalid' => false];
    if ($item === null || in_array($itemKey, MENU_RULE_LOCKED, true) || !isset($overrides[$itemKey])) return $default;
    $override = $overrides[$itemKey];
    switch ($override['mode']) {
        case 'tampil':
            return ['mode' => 'tampil', 'rule' => [], 'source' => 'tersimpan', 'invalid' => false];
        case 'sembunyi':
            return ['mode' => 'sembunyi', 'rule' => [], 'source' => 'tersimpan', 'invalid' => false];
        case 'bersyarat':
            if (is_array($override['rule']) && !menuRuleValidate($item['role'], $override['rule'], $item['area'])) {
                return ['mode' => 'bersyarat', 'rule' => $override['rule'], 'source' => 'tersimpan', 'invalid' => false];
            }
            break;
    }
    // Aturan tersimpan rusak (mis. kondisi sudah dihapus dari kode): pakai bawaan, jangan sembunyikan diam-diam.
    error_log("Aturan menu tersimpan untuk {$itemKey} tidak sah; memakai aturan bawaan.");
    return ['invalid' => true] + $default;
}

/**
 * Simpan aturan satu item. mode 'bawaan' menghapus aturan tersimpan.
 * @return string[] pesan galat (kosong = tersimpan)
 */
function menuRuleSave(PDO $pdo, string $itemKey, string $mode, array $rule, int $adminId): array {
    $item = menuRuleItems()[$itemKey] ?? null;
    if ($item === null) return ['Item menu tidak dikenal.'];
    if (in_array($itemKey, MENU_RULE_LOCKED, true)) return ['Item ini dikunci agar admin tidak kehilangan akses ke halaman pengaturan.'];
    if (!isset(MENU_RULE_MODES[$mode])) return ['Pilihan aturan tidak dikenal.'];
    $json = null;
    if ($mode === 'bersyarat') {
        $rule = menuRuleNormalize($rule);
        $errors = menuRuleValidate($item['role'], $rule, $item['area']);
        if ($errors) return $errors;
        $json = json_encode($rule, JSON_UNESCAPED_UNICODE);
    }
    menuRulesEnsureTable($pdo);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM menu_rules WHERE item_key = ?')->execute([$itemKey]);
        if ($mode !== 'bawaan') {
            $pdo->prepare('INSERT INTO menu_rules (item_key, mode, rule_json, updated_by, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)')
                ->execute([$itemKey, $mode, $json, $adminId ?: null]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
    return [];
}

/** Uraian aturan dalam kalimat, untuk halaman admin. */
function menuRuleDescribe($rule): string {
    $conditions = menuRuleConditions();
    $name = static function ($part) use (&$name, $conditions): string {
        if (is_string($part)) return $conditions[$part]['label'] ?? $part;
        return '(' . menuRuleDescribe($part) . ')';
    };
    if (is_string($rule)) return $name($rule);
    if (!is_array($rule) || !array_filter([$rule['all'] ?? [], $rule['any'] ?? [], $rule['none'] ?? []])) return 'Selalu tampil';
    $parts = [];
    if (!empty($rule['all'])) $parts[] = implode(' dan ', array_map($name, $rule['all']));
    if (!empty($rule['any'])) $parts[] = (count($rule['any']) > 1 ? 'salah satu dari: ' : '') . implode(' atau ', array_map($name, $rule['any']));
    if (!empty($rule['none'])) $parts[] = 'kecuali ' . implode(' atau ', array_map($name, $rule['none']));
    return implode('; ', $parts);
}

/** Fakta bawaan per role, dihitung malas dari fungsi yang sudah ada. */
function menuRuleContext(?PDO $db, ?array $user, ?string $roleOverride = null): MenuRuleContext {
    $role = $roleOverride ?? (string)($user['role'] ?? '');
    $userId = (int)($user['id'] ?? 0);
    if (!in_array($role, MENU_RULE_ROLES, true)) $role = 'mahasiswa';
    $overrides = menuRuleOverrides($db);

    if ($role === 'dosen') {
        return new MenuRuleContext('dosen', [
            'penguji_pretes_terjadwal' => static function () use ($db, $user) {
                if (!$db) return false;
                require_once __DIR__ . '/pretes-examiner.php';
                return pretesExaminerIsScheduled($db, $user);
            },
            'tutor_rpl' => static function () use ($db, $user) {
                if (!$db) return false;
                require_once __DIR__ . '/tutorial-rpl-helper.php';
                return tutorialRplIsTutor($db, $user);
            },
        ], $userId, $overrides);
    }
    if ($role === 'admin') {
        return new MenuRuleContext('admin', [], $userId, $overrides);
    }

    require_once __DIR__ . '/pretes-helper.php';
    require_once __DIR__ . '/tutorial-membership.php';
    $isRpl = strtoupper(trim((string)($user['jenis_program'] ?? ''))) === 'RPL';
    $withDb = static fn(Closure $compute) => static fn() => $db ? $compute($db) : false;
    // Panggil helper bila tersedia; nilai bawaan sama dengan logika lama sidebar (function_exists).
    $call = static fn(string $function, array $args, bool $default = false) => static fn() =>
        ($db && function_exists($function)) ? (bool)$function($db, ...$args) : $default;
    $rplHelper = static function () { require_once __DIR__ . '/tutorial-rpl-helper.php'; };

    return new MenuRuleContext('mahasiswa', [
        'pretes_terdaftar' => $call('studentHasPretesRegistration', [$user]),
        'pretes_aktif' => $call('isMahasiswaPretesAktif', [$user]),
        'lulus_pretes' => $user ? $call('isUserLulusPretes', [$userId]) : false,
        'daftar_pretes_dibuka' => $call('shouldShowDaftarPretesToStudent', [$user], true),
        'sertifikat_pretes_tersedia' => $withDb(static function (PDO $pdo) use ($user) {
            require_once __DIR__ . '/pretes-certificate.php';
            return pretesIsRplCbtOnlyUser($user) ? (pretesCertificateAnnouncement($pdo, $user ?? []) !== null) : true;
        }),
        'tutorial_terdaftar' => $call('studentHasTutorialRegistration', [$user]),
        'tutorial_aktif' => $call('studentHasActiveTutorialRegistration', [$user]),
        'pendaftaran_tutorial_dibuka' => $call('tutorialRegistrationPeriodOpen', []),
        'pendaftaran_rpl_dibuka' => $withDb(static function (PDO $pdo) use ($isRpl, $rplHelper) {
            if (!$isRpl) return false;
            $rplHelper();
            if (!function_exists('tutorialRplActivePeriod')) require_once __DIR__ . '/tutorial-rpl-periods.php';
            $period = tutorialRplActivePeriod($pdo);
            return $period !== null && tutorialRplRegistrationWindow(null, tutorialRplPeriodPolicy($period)) === 'open';
        }),
        'pretes_terdaftar_periode_aktif' => $withDb(static function (PDO $pdo) use ($user, $userId) {
            $period = getActivePretesPeriod($pdo, pretesProgramKey($user['jenis_program'] ?? ''));
            if (!$period || trim((string)($period['periode'] ?? '')) === '') return false;
            $stmt = $pdo->prepare('SELECT 1 FROM pretes_registrations WHERE user_id = ? AND periode = ? LIMIT 1');
            $stmt->execute([$userId, $period['periode']]);
            return (bool)$stmt->fetchColumn();
        }),
        'lulus_tutorial' => $withDb(static function (PDO $pdo) use ($userId) {
            return tutorialStudentPassedTutorial(tutorialStudentRegistrations($pdo, $userId));
        }),
        'tutorial_peserta_berlaku' => $withDb(static function (PDO $pdo) use ($isRpl, $userId) {
            if ($isRpl) return false;
            return (bool)tutorialRegistrationEligibility(tutorialStudentRegistrations($pdo, $userId), tutorialCurrentAcademicYear($pdo))['eligible'];
        }),
        'tutorial_peserta_periode_ini' => $withDb(static function (PDO $pdo) use ($isRpl, $userId) {
            if ($isRpl) return false;
            return (bool)tutorialRegistrationEligibility(tutorialStudentRegistrations($pdo, $userId), tutorialCurrentAcademicYear($pdo))['current'];
        }),
        'sertifikat_tutorial_tersedia' => $call('studentCanAccessCertificateScan', [$user]),
        'program_rpl' => $isRpl,
        'rpl_terdaftar' => $withDb(static function (PDO $pdo) use ($isRpl, $userId, $rplHelper) {
            if (!$isRpl) return false;
            $rplHelper();
            return tutorialRplIsUserRegistered($pdo, $userId);
        }),
        'rpl_lulus' => $withDb(static function (PDO $pdo) use ($isRpl, $userId, $rplHelper) {
            if (!$isRpl) return false;
            $rplHelper();
            return tutorialRplIsUserLulus($pdo, $userId);
        }),
        'jumat_pertama' => static fn() => date('w') == 5 && date('j') <= 7,
    ], $userId, $overrides);
}

/**
 * Konteks untuk sidebar: pakai konteks yang sudah disiapkan halaman (bila milik pengguna
 * yang sama) agar sidebar dan beranda membaca kondisi yang identik dalam satu request.
 */
function menuRuleContextFor(?PDO $db, ?array $user, $prepared = null): MenuRuleContext {
    if ($prepared instanceof MenuRuleContext && $prepared->userId === (int)($user['id'] ?? 0)
        && $prepared->role === (string)($user['role'] ?? '')) {
        return $prepared;
    }
    return menuRuleContext($db, $user);
}
