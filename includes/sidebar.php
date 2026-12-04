<?php
/**
 * LPPAI Corner - Sidebar
 */
$currentPage = basename($_SERVER['PHP_SELF']);
$isAdmin = isset($currentUser) && $currentUser['role'] === 'admin';
$isDosen = isset($currentUser) && $currentUser['role'] === 'dosen';

if (!function_exists('menuActive')) {
    function menuActive($page) {
        global $currentPage;
        if ($page === 'pretes-peserta.php' && $currentPage === 'pretes-peserta-export.php') {
            return 'active';
        }
        if ($page === 'pretes-rpl-peserta.php' && $currentPage === 'pretes-rpl-peserta-export.php') {
            return 'active';
        }
        return $currentPage === $page ? 'active' : '';
    }
}

if (!function_exists('isNavGroupActive')) {
    function isNavGroupActive($pages = [], $extraCondition = false) {
        global $currentPage;
        if ($extraCondition) {
            return true;
        }
        return in_array($currentPage, $pages, true);
    }
}

// Aturan tampil/sembunyi menu per role & kondisi: includes/menu-rules.php.
// Halaman yang sudah menyiapkan $menuRuleContext (mis. beranda) memakai konteks yang sama.
require_once __DIR__ . '/menu-rules.php';
$menuDb = null;
if (function_exists('getDBConnection')) {
    try {
        $menuDb = getDBConnection();
    } catch (Throwable $e) {
        $menuDb = null;
    }
}
$menuCtx = menuRuleContextFor($menuDb, $currentUser ?? null, $menuRuleContext ?? null);
$menuShow = static fn(string $key): bool => menuRuleVisible($key, $menuCtx);
// Jumlah entri yang tampil; daftar bersarang (submenu) dihitung satu entri bila ada isinya.
$menuCountShown = static function (array $entries) use ($menuShow): int {
    $count = 0;
    foreach ($entries as $entry) {
        if (is_array($entry)) {
            foreach ($entry as $key) {
                if ($menuShow($key)) { $count++; break; }
            }
        } elseif ($menuShow($entry)) {
            $count++;
        }
    }
    return $count;
};
?>
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="app-logo">
            <img src="<?= BASE_URL ?>/assets/logo.svg" alt="<?= APP_NAME ?> logo">
        </div>
        <h2><?= APP_NAME ?></h2>
        <small>Lembaga Pengembangan Pendidikan Agama Islam</small>
    </div>
    <div class="sidebar-search" role="search" aria-label="Pencarian menu">
        <label for="sidebar-menu-search">Cari menu</label>
        <div class="sidebar-search-field">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
            <input id="sidebar-menu-search" type="search" placeholder="Ketik nama menu…" autocomplete="off" aria-controls="sidebar-navigation" aria-describedby="sidebar-search-status">
            <button id="sidebar-search-clear" type="button" aria-label="Hapus pencarian menu" hidden>×</button>
        </div>
        <p id="sidebar-search-status" role="status" aria-live="polite" hidden></p>
    </div>
    <nav class="sidebar-menu" id="sidebar-navigation" aria-label="Menu utama">
        <?php if ($isAdmin): ?>
            <!-- ADMIN MENU -->
            <div class="menu-label">Menu Utama</div>
            <?php if ($menuShow('admin.sidebar.dashboard')): ?>
            <a href="<?= BASE_URL ?>/admin/dashboard.php" class="page-nav <?= menuActive('dashboard.php') ?>">
                <span class="icon">📊</span>
                <span class="nav-text">Dashboard Admin</span>
            </a>
            <?php endif; ?>

            <!-- MANAJEMEN PRETES -->
            <?php
            $pretesPages = [
                'pretes-pengaturan-tutor.php',
                'pretes-dosen.php',
                'pretes-jadwal.php',
                'pretes-peserta.php',
                'pretes-peserta-export.php',
                'pretes-nilai.php',
                'pretes-rekap-nilai.php',
                'pretes-tugas.php'
            ];
            $isCbtRegulerActive = isset($_GET['cbt_bank']) && (($_GET['program'] ?? '') !== 'rpl');
            $isPretesGroupActive = isNavGroupActive($pretesPages, $isCbtRegulerActive);
            ?>
            <?php $menuGroupPretes = $menuCountShown(['admin.sidebar.pretes_pengaturan_tutor', 'admin.sidebar.pretes_dosen', 'admin.sidebar.pretes_jadwal', 'admin.sidebar.pretes_peserta', 'admin.sidebar.pretes_nilai', 'admin.sidebar.pretes_tugas', 'admin.sidebar.pretes_cbt', 'admin.sidebar.pretes_rekap_nilai']); ?>
            <?php if ($menuGroupPretes > 0): ?>
            <div class="nav-group <?= $isPretesGroupActive ? 'open' : '' ?>" data-group="admin-pretes">
                <button type="button" class="nav-group-toggle <?= $isPretesGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isPretesGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">🧑‍🏫</span>
                    <span class="nav-text">Pretes Reguler</span>
                    <span class="nav-badge"><?= $menuGroupPretes ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.pretes_pengaturan_tutor')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-pengaturan-tutor.php" class="page-nav <?= menuActive('pretes-pengaturan-tutor.php') ?>">
                        <span class="icon">🧑‍🏫</span> Pengaturan Tutor
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_dosen')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-dosen.php" class="page-nav <?= menuActive('pretes-dosen.php') ?>">
                        <span class="icon">👨‍🏫</span> Penguji & Kuota Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_jadwal')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-jadwal.php" class="page-nav <?= menuActive('pretes-jadwal.php') ?>">
                        <span class="icon">📅</span> Kelola Jadwal Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_peserta')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-peserta.php" class="page-nav <?= menuActive('pretes-peserta.php') ?>">
                        <span class="icon">👥</span> Data Peserta Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-nilai.php" class="<?= menuActive('pretes-nilai.php') ?>" data-no-spa>
                        <span class="icon">📚</span> Nilai Rinci & Absensi Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_tugas')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-tugas.php" class="page-nav <?= menuActive('pretes-tugas.php') ?>">
                        <span class="icon">📋</span> Kelola Tugas Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_cbt')): ?>
                    <a href="<?= BASE_URL ?>/pretes-ujian.php?cbt_bank=1" class="<?= $isCbtRegulerActive ? 'active' : '' ?>" data-no-spa>
                        <span class="icon">🧩</span> Bank Soal & Hasil CBT
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rekap_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rekap-nilai.php" class="page-nav <?= menuActive('pretes-rekap-nilai.php') ?>">
                        <span class="icon">🎓</span> Rekapitulasi Nilai Pretes
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- MANAJEMEN PRETES RPL -->
            <?php
            $pretesRplPages = [
                'pretes-rpl-pengaturan-tutor.php',
                'pretes-rpl-dosen.php',
                'pretes-rpl-jadwal.php',
                'pretes-rpl-peserta.php',
                'pretes-rpl-peserta-export.php',
                'pretes-rpl-nilai.php',
                'pretes-rpl-rekap-nilai.php',
                'pretes-rpl-tugas.php',
                'pretes-rpl-bank-soal.php'
            ];
            $isCbtRplActive = isset($_GET['cbt_bank']) && (($_GET['program'] ?? '') === 'rpl');
            $isPretesRplGroupActive = isNavGroupActive($pretesRplPages, $isCbtRplActive);
            ?>
            <?php $menuGroupPretesRpl = $menuCountShown(['admin.sidebar.pretes_rpl_pengaturan_tutor', 'admin.sidebar.pretes_rpl_dosen', 'admin.sidebar.pretes_rpl_jadwal', 'admin.sidebar.pretes_rpl_peserta', 'admin.sidebar.pretes_rpl_nilai', 'admin.sidebar.pretes_rpl_tugas', 'admin.sidebar.pretes_rpl_cbt', 'admin.sidebar.pretes_rpl_rekap_nilai']); ?>
            <?php if ($menuGroupPretesRpl > 0): ?>
            <div class="nav-group <?= $isPretesRplGroupActive ? 'open' : '' ?>" data-group="admin-pretes-rpl">
                <button type="button" class="nav-group-toggle <?= $isPretesRplGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isPretesRplGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">🧑‍🏫</span>
                    <span class="nav-text">Pretes RPL</span>
                    <span class="nav-badge"><?= $menuGroupPretesRpl ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_pengaturan_tutor')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-pengaturan-tutor.php" class="page-nav <?= menuActive('pretes-rpl-pengaturan-tutor.php') ?>">
                        <span class="icon">🧑‍🏫</span> Pengaturan Tutor
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_dosen')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-dosen.php" class="page-nav <?= menuActive('pretes-rpl-dosen.php') ?>">
                        <span class="icon">👨‍🏫</span> Penguji & Kuota Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_jadwal')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-jadwal.php" class="page-nav <?= menuActive('pretes-rpl-jadwal.php') ?>">
                        <span class="icon">📅</span> Kelola Jadwal Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_peserta')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-peserta.php" class="page-nav <?= menuActive('pretes-rpl-peserta.php') ?>">
                        <span class="icon">👥</span> Data Peserta Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-nilai.php" class="<?= menuActive('pretes-rpl-nilai.php') ?>" data-no-spa>
                        <span class="icon">📚</span> Nilai Rinci & Absensi Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_tugas')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-tugas.php" class="page-nav <?= menuActive('pretes-rpl-tugas.php') ?>">
                        <span class="icon">📋</span> Kelola Tugas Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_cbt')): ?>
                    <a href="<?= BASE_URL ?>/pretes-ujian.php?cbt_bank=1&program=rpl" class="<?= $isCbtRplActive ? 'active' : '' ?>" data-no-spa>
                        <span class="icon">🧩</span> Bank Soal & Hasil CBT
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pretes_rpl_rekap_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/pretes-rpl-rekap-nilai.php" class="page-nav <?= menuActive('pretes-rpl-rekap-nilai.php') ?>">
                        <span class="icon">🎓</span> Rekapitulasi Nilai Pretes
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- MANAJEMEN TUTORIAL -->
            <?php
            $tutorialPages = [
                'tutorial-kelas.php',
                'tutorial-pendaftaran-kolektif.php',
                'tutorial-data-pendaftar.php',
                'tutorial-pengaturan-generate.php',
                'tutorial-hasil-plotting.php',
                'tutorial-rekap-absensi.php',
                'tutorial-cbt.php',
                'tutorial-cbt-review.php',
                'rekap-nilai.php'
            ];
            $isTutorialGroupActive = isNavGroupActive($tutorialPages);
            $isTutorialSubmenuActive = in_array($currentPage, [
                'tutorial-pendaftaran-kolektif.php',
                'tutorial-data-pendaftar.php',
                'tutorial-pengaturan-generate.php',
                'tutorial-hasil-plotting.php'
            ], true);
            ?>
            <?php $menuGroupTutorial = $menuCountShown(['admin.sidebar.tutorial_kelas', ['admin.sidebar.tutorial_pendaftaran_kolektif', 'admin.sidebar.tutorial_data_pendaftar', 'admin.sidebar.tutorial_pengaturan_generate', 'admin.sidebar.tutorial_hasil_plotting'], 'admin.sidebar.tutorial_rekap_absensi', 'admin.sidebar.tutorial_cbt', 'admin.sidebar.tutorial_rekap_nilai']); ?>
            <?php if ($menuGroupTutorial > 0): ?>
            <div class="nav-group <?= $isTutorialGroupActive ? 'open' : '' ?>" data-group="admin-tutorial">
                <button type="button" class="nav-group-toggle <?= $isTutorialGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isTutorialGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">🏫</span>
                    <span class="nav-text">Tutorial Reguler</span>
                    <span class="nav-badge"><?= $menuGroupTutorial ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.tutorial_kelas')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-kelas.php" class="page-nav <?= menuActive('tutorial-kelas.php') ?>">
                        <span class="icon">🏫</span> Kelola Kelas Tutorial
                    </a>
                    <?php endif; ?>
                    <?php if ($menuCountShown([['admin.sidebar.tutorial_pendaftaran_kolektif', 'admin.sidebar.tutorial_data_pendaftar', 'admin.sidebar.tutorial_pengaturan_generate', 'admin.sidebar.tutorial_hasil_plotting']]) > 0): ?>
                    <div class="menu-item has-submenu">
                        <a href="#" class="page-nav submenu-toggle <?= $isTutorialSubmenuActive ? 'active' : '' ?>">
                            <span class="icon">📋</span> Data Peserta Tutorial
                            <span class="arrow" style="float: right; font-size: 10px; margin-top: 4px; transition: transform 0.2s;<?= $isTutorialSubmenuActive ? ' transform: rotate(180deg);' : '' ?>">▼</span>
                        </a>
                        <div class="submenu" style="display: <?= $isTutorialSubmenuActive ? 'block' : 'none' ?>;">
                            <?php if ($menuShow('admin.sidebar.tutorial_pendaftaran_kolektif')): ?>
                            <a href="<?= BASE_URL ?>/admin/tutorial-pendaftaran-kolektif.php" class="page-nav <?= menuActive('tutorial-pendaftaran-kolektif.php') ?>">
                                Pendaftaran Kolektif
                            </a>
                            <?php endif; ?>
                            <?php if ($menuShow('admin.sidebar.tutorial_data_pendaftar')): ?>
                            <a href="<?= BASE_URL ?>/admin/tutorial-data-pendaftar.php" class="page-nav <?= menuActive('tutorial-data-pendaftar.php') ?>">
                                Data Pendaftar
                            </a>
                            <?php endif; ?>
                            <?php if ($menuShow('admin.sidebar.tutorial_pengaturan_generate')): ?>
                            <a href="<?= BASE_URL ?>/admin/tutorial-pengaturan-generate.php" class="page-nav <?= menuActive('tutorial-pengaturan-generate.php') ?>">
                                Pengaturan & Generate
                            </a>
                            <?php endif; ?>
                            <?php if ($menuShow('admin.sidebar.tutorial_hasil_plotting')): ?>
                            <a href="<?= BASE_URL ?>/admin/tutorial-hasil-plotting.php" class="page-nav <?= menuActive('tutorial-hasil-plotting.php') ?>">
                                Hasil Plotting & Jadwal
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rekap_absensi')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rekap-absensi.php" class="page-nav <?= menuActive('tutorial-rekap-absensi.php') ?>">
                        <span class="icon">📊</span> Rekap Kehadiran
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_cbt')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-cbt.php" class="page-nav <?= menuActive('tutorial-cbt.php') ?>">
                        <span class="icon">🧩</span> Ujian Tulis Tutorial (CBT)
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rekap_nilai')): ?>
                    <a href="<?= BASE_URL ?>/rekap-nilai.php" class="page-nav <?= menuActive('rekap-nilai.php') ?>">
                        <span class="icon">🎓</span> Rekapitulasi Nilai
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

                        <!-- TUTORIAL RPL ONLINE -->
            <?php
            $tutorialRplPages = [
                'tutorial-rpl-periode.php',
                'tutorial-rpl-pendaftaran.php',
                'tutorial-rpl-pengaturan-generate.php',
                'tutorial-rpl-kelas.php',
                'tutorial-rpl-tugas.php',
                'tutorial-rpl-presensi.php',
                'tutorial-rpl-cbt.php',
                'tutorial-rpl-cbt-review.php',
                'tutorial-rpl-nilai.php'
            ];
            $isTutorialRplGroupActive = isNavGroupActive($tutorialRplPages);
            ?>
            <?php $menuGroupTutorialRpl = $menuCountShown(['admin.sidebar.tutorial_rpl_periode', 'admin.sidebar.tutorial_rpl_pendaftaran', 'admin.sidebar.tutorial_rpl_pengaturan_generate', 'admin.sidebar.tutorial_rpl_kelas', 'admin.sidebar.tutorial_rpl_tugas', 'admin.sidebar.tutorial_rpl_presensi', 'admin.sidebar.tutorial_rpl_cbt', 'admin.sidebar.tutorial_rpl_nilai']); ?>
            <?php if ($menuGroupTutorialRpl > 0): ?>
            <div class="nav-group <?= $isTutorialRplGroupActive ? 'open' : '' ?>" data-group="admin-tutorial-rpl">
                <button type="button" class="nav-group-toggle <?= $isTutorialRplGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isTutorialRplGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">🌐</span>
                    <span class="nav-text">Tutorial RPL</span>
                    <span class="nav-badge"><?= $menuGroupTutorialRpl ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_periode')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-periode.php" class="page-nav <?= menuActive('tutorial-rpl-periode.php') ?>">
                        <span class="icon">📅</span> Periode Pendaftaran RPL
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_pendaftaran')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-pendaftaran.php" class="page-nav <?= menuActive('tutorial-rpl-pendaftaran.php') ?>">
                        <span class="icon">📝</span> Data Pendaftar Tutorial RPL
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_pengaturan_generate')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-pengaturan-generate.php" class="page-nav <?= menuActive('tutorial-rpl-pengaturan-generate.php') ?>">
                        <span class="icon">⚡</span> Pengaturan &amp; Generate RPL
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_kelas')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-kelas.php" class="page-nav <?= menuActive('tutorial-rpl-kelas.php') ?>">
                        <span class="icon">🏫</span> Kelola Kelompok &amp; Tutor
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_tugas')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-tugas.php" class="page-nav <?= menuActive('tutorial-rpl-tugas.php') ?>">
                        <span class="icon">📋</span> Kelola Tugas Tutorial RPL
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_presensi')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-presensi.php" class="page-nav <?= menuActive('tutorial-rpl-presensi.php') ?>">
                        <span class="icon">✅</span> Verifikasi Tugas & Presensi
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_cbt')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-cbt.php" class="page-nav <?= menuActive('tutorial-rpl-cbt.php') ?>">
                        <span class="icon">🧩</span> Ujian Tulis Tutorial (CBT)
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.tutorial_rpl_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/tutorial-rpl-nilai.php" class="page-nav <?= menuActive('tutorial-rpl-nilai.php') ?>">
                        <span class="icon">🎓</span> Rekapitulasi Nilai RPL
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- MANAJEMEN SERTIFIKAT -->
            <?php
            $sertifikatPages = ['kelola-nilai.php', 'pengambilan-sertifikat.php'];
            $isSertifikatGroupActive = isNavGroupActive($sertifikatPages);
            ?>
            <?php $menuGroupSertifikat = $menuCountShown(['admin.sidebar.kelola_nilai', 'admin.sidebar.pengambilan_sertifikat']); ?>
            <?php if ($menuGroupSertifikat > 0): ?>
            <div class="nav-group <?= $isSertifikatGroupActive ? 'open' : '' ?>" data-group="admin-sertifikat">
                <button type="button" class="nav-group-toggle <?= $isSertifikatGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isSertifikatGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">🎓</span>
                    <span class="nav-text">Manajemen Sertifikat</span>
                    <span class="nav-badge"><?= $menuGroupSertifikat ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.kelola_nilai')): ?>
                    <a href="<?= BASE_URL ?>/admin/kelola-nilai.php" class="page-nav <?= menuActive('kelola-nilai.php') ?>">
                        <span class="icon">📊</span> Kelola Nilai (Lama)
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.pengambilan_sertifikat')): ?>
                    <a href="<?= BASE_URL ?>/admin/pengambilan-sertifikat.php" class="page-nav <?= menuActive('pengambilan-sertifikat.php') ?>">
                        <span class="icon">🎓</span> Pengambilan Sertifikat
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- KEUANGAN -->
            <?php
            $isKeuanganGroupActive = ($currentPage === 'keuangan.php');
            ?>
            <?php $menuGroupKeuangan = $menuCountShown(['admin.sidebar.keuangan_rencana', 'admin.sidebar.keuangan_transaksi', 'admin.sidebar.keuangan_laporan']); ?>
            <?php if ($menuGroupKeuangan > 0): ?>
            <div class="nav-group <?= $isKeuanganGroupActive ? 'open' : '' ?>" data-group="admin-keuangan">
                <button type="button" class="nav-group-toggle <?= $isKeuanganGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isKeuanganGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">💰</span>
                    <span class="nav-text">Keuangan</span>
                    <span class="nav-badge"><?= $menuGroupKeuangan ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.keuangan_rencana')): ?>
                    <a href="<?= BASE_URL ?>/admin/keuangan.php?view=rencana-anggaran" class="page-nav <?= (isset($_GET['view']) && $_GET['view'] === 'rencana-anggaran') ? 'active' : '' ?>">
                        <span class="icon">📑</span> Rencana Anggaran
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.keuangan_transaksi')): ?>
                    <a href="<?= BASE_URL ?>/admin/keuangan.php?view=transaksi" class="page-nav <?= (isset($_GET['view']) && $_GET['view'] === 'transaksi') ? 'active' : '' ?>">
                        <span class="icon">💳</span> Transaksi (In/Out)
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.keuangan_laporan')): ?>
                    <a href="<?= BASE_URL ?>/admin/keuangan.php?view=laporan" class="page-nav <?= (isset($_GET['view']) && $_GET['view'] === 'laporan') ? 'active' : '' ?>">
                        <span class="icon">📈</span> Laporan
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- PENGGUNA & RUANGAN -->
            <?php
            $penggunaPages = ['users.php', 'ruangan.php', 'absensi-alkhidmah.php', 'rekap-alkhidmah.php'];
            $isPenggunaGroupActive = isNavGroupActive($penggunaPages);
            ?>
            <?php $menuGroupPengguna = $menuCountShown(['admin.sidebar.users', 'admin.sidebar.ruangan', 'admin.sidebar.absensi_alkhidmah', 'admin.sidebar.rekap_alkhidmah']); ?>
            <?php if ($menuGroupPengguna > 0): ?>
            <div class="nav-group <?= $isPenggunaGroupActive ? 'open' : '' ?>" data-group="admin-pengguna">
                <button type="button" class="nav-group-toggle <?= $isPenggunaGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isPenggunaGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">👥</span>
                    <span class="nav-text">Pengguna & Fasilitas</span>
                    <span class="nav-badge"><?= $menuGroupPengguna ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.users')): ?>
                    <a href="<?= BASE_URL ?>/admin/users.php" class="page-nav <?= menuActive('users.php') ?>">
                        <span class="icon">👥</span> Kelola Pengguna
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.ruangan')): ?>
                    <a href="<?= BASE_URL ?>/admin/ruangan.php" class="page-nav <?= menuActive('ruangan.php') ?>">
                        <span class="icon">🏢</span> Kelola Ruangan
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.absensi_alkhidmah')): ?>
                    <a href="<?= BASE_URL ?>/admin/absensi-alkhidmah.php" class="page-nav <?= menuActive('absensi-alkhidmah.php') ?>">
                        <span class="icon">📅</span> Absensi Al Khidmah
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.rekap_alkhidmah')): ?>
                    <a href="<?= BASE_URL ?>/admin/rekap-alkhidmah.php" class="page-nav <?= menuActive('rekap-alkhidmah.php') ?>">
                        <span class="icon">📊</span> Rekap Kehadiran Al Khidmah
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- ADMINISTRASI & SURAT -->
            <?php
            $adminPages = ['inventaris-surat.php', 'jaminan.php'];
            $isAdminGroupActive = isNavGroupActive($adminPages);
            ?>
            <?php $menuGroupAdministrasi = $menuCountShown(['admin.sidebar.inventaris_surat', 'admin.sidebar.jaminan']); ?>
            <?php if ($menuGroupAdministrasi > 0): ?>
            <div class="nav-group <?= $isAdminGroupActive ? 'open' : '' ?>" data-group="admin-administrasi">
                <button type="button" class="nav-group-toggle <?= $isAdminGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isAdminGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">📑</span>
                    <span class="nav-text">Administrasi & Layanan</span>
                    <span class="nav-badge"><?= $menuGroupAdministrasi ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.inventaris_surat')): ?>
                    <a href="<?= BASE_URL ?>/admin/inventaris-surat.php" class="page-nav <?= menuActive('inventaris-surat.php') ?>">
                        <span class="icon">📑</span> Inventaris Surat
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.jaminan')): ?>
                    <a href="<?= BASE_URL ?>/admin/jaminan.php" class="page-nav <?= menuActive('jaminan.php') ?>">
                        <span class="icon">💳</span> Jaminan Mahasiswa
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- SISTEM & PENGUMUMAN -->
            <?php
            $sistemPages = ['pengumuman.php', 'log-aktivitas.php', 'backup-restore.php', 'manajemen-menu.php'];
            $isSistemGroupActive = isNavGroupActive($sistemPages);
            ?>
            <?php $menuGroupSistem = $menuCountShown(['admin.sidebar.pengumuman', 'admin.sidebar.log_aktivitas', 'admin.sidebar.backup_restore', 'admin.sidebar.manajemen_menu']); ?>
            <?php if ($menuGroupSistem > 0): ?>
            <div class="nav-group <?= $isSistemGroupActive ? 'open' : '' ?>" data-group="admin-sistem">
                <button type="button" class="nav-group-toggle <?= $isSistemGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isSistemGroupActive ? 'true' : 'false' ?>">
                    <span class="icon">⚙️</span>
                    <span class="nav-text">Sistem & Pengumuman</span>
                    <span class="nav-badge"><?= $menuGroupSistem ?></span>
                    <span class="chevron">▾</span>
                </button>
                <div class="nav-group-content">
                    <?php if ($menuShow('admin.sidebar.pengumuman')): ?>
                    <a href="<?= BASE_URL ?>/admin/pengumuman.php" class="page-nav <?= menuActive('pengumuman.php') ?>">
                        <span class="icon">📢</span> Kelola Pengumuman
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.log_aktivitas')): ?>
                    <a href="<?= BASE_URL ?>/admin/log-aktivitas.php" class="page-nav <?= menuActive('log-aktivitas.php') ?>">
                        <span class="icon">📜</span> Log Aktivitas
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.backup_restore')): ?>
                    <a href="<?= BASE_URL ?>/admin/backup-restore.php" class="page-nav <?= menuActive('backup-restore.php') ?>">
                        <span class="icon">💾</span> Backup & Restore
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('admin.sidebar.manajemen_menu')): ?>
                    <a href="<?= BASE_URL ?>/admin/manajemen-menu.php" class="page-nav <?= menuActive('manajemen-menu.php') ?>">
                        <span class="icon">🧭</span> Manajemen Menu
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php elseif ($isDosen): ?>
            <!-- DOSEN MENU -->
            <?php if ($menuShow('dosen.sidebar.dashboard')): ?>
            <div class="menu-label">Dashboard</div>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.dashboard')): ?>
            <a href="<?= BASE_URL ?>/dosen/dashboard.php" class="page-nav <?= menuActive('dashboard.php') ?>">
                <span class="icon">🏠</span>
                <span class="nav-text">Dashboard Dosen</span>
            </a>
            <?php endif; ?>

            <?php if ($menuCountShown(['dosen.sidebar.pretes', 'dosen.sidebar.pretes_rekap', 'dosen.sidebar.kelas', 'dosen.sidebar.diktat', 'dosen.sidebar.rekap_nilai', 'dosen.sidebar.tutorial_rpl']) > 0): ?>
            <div class="menu-label">Akademik</div>
            <?php endif; ?>
            <?php // Menu pretes: dosen terjadwal sebagai penguji (dicocokkan lewat NIM). Lihat includes/pretes-examiner.php. ?>
            <?php if ($menuShow('dosen.sidebar.pretes')): ?>
            <a href="<?= BASE_URL ?>/dosen/pretes.php" class="<?= menuActive('pretes.php') ?>" data-no-spa>
                <span class="icon">📝</span>
                <span class="nav-text">Penilaian & Absensi Pretes</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.pretes_rekap')): ?>
            <a href="<?= BASE_URL ?>/dosen/pretes-rekap-nilai.php" class="page-nav <?= menuActive('pretes-rekap-nilai.php') ?>">
                <span class="icon">🎓</span>
                <span class="nav-text">Rekapitulasi Nilai Pretes</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.kelas')): ?>
            <a href="<?= BASE_URL ?>/dosen/kelas.php" class="page-nav <?= menuActive('kelas.php') ?>">
                <span class="icon">🏫</span>
                <span class="nav-text">Kelas Anda</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.diktat')): ?>
            <a href="<?= BASE_URL ?>/dosen/diktat.php" class="page-nav <?= menuActive('diktat.php') ?>">
                <span class="icon">📖</span>
                <span class="nav-text">Diktat Tutorial</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.rekap_nilai')): ?>
            <a href="<?= BASE_URL ?>/rekap-nilai.php" class="page-nav <?= menuActive('rekap-nilai.php') ?>">
                <span class="icon">🎓</span>
                <span class="nav-text">Rekapitulasi Nilai</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('dosen.sidebar.tutorial_rpl')): ?>
            <a href="<?= BASE_URL ?>/dosen/tutorial-rpl.php" class="page-nav <?= menuActive('tutorial-rpl.php') ?>">
                <span class="icon">🌐</span>
                <span class="nav-text">Tutorial RPL</span>
            </a>
            <?php endif; ?>
