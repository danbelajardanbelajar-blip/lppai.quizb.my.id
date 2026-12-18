<?php
/**
 * Susunan (urutan & pengelompokan) menu sidebar per role.
 *
 * - Wadah (container) adalah grup lipat (nav-group) atau bagian berlabel (menu-label).
 * - Isi wadah: tautan (kunci item dari menuRuleItems) atau submenu berisi tautan.
 * - Tampil/sembunyi tiap tautan tetap diatur includes/menu-rules.php; berkas ini hanya
 *   menentukan letak dan urutan, lalu menggambar HTML sidebar.
 */

require_once __DIR__ . '/menu-rules.php';

/**
 * Tampilan setiap tautan sidebar.
 * page = file untuk penanda aktif; activePages = file lain yang juga menandai aktif; active = penanda aktif khusus;
 * groupPages = halaman lain yang membuka grup induknya; activeOpensGroup = false bila
 * penanda aktif khusus tidak ikut membuka grup; noSpa = tautan tanpa kelas page-nav + data-no-spa;
 * html = teks label dalam HTML bila berbeda dari label biasa. Label dan href berasal dari kode,
 * dan ditulis apa adanya seperti markup sidebar sebelumnya ('&' tidak diubah).
 */
function menuLayoutLinks(): array {
    static $links = null;
    if ($links !== null) return $links;
    $isCbt = static fn(bool $rpl) => static fn(): bool => isset($_GET['cbt_bank']) && ((($_GET['program'] ?? '') === 'rpl') === $rpl);
    $view = static fn(string $name) => static fn(): bool => isset($_GET['view']) && $_GET['view'] === $name;
    $links = [
        // ── Admin ──
        'admin.sidebar.dashboard' => ['icon' => '📊', 'href' => '/admin/dashboard.php', 'page' => 'dashboard.php'],
        'admin.sidebar.pretes_pengaturan_tutor' => ['icon' => '🧑‍🏫', 'href' => '/admin/pretes-pengaturan-tutor.php'],
        'admin.sidebar.pretes_dosen' => ['icon' => '👨‍🏫', 'href' => '/admin/pretes-dosen.php'],
        'admin.sidebar.pretes_jadwal' => ['icon' => '📅', 'href' => '/admin/pretes-jadwal.php'],
        'admin.sidebar.pretes_peserta' => ['icon' => '👥', 'href' => '/admin/pretes-peserta.php', 'activePages' => ['pretes-peserta-export.php']],
        'admin.sidebar.pretes_nilai' => ['icon' => '📚', 'href' => '/admin/pretes-nilai.php', 'noSpa' => true],
        'admin.sidebar.pretes_tugas' => ['icon' => '📋', 'href' => '/admin/pretes-tugas.php'],
        'admin.sidebar.pretes_cbt' => ['icon' => '🧩', 'href' => '/pretes-ujian.php?cbt_bank=1', 'active' => $isCbt(false), 'noSpa' => true],
        'admin.sidebar.pretes_rekap_nilai' => ['icon' => '🎓', 'href' => '/admin/pretes-rekap-nilai.php'],
        'admin.sidebar.pretes_rpl_pengaturan_tutor' => ['icon' => '🧑‍🏫', 'href' => '/admin/pretes-rpl-pengaturan-tutor.php'],
        'admin.sidebar.pretes_rpl_dosen' => ['icon' => '👨‍🏫', 'href' => '/admin/pretes-rpl-dosen.php'],
        'admin.sidebar.pretes_rpl_jadwal' => ['icon' => '📅', 'href' => '/admin/pretes-rpl-jadwal.php'],
        'admin.sidebar.pretes_rpl_peserta' => ['icon' => '👥', 'href' => '/admin/pretes-rpl-peserta.php', 'activePages' => ['pretes-rpl-peserta-export.php']],
        'admin.sidebar.pretes_rpl_nilai' => ['icon' => '📚', 'href' => '/admin/pretes-rpl-nilai.php', 'noSpa' => true],
        'admin.sidebar.pretes_rpl_tugas' => ['icon' => '📋', 'href' => '/admin/pretes-rpl-tugas.php'],
        'admin.sidebar.pretes_rpl_cbt' => ['icon' => '🧩', 'href' => '/pretes-ujian.php?cbt_bank=1&program=rpl', 'active' => $isCbt(true), 'noSpa' => true,
            'groupPages' => ['pretes-rpl-bank-soal.php']],
        'admin.sidebar.pretes_rpl_rekap_nilai' => ['icon' => '🎓', 'href' => '/admin/pretes-rpl-rekap-nilai.php'],
        'admin.sidebar.tutorial_kelas' => ['icon' => '🏫', 'href' => '/admin/tutorial-kelas.php'],
        'admin.sidebar.tutorial_pendaftaran_kolektif' => ['icon' => '', 'href' => '/admin/tutorial-pendaftaran-kolektif.php'],
        'admin.sidebar.tutorial_data_pendaftar' => ['icon' => '', 'href' => '/admin/tutorial-data-pendaftar.php'],
        'admin.sidebar.tutorial_pengaturan_generate' => ['icon' => '', 'href' => '/admin/tutorial-pengaturan-generate.php'],
        'admin.sidebar.tutorial_hasil_plotting' => ['icon' => '', 'href' => '/admin/tutorial-hasil-plotting.php'],
        'admin.sidebar.tutorial_rekap_absensi' => ['icon' => '📊', 'href' => '/admin/tutorial-rekap-absensi.php'],
        'admin.sidebar.tutorial_cbt' => ['icon' => '🧩', 'href' => '/admin/tutorial-cbt.php', 'groupPages' => ['tutorial-cbt-review.php']],
        'admin.sidebar.tutorial_rekap_nilai' => ['icon' => '🎓', 'href' => '/rekap-nilai.php'],
        'admin.sidebar.tutorial_rpl_periode' => ['icon' => '📅', 'href' => '/admin/tutorial-rpl-periode.php'],
        'admin.sidebar.tutorial_rpl_pendaftaran' => ['icon' => '📝', 'href' => '/admin/tutorial-rpl-pendaftaran.php'],
        'admin.sidebar.tutorial_rpl_pengaturan_generate' => ['icon' => '⚡', 'href' => '/admin/tutorial-rpl-pengaturan-generate.php', 'html' => 'Pengaturan &amp; Generate RPL'],
        'admin.sidebar.tutorial_rpl_kelas' => ['icon' => '🏫', 'href' => '/admin/tutorial-rpl-kelas.php', 'html' => 'Kelola Kelompok &amp; Tutor'],
        'admin.sidebar.tutorial_rpl_tugas' => ['icon' => '📋', 'href' => '/admin/tutorial-rpl-tugas.php'],
        'admin.sidebar.tutorial_rpl_presensi' => ['icon' => '✅', 'href' => '/admin/tutorial-rpl-presensi.php'],
        'admin.sidebar.tutorial_rpl_cbt' => ['icon' => '🧩', 'href' => '/admin/tutorial-rpl-cbt.php', 'groupPages' => ['tutorial-rpl-cbt-review.php']],
        'admin.sidebar.tutorial_rpl_nilai' => ['icon' => '🎓', 'href' => '/admin/tutorial-rpl-nilai.php'],
        'admin.sidebar.kelola_nilai' => ['icon' => '📊', 'href' => '/admin/kelola-nilai.php'],
        'admin.sidebar.pengambilan_sertifikat' => ['icon' => '🎓', 'href' => '/admin/pengambilan-sertifikat.php'],
        'admin.sidebar.keuangan_rencana' => ['icon' => '📑', 'href' => '/admin/keuangan.php?view=rencana-anggaran', 'active' => $view('rencana-anggaran'),
            'activeOpensGroup' => false, 'groupPages' => ['keuangan.php']],
        'admin.sidebar.keuangan_transaksi' => ['icon' => '💳', 'href' => '/admin/keuangan.php?view=transaksi', 'active' => $view('transaksi'),
            'activeOpensGroup' => false, 'groupPages' => ['keuangan.php']],
        'admin.sidebar.keuangan_bisyarah' => ['icon' => '💵', 'href' => '/admin/keuangan.php?view=bisyarah', 'active' => $view('bisyarah'),
            'activeOpensGroup' => false, 'groupPages' => ['keuangan.php']],
        'admin.sidebar.keuangan_laporan' => ['icon' => '📈', 'href' => '/admin/keuangan.php?view=laporan', 'active' => $view('laporan'),
            'activeOpensGroup' => false, 'groupPages' => ['keuangan.php']],
        'admin.sidebar.users' => ['icon' => '👥', 'href' => '/admin/users.php'],
        'admin.sidebar.ruangan' => ['icon' => '🏢', 'href' => '/admin/ruangan.php'],
        'admin.sidebar.absensi_alkhidmah' => ['icon' => '📅', 'href' => '/admin/absensi-alkhidmah.php'],
        'admin.sidebar.rekap_alkhidmah' => ['icon' => '📊', 'href' => '/admin/rekap-alkhidmah.php'],
        'admin.sidebar.inventaris_surat' => ['icon' => '📑', 'href' => '/admin/inventaris-surat.php'],
        'admin.sidebar.jaminan' => ['icon' => '💳', 'href' => '/admin/jaminan.php'],
        'admin.sidebar.pengumuman' => ['icon' => '📢', 'href' => '/admin/pengumuman.php'],
        'admin.sidebar.log_aktivitas' => ['icon' => '📜', 'href' => '/admin/log-aktivitas.php'],
        'admin.sidebar.backup_restore' => ['icon' => '💾', 'href' => '/admin/backup-restore.php'],
        'admin.sidebar.manajemen_menu' => ['icon' => '🧭', 'href' => '/admin/manajemen-menu.php'],
        // ── Tutor (role dosen) ──
        'dosen.sidebar.dashboard' => ['icon' => '🏠', 'href' => '/dosen/dashboard.php', 'page' => 'dashboard.php'],
        'dosen.sidebar.pretes' => ['icon' => '📝', 'href' => '/dosen/pretes.php', 'noSpa' => true],
        'dosen.sidebar.pretes_rekap' => ['icon' => '🎓', 'href' => '/dosen/pretes-rekap-nilai.php'],
        'dosen.sidebar.kelas' => ['icon' => '🏫', 'href' => '/dosen/kelas.php'],
        'dosen.sidebar.diktat' => ['icon' => '📖', 'href' => '/dosen/diktat.php'],
        'dosen.sidebar.rekap_nilai' => ['icon' => '🎓', 'href' => '/rekap-nilai.php'],
        'dosen.sidebar.tutorial_rpl' => ['icon' => '🌐', 'href' => '/dosen/tutorial-rpl.php'],
        // ── Mahasiswa ──
        'mhs.sidebar.dashboard' => ['icon' => '🏠', 'href' => '/dashboard.php'],
        'mhs.sidebar.pretes_daftar' => ['icon' => '✍️', 'href' => '/pretes-daftar.php'],
        'mhs.sidebar.pretes_peserta' => ['icon' => '📋', 'href' => '/pretes-peserta.php', 'activePages' => ['pretes-peserta-export.php']],
        'mhs.sidebar.pretes_hasil' => ['icon' => '📊', 'href' => '/pretes-hasil.php'],
        'mhs.sidebar.pretes_sertifikat' => ['icon' => '📷', 'href' => '/ambil-sertifikat.php', 'label' => 'Scan Pengambilan Sertifikat'],
        'mhs.sidebar.rpl_info' => ['icon' => '🌐', 'href' => '/tutorial-rpl.php', 'html' => 'Info &amp; Kelas RPL'],
        'mhs.sidebar.rpl_daftar' => ['icon' => '📝', 'href' => '/tutorial-rpl-daftar.php'],
        'mhs.sidebar.tutorial_pendaftaran' => ['icon' => '📝', 'href' => '/tutorial-pendaftaran.php'],
        'mhs.sidebar.tutorial_info' => ['icon' => '📘', 'href' => '/tutorial-info.php'],
        'mhs.sidebar.tutorial_rincian_nilai' => ['icon' => '📋', 'href' => '/rekap-nilai.php'],
        'mhs.sidebar.tutorial_kelulusan' => ['icon' => '🎉', 'href' => '/tutorial-pengumuman.php'],
        'mhs.sidebar.tutorial_sertifikat' => ['icon' => '📷', 'href' => '/ambil-sertifikat.php', 'label' => 'Scan Pengambilan Sertifikat'],
        'mhs.sidebar.absensi_pretes' => ['icon' => '', 'href' => '/absensi-pretes.php'],
        'mhs.sidebar.absensi_tutorial' => ['icon' => '', 'href' => '/absensi-tutorial.php'],
        'mhs.sidebar.absensi_alkhidmah' => ['icon' => '', 'href' => '/absensi-alkhidmah.php'],
    ];
    $items = menuRuleItems();
    foreach ($links as $key => &$link) {
        $link['label'] ??= $items[$key]['label'] ?? $key;
        $link['role'] = $items[$key]['role'] ?? '';
        $link['page'] ??= basename((string)parse_url($link['href'], PHP_URL_PATH));
    }
    unset($link);
    return $links;
}

