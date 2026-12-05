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
 * page = file untuk penanda aktif (menuActive); active = penanda aktif khusus;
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
        'admin.sidebar.pretes_peserta' => ['icon' => '👥', 'href' => '/admin/pretes-peserta.php'],
        'admin.sidebar.pretes_nilai' => ['icon' => '📚', 'href' => '/admin/pretes-nilai.php', 'noSpa' => true],
        'admin.sidebar.pretes_tugas' => ['icon' => '📋', 'href' => '/admin/pretes-tugas.php'],
        'admin.sidebar.pretes_cbt' => ['icon' => '🧩', 'href' => '/pretes-ujian.php?cbt_bank=1', 'active' => $isCbt(false), 'noSpa' => true],
        'admin.sidebar.pretes_rekap_nilai' => ['icon' => '🎓', 'href' => '/admin/pretes-rekap-nilai.php'],
        'admin.sidebar.pretes_rpl_pengaturan_tutor' => ['icon' => '🧑‍🏫', 'href' => '/admin/pretes-rpl-pengaturan-tutor.php'],
        'admin.sidebar.pretes_rpl_dosen' => ['icon' => '👨‍🏫', 'href' => '/admin/pretes-rpl-dosen.php'],
        'admin.sidebar.pretes_rpl_jadwal' => ['icon' => '📅', 'href' => '/admin/pretes-rpl-jadwal.php'],
        'admin.sidebar.pretes_rpl_peserta' => ['icon' => '👥', 'href' => '/admin/pretes-rpl-peserta.php'],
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
        'mhs.sidebar.pretes_peserta' => ['icon' => '📋', 'href' => '/pretes-peserta.php'],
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
            $group('admin-keuangan', 'Keuangan', '💰', $a(['keuangan_rencana', 'keuangan_transaksi', 'keuangan_laporan'])),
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

/** Susunan yang berlaku untuk role (Fase A: susunan bawaan). */
function menuLayoutFor(?PDO $db, string $role): array {
    return menuLayoutDefault($role);
}

// ── Render ──────────────────────────────────────────────────────────────────

/** Escape ringan untuk teks dari kode: '&' dibiarkan agar keluaran sama dengan markup lama. */
function menuLayoutEscape(string $text): string {
    return str_replace(['"', '<', '>'], ['&quot;', '&lt;', '&gt;'], $text);
}

/** Tautan aktif di halaman ini? */
function menuLayoutLinkActive(array $link, string $currentPage): bool {
    if (isset($link['active'])) return (bool)($link['active'])();
    if (function_exists('menuActive')) return menuActive($link['page']) === 'active';
    return $currentPage === $link['page'];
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