<?php else: ?>
            <?php
            // Kondisi mahasiswa (tahap pretes, tahap tutorial, RPL, absensi) didefinisikan di
            // includes/menu-rules.php: menu_pretes_tampil, sedang_pretes, menu_tutorial_tampil.
            $menuAnyShown = static function (array $keys) use ($menuShow): bool {
                foreach ($keys as $key) {
                    if ($menuShow($key)) return true;
                }
                return false;
            };
            $showPretesGroup = $menuAnyShown(['mhs.sidebar.pretes_daftar', 'mhs.sidebar.pretes_peserta', 'mhs.sidebar.pretes_hasil', 'mhs.sidebar.pretes_sertifikat']);
            $showRplGroup = $menuAnyShown(['mhs.sidebar.rpl_info', 'mhs.sidebar.rpl_daftar']);
            $showTutorialGroup = $menuAnyShown(['mhs.sidebar.tutorial_pendaftaran', 'mhs.sidebar.tutorial_info', 'mhs.sidebar.tutorial_rincian_nilai', 'mhs.sidebar.tutorial_kelulusan', 'mhs.sidebar.tutorial_sertifikat']);
            $showAbsensiGroup = $menuAnyShown(['mhs.sidebar.absensi_pretes', 'mhs.sidebar.absensi_tutorial', 'mhs.sidebar.absensi_alkhidmah']);
            ?>
            <!-- MAHASISWA MENU -->
            <?php if ($menuShow('mhs.sidebar.dashboard')): ?>
            <div class="menu-label">Dashboard</div>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.dashboard')): ?>
            <a href="<?= BASE_URL ?>/dashboard.php" class="page-nav <?= menuActive('dashboard.php') ?>">
                <span class="icon">🏠</span>
                <span class="nav-text">Dashboard</span>
            </a>
            <?php endif; ?>

            <?php if ($showPretesGroup): ?>
            <div class="menu-label">Pretes</div>
            <?php if ($menuShow('mhs.sidebar.pretes_daftar')): ?>
            <a href="<?= BASE_URL ?>/pretes-daftar.php" class="page-nav <?= menuActive('pretes-daftar.php') ?>">
                <span class="icon">✍️</span>
                <span class="nav-text">Daftar Pretes</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.pretes_peserta')): ?>
            <a href="<?= BASE_URL ?>/pretes-peserta.php" class="page-nav <?= menuActive('pretes-peserta.php') ?>">
                <span class="icon">📋</span>
                <span class="nav-text">Peserta & Jadwal Pretes</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.pretes_hasil')): ?>
            <a href="<?= BASE_URL ?>/pretes-hasil.php" class="page-nav <?= menuActive('pretes-hasil.php') ?>">
                <span class="icon">📊</span>
                <span class="nav-text">Hasil Pretes</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.pretes_sertifikat')): ?>
            <a href="<?= BASE_URL ?>/ambil-sertifikat.php" class="page-nav <?= menuActive('ambil-sertifikat.php') ?>">
                <span class="icon">📷</span>
                <span class="nav-text">Scan Pengambilan Sertifikat</span>
            </a>
            <?php endif; ?>
            <?php endif; ?>

            <?php if ($showRplGroup): ?>
            <div class="menu-label">Tutorial RPL</div>
            <?php if ($menuShow('mhs.sidebar.rpl_info')): ?>
            <a href="<?= BASE_URL ?>/tutorial-rpl.php" class="page-nav <?= menuActive('tutorial-rpl.php') ?>">
                <span class="icon">🌐</span><span class="nav-text">Info &amp; Kelas RPL</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.rpl_daftar')): ?>
            <a href="<?= BASE_URL ?>/tutorial-rpl-daftar.php" class="page-nav <?= menuActive('tutorial-rpl-daftar.php') ?>">
                <span class="icon">📝</span><span class="nav-text">Daftar Tutorial RPL</span>
            </a>
            <?php endif; ?>
            <?php endif; ?>
            <?php if ($showTutorialGroup): ?>
            <div class="menu-label">Tutorial</div>
            <?php if ($menuShow('mhs.sidebar.tutorial_pendaftaran')): ?>
            <a href="<?= BASE_URL ?>/tutorial-pendaftaran.php" class="page-nav <?= menuActive('tutorial-pendaftaran.php') ?>">
                <span class="icon">📝</span>
                <span class="nav-text">Pendaftaran Tutorial</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.tutorial_info')): ?>
            <a href="<?= BASE_URL ?>/tutorial-info.php" class="page-nav <?= menuActive('tutorial-info.php') ?>">
                <span class="icon">📘</span>
                <span class="nav-text">Info Tutorial</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.tutorial_rincian_nilai')): ?>
            <a href="<?= BASE_URL ?>/rekap-nilai.php" class="page-nav <?= menuActive('rekap-nilai.php') ?>">
                <span class="icon">📋</span>
                <span class="nav-text">Rincian Nilai</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.tutorial_kelulusan')): ?>
            <a href="<?= BASE_URL ?>/tutorial-pengumuman.php" class="page-nav <?= menuActive('tutorial-pengumuman.php') ?>">
                <span class="icon">🎉</span>
                <span class="nav-text">Kelulusan Tutorial</span>
            </a>
            <?php endif; ?>
            <?php if ($menuShow('mhs.sidebar.tutorial_sertifikat')): ?>
            <a href="<?= BASE_URL ?>/ambil-sertifikat.php" class="page-nav <?= menuActive('ambil-sertifikat.php') ?>">
                <span class="icon">📷</span>
                <span class="nav-text">Scan Pengambilan Sertifikat</span>
            </a>
            <?php endif; ?>
            <?php endif; ?>

            <?php if ($showAbsensiGroup): ?>
            <div class="menu-label">Absensi</div>
            <div class="menu-item has-submenu">
                <a href="#" class="page-nav submenu-toggle <?= in_array($currentPage, ['absensi-pretes.php', 'absensi-tutorial.php', 'absensi-alkhidmah.php']) ? 'active' : '' ?>">
                    <span class="icon">📅</span> Absensi
                    <span class="arrow" style="float: right; font-size: 10px; margin-top: 4px; transition: transform 0.2s;">▼</span>
                </a>
                <div class="submenu" style="display: <?= in_array($currentPage, ['absensi-pretes.php', 'absensi-tutorial.php', 'absensi-alkhidmah.php']) ? 'block' : 'none' ?>;">
                    <?php if ($menuShow('mhs.sidebar.absensi_pretes')): ?>
                    <a href="<?= BASE_URL ?>/absensi-pretes.php" class="page-nav <?= menuActive('absensi-pretes.php') ?>">
                        Absensi Pretes
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('mhs.sidebar.absensi_tutorial')): ?>
                    <a href="<?= BASE_URL ?>/absensi-tutorial.php" class="page-nav <?= menuActive('absensi-tutorial.php') ?>">
                        Absensi Tutorial
                    </a>
                    <?php endif; ?>
                    <?php if ($menuShow('mhs.sidebar.absensi_alkhidmah')): ?>
                    <a href="<?= BASE_URL ?>/absensi-alkhidmah.php" class="page-nav <?= menuActive('absensi-alkhidmah.php') ?>">
                        Absensi al Khidmah
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- INFORMASI & BANTUAN -->
        <?php
        $infoPages = ['about.php', 'privacy-policy.php', 'hapus-akun.php'];
        $isInfoGroupActive = isNavGroupActive($infoPages);
        ?>
        <div class="nav-group <?= $isInfoGroupActive ? 'open' : '' ?>" data-group="menu-informasi" style="margin-top: 8px;">
            <button type="button" class="nav-group-toggle <?= $isInfoGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isInfoGroupActive ? 'true' : 'false' ?>">
                <span class="icon">ℹ️</span>
                <span class="nav-text">Informasi & Bantuan</span>
                <span class="nav-badge">3</span>
                <span class="chevron">▾</span>
            </button>
            <div class="nav-group-content">
                <a href="<?= BASE_URL ?>/about.php" class="page-nav <?= menuActive('about.php') ?>">
                    <span class="icon">ℹ️</span>
                    <span class="nav-text">Tentang Kami</span>
                </a>
                <a href="<?= BASE_URL ?>/privacy-policy.php" class="page-nav <?= menuActive('privacy-policy.php') ?>">
                    <span class="icon">🔒</span>
                    <span class="nav-text">Kebijakan Privasi</span>
                </a>
                <a href="<?= BASE_URL ?>/hapus-akun.php" class="page-nav <?= menuActive('hapus-akun.php') ?>">
                    <span class="icon">🗑️</span>
                    <span class="nav-text">Hapus Akun</span>
                </a>
            </div>
        </div>

        <!-- AKUN PENGGUNA -->
        <?php
        $akunPages = ['profil.php', 'pengaturan.php'];
        $isAkunGroupActive = isNavGroupActive($akunPages);
        ?>
        <div class="nav-group <?= $isAkunGroupActive ? 'open' : '' ?>" data-group="menu-akun">
            <button type="button" class="nav-group-toggle <?= $isAkunGroupActive ? 'has-active' : '' ?>" aria-expanded="<?= $isAkunGroupActive ? 'true' : 'false' ?>">
                <span class="icon">👤</span>
                <span class="nav-text">Akun Saya</span>
                <span class="chevron">▾</span>
            </button>
            <div class="nav-group-content">
                <a href="<?= BASE_URL ?>/profil.php" class="page-nav <?= menuActive('profil.php') ?>">
                    <span class="icon">👤</span>
                    <span class="nav-text">Profil Saya</span>
                </a>
                <a href="<?= BASE_URL ?>/pengaturan.php" class="page-nav <?= menuActive('pengaturan.php') ?>">
                    <span class="icon">⚙️</span>
                    <span class="nav-text">Pengaturan</span>
                </a>
                <a href="<?= BASE_URL ?>/logout.php">
                    <span class="icon">🚪</span>
                    <span class="nav-text">Keluar</span>
                </a>
            </div>
        </div>

        <div style="padding: 10px 14px 16px; text-align: center;">
            <div style="background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 7px 12px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; font-size: 11px; color: rgba(255,255,255,0.55); width: 100%; box-sizing:border-box;">
                <span style="width: 6px; height: 6px; border-radius: 50%; background: #10b981; display: inline-block; box-shadow: 0 0 6px #10b981;"></span>
                <span>LPPAI Core &bull; Online</span>
            </div>
        </div>
    </nav>