/** Submenu (tautan bertingkat) per role. */
function menuLayoutSubmenus(): array {
    return [
        'admin.submenu.tutorial_peserta' => ['role' => 'admin', 'label' => 'Data Peserta Tutorial', 'icon' => '📋'],
        'mhs.submenu.absensi' => ['role' => 'mahasiswa', 'label' => 'Absensi', 'icon' => '📅'],
    ];
}

/**
 * Susunan bawaan per role (sama dengan sidebar sebelum susunan dapat diatur).
 * Wadah: key, type (group|section), label, icon (grup), locked (tetap paling atas), children.
 * Anak: kunci tautan (string) atau ['key' => kunci submenu, 'children' => [kunci tautan…]].
 */
function menuLayoutDefault(string $role): array {
    $group = static fn(string $key, string $label, string $icon, array $children) =>
        ['key' => $key, 'type' => 'group', 'label' => $label, 'icon' => $icon, 'children' => $children];
    $section = static fn(string $key, string $label, array $children, bool $locked = false) =>
        ['key' => $key, 'type' => 'section', 'label' => $label, 'icon' => '', 'locked' => $locked, 'children' => $children];
    $prefix = static fn(string $base, array $keys) => array_map(static fn($key) => $base . $key, $keys);

    if ($role === 'admin') {
        $a = static fn(array $keys) => $prefix('admin.sidebar.', $keys);
        return [
            $section('admin-utama', 'Menu Utama', $a(['dashboard']), true),
            $group('admin-pretes', 'Pretes Reguler', '🧑‍🏫', $a(['pretes_pengaturan_tutor', 'pretes_dosen', 'pretes_jadwal', 'pretes_peserta', 'pretes_nilai', 'pretes_tugas', 'pretes_cbt', 'pretes_rekap_nilai'])),
            $group('admin-pretes-rpl', 'Pretes RPL', '🧑‍🏫', $a(['pretes_rpl_pengaturan_tutor', 'pretes_rpl_dosen', 'pretes_rpl_jadwal', 'pretes_rpl_peserta', 'pretes_rpl_nilai', 'pretes_rpl_tugas', 'pretes_rpl_cbt', 'pretes_rpl_rekap_nilai'])),
            $group('admin-tutorial', 'Tutorial Reguler', '🏫', [
                'admin.sidebar.tutorial_kelas',
                ['key' => 'admin.submenu.tutorial_peserta', 'children' => $a(['tutorial_pendaftaran_kolektif', 'tutorial_data_pendaftar', 'tutorial_pengaturan_generate', 'tutorial_hasil_plotting'])],
                'admin.sidebar.tutorial_rekap_absensi', 'admin.sidebar.tutorial_cbt', 'admin.sidebar.tutorial_rekap_nilai',
            ]),
            $group('admin-tutorial-rpl', 'Tutorial RPL', '🌐', $a(['tutorial_rpl_periode', 'tutorial_rpl_pendaftaran', 'tutorial_rpl_pengaturan_generate', 'tutorial_rpl_kelas', 'tutorial_rpl_tugas', 'tutorial_rpl_presensi', 'tutorial_rpl_cbt', 'tutorial_rpl_nilai'])),
            $group('admin-sertifikat', 'Manajemen Sertifikat', '🎓', $a(['kelola_nilai', 'pengambilan_sertifikat'])),
            $group('admin-keuangan', 'Keuangan', '💰', $a(['keuangan_rencana', 'keuangan_transaksi', 'keuangan_bisyarah', 'keuangan_laporan'])),
            $group('admin-pengguna', 'Pengguna & Fasilitas', '👥', $a(['users', 'ruangan', 'absensi_alkhidmah', 'rekap_alkhidmah'])),
            $group('admin-administrasi', 'Administrasi & Layanan', '📑', $a(['inventaris_surat', 'jaminan'])),
            $group('admin-sistem', 'Sistem & Pengumuman', '⚙️', $a(['pengumuman', 'log_aktivitas', 'backup_restore', 'manajemen_menu'])),
        ];
    }
    if ($role === 'dosen') {
        return [
            $section('dosen-dashboard', 'Dashboard', ['dosen.sidebar.dashboard'], true),
            $section('dosen-akademik', 'Akademik', $prefix('dosen.sidebar.', ['pretes', 'pretes_rekap', 'kelas', 'diktat', 'rekap_nilai', 'tutorial_rpl'])),
        ];
    }
    $m = static fn(array $keys) => $prefix('mhs.sidebar.', $keys);
    return [
        $section('mhs-dashboard', 'Dashboard', $m(['dashboard']), true),
        $section('mhs-pretes', 'Pretes', $m(['pretes_daftar', 'pretes_peserta', 'pretes_hasil', 'pretes_sertifikat'])),
        $section('mhs-rpl', 'Tutorial RPL', $m(['rpl_info', 'rpl_daftar'])),
        $section('mhs-tutorial', 'Tutorial', $m(['tutorial_pendaftaran', 'tutorial_info', 'tutorial_rincian_nilai', 'tutorial_kelulusan', 'tutorial_sertifikat'])),
        $section('mhs-absensi', 'Absensi', [['key' => 'mhs.submenu.absensi', 'children' => $m(['absensi_pretes', 'absensi_tutorial', 'absensi_alkhidmah'])]]),
    ];
}