</aside>
<script defer src="<?= BASE_URL ?>/assets/js/sidebar-search.js?v=<?= filemtime(__DIR__ . '/../assets/js/sidebar-search.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Nav group accordion toggles
    var groupToggles = document.querySelectorAll('.nav-group-toggle');
    groupToggles.forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            if (this.closest('.sidebar-searching')) return;
            var group = this.closest('.nav-group');
            if (!group) return;
            var isOpen = group.classList.contains('open');

            // Accordion behavior: close sibling groups to maintain compact vertical height
            if (!isOpen) {
                var menuContainer = group.closest('.sidebar-menu');
                if (menuContainer) {
                    menuContainer.querySelectorAll('.nav-group.open').forEach(function(other) {
                        if (other !== group) {
                            other.classList.remove('open');
                            var otherBtn = other.querySelector('.nav-group-toggle');
                            if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
                        }
                    });
                }
                group.classList.add('open');
                this.setAttribute('aria-expanded', 'true');
            } else {
                group.classList.remove('open');
                this.setAttribute('aria-expanded', 'false');
            }

            try {
                var groupId = group.getAttribute('data-group');
                if (groupId) {
                    var saved = JSON.parse(localStorage.getItem('lppai_sidebar_groups') || '{}');
                    saved[groupId] = !isOpen;
                    localStorage.setItem('lppai_sidebar_groups', JSON.stringify(saved));
                }
            } catch (err) {}
        });
    });

    // 2. Submenu toggles (for nested submenus like Tutorial Data Peserta & Student Absensi)
    var subToggles = document.querySelectorAll('.submenu-toggle');
    subToggles.forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            if (this.closest('.sidebar-searching')) return;
            var submenu = this.nextElementSibling;
            if (submenu) {
                var isVisible = submenu.style.display === 'block';
                submenu.style.display = isVisible ? 'none' : 'block';
                var arrow = this.querySelector('.arrow');
                if (arrow) {
                    arrow.style.transform = isVisible ? 'rotate(0deg)' : 'rotate(180deg)';
                }
            }
        });
    });
});
</script>