// ── Susunan tersimpan (tabel menu_layouts) ─────────────────────────────────
// Satu baris per role; layout_json = [{"key": wadah, "children": [tautan | {"key": submenu, "children": [tautan…]}]}].
// Tanpa baris = susunan bawaan. Label, ikon, dan jenis wadah selalu diambil dari kode.

function menuLayoutEnsureTable(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS menu_layouts (
        role VARCHAR(20) NOT NULL PRIMARY KEY,
        layout_json TEXT NOT NULL,
        updated_by INT NULL,
        updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
    )");
}

/** Susunan tersimpan mentah untuk role; null bila tidak ada, tabel belum ada, atau gagal dibaca. */
function menuLayoutStored(?PDO $db, string $role) {
    if (!$db) return null;
    try {
        $stmt = $db->prepare('SELECT layout_json FROM menu_layouts WHERE role = ?');
        $stmt->execute([$role]);
        $json = $stmt->fetchColumn();
    } catch (Throwable $error) {
        return null;
    }
    if ($json === false || $json === null) return null;
    $decoded = json_decode((string)$json, true);
    return is_array($decoded) ? $decoded : false;
}

/** Peta bantu susunan bawaan: wadah per kunci, induk bawaan tiap tautan/submenu. */
function menuLayoutDefaultIndex(string $role): array {
    $containers = [];
    $parentOf = [];
    $submenuChildren = [];
    foreach (menuLayoutDefault($role) as $index => $container) {
        $containers[$container['key']] = $container + ['index' => $index];
        foreach ($container['children'] as $child) {
            if (is_array($child)) {
                $parentOf[$child['key']] = $container['key'];
                $submenuChildren[$child['key']] = $child['children'];
                foreach ($child['children'] as $key) $parentOf[$key] = $child['key'];
            } else {
                $parentOf[$child] = $container['key'];
            }
        }
    }
    return ['containers' => $containers, 'parentOf' => $parentOf, 'submenus' => $submenuChildren];
}

/** Bentuk ringkas untuk disimpan: hanya kunci dan anak. */
function menuLayoutCompact(array $layout): array {
    return array_map(static fn(array $container) => [
        'key' => $container['key'],
        'children' => array_map(static fn($child) => is_array($child) ? ['key' => $child['key'], 'children' => array_values($child['children'])] : $child, $container['children']),
    ], $layout);
}

/**
 * Validasi ketat susunan dari formulir: setiap wadah, submenu, dan tautan role ini tepat sekali;
 * submenu hanya di dalam wadah; wadah terkunci tetap paling atas dengan tautan pertamanya di depan.
 * @return string[] pesan galat (kosong = sah)
 */
function menuLayoutValidate(string $role, $layout): array {
    if (!is_array($layout) || !array_is_list($layout)) return ['Format susunan tidak sah.'];
    $index = menuLayoutDefaultIndex($role);
    $links = menuLayoutLinks();
    $submenus = menuLayoutSubmenus();
    $errors = [];
    $seen = [];
    $isLink = static fn($key) => is_string($key) && isset($links[$key]) && $links[$key]['role'] === $role;
    foreach ($layout as $position => $container) {
        $key = is_array($container) ? ($container['key'] ?? null) : null;
        if (!is_string($key) || !isset($index['containers'][$key]) || !is_array($container['children'] ?? null) || !array_is_list($container['children'])) {
            $errors[] = 'Wadah menu tidak dikenal atau formatnya salah.';
            continue;
        }
        if (isset($seen[$key])) $errors[] = 'Wadah menu muncul lebih dari sekali.';
        $seen[$key] = true;
        $default = $index['containers'][$key];
        if (!empty($default['locked'])) {
            if ($position !== 0) $errors[] = '"' . $default['label'] . '" harus tetap paling atas.';
            $first = $default['children'][0] ?? null;
            if ($first !== null && ($container['children'][0] ?? null) !== $first) $errors[] = 'Tautan dashboard harus tetap paling atas.';
        }
        foreach ($container['children'] as $child) {
            if (is_array($child)) {
                $submenuKey = $child['key'] ?? null;
                if (!is_string($submenuKey) || ($submenus[$submenuKey]['role'] ?? '') !== $role || !is_array($child['children'] ?? null) || !array_is_list($child['children'])) {
                    $errors[] = 'Submenu tidak dikenal atau formatnya salah.';
                    continue;
                }
                if (isset($seen[$submenuKey])) $errors[] = 'Submenu muncul lebih dari sekali.';
                $seen[$submenuKey] = true;
                foreach ($child['children'] as $linkKey) {
                    if (!$isLink($linkKey)) { $errors[] = 'Isi submenu hanya boleh tautan menu role ini.'; continue; }
                    if (isset($seen[$linkKey])) $errors[] = 'Tautan menu muncul lebih dari sekali.';
                    $seen[$linkKey] = true;
                }
                continue;
            }
            if (!$isLink($child)) { $errors[] = 'Tautan menu tidak dikenal untuk role ini.'; continue; }
            if (isset($seen[$child])) $errors[] = 'Tautan menu muncul lebih dari sekali.';
            $seen[$child] = true;
        }
    }
    if (!$errors) {
        $expected = array_merge(array_keys($index['containers']), array_keys($index['parentOf']));
        if (array_diff($expected, array_keys($seen))) $errors[] = 'Susunan belum memuat semua menu. Muat ulang halaman lalu coba lagi.';
    }
    return array_values(array_unique($errors));
}

/**
 * Gabungkan susunan tersimpan dengan katalog di kode (dipakai saat membaca, longgar):
 * kunci yang tidak dikenal/ganda diabaikan; wadah, submenu, dan tautan baru dari kode
 * masuk ke posisi bawaannya; wadah terkunci dan tautan pertamanya dikembalikan ke atas.
 * @return array{layout: array, adjusted: bool}
 */
function menuLayoutMerge(string $role, $stored): array {
    $default = menuLayoutDefault($role);
    if (!is_array($stored)) return ['layout' => $default, 'adjusted' => $stored !== null];
    $index = menuLayoutDefaultIndex($role);
    $links = menuLayoutLinks();
    $submenus = menuLayoutSubmenus();
    $seen = [];
    $result = [];
    foreach ($stored as $container) {
        $key = is_array($container) ? ($container['key'] ?? null) : null;
        if (!is_string($key) || !isset($index['containers'][$key]) || isset($seen[$key])) continue;
        $seen[$key] = true;
        $children = [];
        foreach ((array)($container['children'] ?? []) as $child) {
            if (is_array($child)) {
                $submenuKey = $child['key'] ?? null;
                if (!is_string($submenuKey) || ($submenus[$submenuKey]['role'] ?? '') !== $role || isset($seen[$submenuKey])) continue;
                $seen[$submenuKey] = true;
                $submenuLinks = [];
                foreach ((array)($child['children'] ?? []) as $linkKey) {
                    if (is_string($linkKey) && ($links[$linkKey]['role'] ?? '') === $role && !isset($seen[$linkKey])) {
                        $seen[$linkKey] = true;
                        $submenuLinks[] = $linkKey;
                    }
                }
                $children[] = ['key' => $submenuKey, 'children' => $submenuLinks];
            } elseif (is_string($child) && ($links[$child]['role'] ?? '') === $role && !isset($seen[$child])) {
                $seen[$child] = true;
                $children[] = $child;
            }
        }
        $result[$key] = $children;
    }
    // Wadah baru dari kode: sisipkan setelah wadah bawaan sebelumnya.
    $ordered = [];
    $previous = null;
    foreach ($default as $container) {
        if (!isset($result[$container['key']])) {
            $result[$container['key']] = [];
            $ordered[$container['key']] = $previous;
        }
        $previous = $container['key'];
    }
    $keys = array_keys(array_diff_key($result, $ordered));
    foreach ($ordered as $key => $after) {
        $position = $after === null ? 0 : array_search($after, $keys, true) + 1;
        array_splice($keys, $position === false ? count($keys) : $position, 0, [$key]);
    }
    // Submenu dan tautan baru dari kode: masuk ke induk bawaannya.
    $findSubmenu = static function (array &$result, string $submenuKey): ?array {
        foreach ($result as $containerKey => $children) {
            foreach ($children as $position => $child) {
                if (is_array($child) && $child['key'] === $submenuKey) return [$containerKey, $position];
            }
        }
        return null;
    };
    foreach ($index['parentOf'] as $itemKey => $parentKey) {
        if (isset($seen[$itemKey])) continue;
        $seen[$itemKey] = true;
        if (isset($index['submenus'][$itemKey])) {
            $result[$parentKey][] = ['key' => $itemKey, 'children' => []];
            continue;
        }
        if (isset($index['submenus'][$parentKey]) && ($found = $findSubmenu($result, $parentKey))) {
            $result[$found[0]][$found[1]]['children'][] = $itemKey;
        } else {
            $result[isset($index['containers'][$parentKey]) ? $parentKey : $index['parentOf'][$parentKey]][] = $itemKey;
        }
    }
    // Wadah terkunci paling atas, tautan pertamanya di depan.
    foreach ($index['containers'] as $key => $container) {
        if (empty($container['locked'])) continue;
        $keys = array_merge([$key], array_values(array_diff($keys, [$key])));
        $first = $container['children'][0] ?? null;
        if (is_string($first)) {
            foreach ($result as $containerKey => $children) {
                $result[$containerKey] = array_values(array_filter($children, static fn($child) => $child !== $first));
                foreach ($result[$containerKey] as $position => $child) {
                    if (is_array($child)) $result[$containerKey][$position]['children'] = array_values(array_diff($child['children'], [$first]));
                }
            }
            array_unshift($result[$key], $first);
        }
    }
    $layout = [];
    foreach ($keys as $key) {
        $layout[] = array_replace($index['containers'][$key], ['children' => $result[$key]]);
    }
    foreach ($layout as &$container) unset($container['index']);
    unset($container);
    $adjusted = menuLayoutCompact($layout) !== $stored;
    return ['layout' => $layout, 'adjusted' => $adjusted];
}

/** Susunan yang berlaku untuk role: tersimpan (digabung dengan katalog) atau bawaan. */
function menuLayoutFor(?PDO $db, string $role): array {
    return menuLayoutMerge($role, menuLayoutStored($db, $role))['layout'];
}

/**
 * Simpan susunan satu role (validasi ketat).
 * @return string[] pesan galat (kosong = tersimpan)
 */
function menuLayoutSave(PDO $pdo, string $role, $layout, int $adminId): array {
    if (!in_array($role, MENU_RULE_ROLES, true)) return ['Role tidak dikenal.'];
    $errors = menuLayoutValidate($role, $layout);
    if ($errors) return $errors;
    $json = json_encode(menuLayoutCompact($layout), JSON_UNESCAPED_UNICODE);
    menuLayoutEnsureTable($pdo);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM menu_layouts WHERE role = ?')->execute([$role]);
        $pdo->prepare('INSERT INTO menu_layouts (role, layout_json, updated_by, updated_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)')
            ->execute([$role, $json, $adminId ?: null]);
        $pdo->commit();
    } catch (Throwable $error) {
        $pdo->rollBack();
        throw $error;
    }
    return [];
}

/** Kembalikan susunan role ke bawaan (hapus baris tersimpan). */
function menuLayoutReset(PDO $pdo, string $role): void {
    try {
        $pdo->prepare('DELETE FROM menu_layouts WHERE role = ?')->execute([$role]);
    } catch (Throwable $error) {
        // Tabel belum ada: sudah memakai susunan bawaan.
    }
}

// ── Render ──────────────────────────────────────────────────────────────────

/** Escape ringan untuk teks dari kode: '&' dibiarkan agar keluaran sama dengan markup lama. */
function menuLayoutEscape(string $text): string {
    return str_replace(['"', '<', '>'], ['&quot;', '&lt;', '&gt;'], $text);
}

/** Tautan aktif di halaman ini? */
function menuLayoutLinkActive(array $link, string $currentPage): bool {
    if (isset($link['active'])) return (bool)($link['active'])();
    return $currentPage === $link['page'] || in_array($currentPage, $link['activePages'] ?? [], true);
}

/** Tautan membuat grup induknya terbuka? (dihitung juga untuk tautan tersembunyi, seperti sebelumnya) */
function menuLayoutLinkOpensGroup(array $link, string $currentPage): bool {
    if (in_array($currentPage, $link['groupPages'] ?? [], true)) return true;
    if (isset($link['active']) && ($link['activeOpensGroup'] ?? true) === false) return false;
    return menuLayoutLinkActive($link, $currentPage);
}

/**
 * HTML satu tautan. $context: group (di dalam grup lipat), section (di bawah label), submenu.
 */
function menuLayoutRenderLink(string $key, string $context, string $currentPage, string $indent): string {
    $link = menuLayoutLinks()[$key] ?? null;
    if ($link === null) return '';
    $active = menuLayoutLinkActive($link, $currentPage) ? 'active' : '';
    $class = !empty($link['noSpa']) ? $active : trim('page-nav ' . $active);
    $attrs = ' class="' . $class . '"' . (!empty($link['noSpa']) ? ' data-no-spa' : '');
    $label = $link['html'] ?? menuLayoutEscape($link['label']);
    $icon = $link['icon'] !== '' ? '<span class="icon">' . $link['icon'] . '</span>' : '';
    if ($context === 'section') {
        $body = $icon . '<span class="nav-text">' . $label . '</span>';
    } elseif ($context === 'submenu') {
        $body = $label;
    } else {
        $body = $icon . ($icon !== '' ? ' ' : '') . $label;
    }
    return $indent . '<a href="' . menuLayoutEscape(BASE_URL . $link['href']) . '"' . $attrs . ">\n"
        . $indent . '    ' . $body . "\n" . $indent . "</a>\n";
}

/** Kunci tautan di dalam satu anak wadah (tautan atau submenu). */
function menuLayoutChildLinks($child): array {
    return is_array($child) ? $child['children'] : [$child];
}

/** HTML sidebar per role: wadah sesuai susunan, item sesuai aturan tampil/sembunyi. */
function menuLayoutRender(array $layout, callable $show, string $currentPage): string {
    $links = menuLayoutLinks();
    $submenus = menuLayoutSubmenus();
    $visibleCount = static function (array $children) use ($show): int {
        $count = 0;
        foreach ($children as $child) {
            foreach (menuLayoutChildLinks($child) as $key) {
                if ($show($key)) { $count++; break; }
            }
        }
        return $count;
    };
    $html = '';
    foreach ($layout as $container) {
        $count = $visibleCount($container['children']);
        if ($count === 0) continue;
        $isGroup = $container['type'] === 'group';
        $indent = $isGroup ? '                    ' : '            ';
        $body = '';
        $open = false;
        foreach ($container['children'] as $child) {
            if (!is_array($child)) {
                if (isset($links[$child]) && menuLayoutLinkOpensGroup($links[$child], $currentPage)) $open = true;
                if ($show($child)) $body .= menuLayoutRenderLink($child, $isGroup ? 'group' : 'section', $currentPage, $indent);
                continue;
            }
            $submenuActive = false;
            $submenuBody = '';
            foreach ($child['children'] as $key) {
                if (isset($links[$key]) && menuLayoutLinkActive($links[$key], $currentPage)) $submenuActive = true;
                if (isset($links[$key]) && menuLayoutLinkOpensGroup($links[$key], $currentPage)) $open = true;
                if ($show($key)) $submenuBody .= menuLayoutRenderLink($key, 'submenu', $currentPage, $indent . '        ');
            }
            if ($submenuBody === '') continue;
            $submenu = $submenus[$child['key']] ?? ['label' => $child['key'], 'icon' => ''];
            $icon = $submenu['icon'] !== '' ? '<span class="icon">' . $submenu['icon'] . '</span> ' : '';
            $body .= $indent . "<div class=\"menu-item has-submenu\">\n"
                . $indent . '    <a href="#" class="page-nav submenu-toggle ' . ($submenuActive ? 'active' : '') . "\">\n"
                . $indent . '        ' . $icon . menuLayoutEscape($submenu['label']) . "\n"
                . $indent . '        <span class="arrow" style="float: right; font-size: 10px; margin-top: 4px; transition: transform 0.2s;'
                . ($submenuActive ? ' transform: rotate(180deg);' : '') . "\">▼</span>\n"
                . $indent . "    </a>\n"
                . $indent . '    <div class="submenu" style="display: ' . ($submenuActive ? 'block' : 'none') . ";\">\n"
                . $submenuBody
                . $indent . "    </div>\n"
                . $indent . "</div>\n";
        }
        $label = menuLayoutEscape($container['label']);
        if (!$isGroup) {
            $html .= "            <div class=\"menu-label\">{$label}</div>\n" . $body . "\n";
            continue;
        }
        $html .= '            <div class="nav-group ' . ($open ? 'open' : '') . '" data-group="' . menuLayoutEscape($container['key']) . "\">\n"
            . '                <button type="button" class="nav-group-toggle ' . ($open ? 'has-active' : '') . '" aria-expanded="' . ($open ? 'true' : 'false') . "\">\n"
            . '                    <span class="icon">' . $container['icon'] . "</span>\n"
            . "                    <span class=\"nav-text\">{$label}</span>\n"
            . "                    <span class=\"nav-badge\">{$count}</span>\n"
            . "                    <span class=\"chevron\">▾</span>\n"
            . "                </button>\n"
            . "                <div class=\"nav-group-content\">\n"
            . $body
            . "                </div>\n"
            . "            </div>\n\n";
    }
    return $html;
}
