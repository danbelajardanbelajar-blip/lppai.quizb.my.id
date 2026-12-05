<?php
/**
 * Susunan menu sidebar (includes/menu-layout.php): kelengkapan katalog dan render.
 */
define('BASE_URL', '/b');
require_once __DIR__ . '/../includes/menu-layout.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};

$items = menuRuleItems();
$links = menuLayoutLinks();
$submenus = menuLayoutSubmenus();

// ── 1. Katalog: setiap item sidebar tepat sekali dalam susunan bawaan role-nya ──
foreach (MENU_RULE_ROLES as $role) {
    $expected = array_keys(array_filter($items, static fn($item) => $item['role'] === $role && $item['area'] === 'sidebar'));
    $found = [];
    $containerKeys = [];
    foreach (menuLayoutDefault($role) as $container) {
        $containerKeys[] = $container['key'];
        $check(in_array($container['type'], ['group', 'section'], true), "Jenis wadah {$container['key']} sah");
        foreach ($container['children'] as $child) {
            if (is_array($child)) {
                $check(($submenus[$child['key']]['role'] ?? '') === $role, "Submenu {$child['key']} milik role $role");
                foreach ($child['children'] as $key) $found[] = $key;
            } else {
                $found[] = $child;
            }
        }
    }
    sort($expected);
    $sortedFound = $found;
    sort($sortedFound);
    $check($sortedFound === $expected, "Susunan $role memuat setiap item sidebar tepat sekali");
    $check(count(array_unique($containerKeys)) === count($containerKeys), "Kunci wadah $role unik");
    $check(!empty(menuLayoutDefault($role)[0]['locked']), "Wadah pertama $role (dashboard) dikunci");
    foreach ($found as $key) {
        $check(isset($links[$key]) && $links[$key]['role'] === $role && str_starts_with($links[$key]['href'], '/'), "Tautan $key terdefinisi untuk $role");
    }
}
$check(count($links) === count(array_filter($items, static fn($item) => $item['area'] === 'sidebar')), 'Setiap definisi tautan punya item katalog');

// ── 2. Render ──────────────────────────────────────────────────────────────
$render = static function (string $role, string $page, array $hidden = [], array $get = []): string {
    $_GET = $get;
    $show = static fn(string $key): bool => !in_array($key, $hidden, true);
    return menuLayoutRender(menuLayoutDefault($role), $show, $page);
};

$html = $render('admin', 'dashboard.php');
$check(str_contains($html, '<div class="menu-label">Menu Utama</div>') && str_contains($html, 'href="/b/admin/dashboard.php" class="page-nav active"'), 'Dashboard admin aktif di bawah label Menu Utama');
$check(substr_count($html, 'class="nav-group "') === 9 && !str_contains($html, 'nav-group open'), 'Sembilan grup admin tertutup di dashboard');
$check(preg_match('~data-group="admin-tutorial">.*?<span class="nav-badge">5</span>~s', $html) === 1, 'Badge Tutorial Reguler menghitung submenu sebagai satu entri');
$check(str_contains($html, 'href="/b/pretes-ujian.php?cbt_bank=1&program=rpl" class="" data-no-spa'), 'Tautan CBT RPL tanpa page-nav, data-no-spa, & apa adanya');

$html = $render('admin', 'tutorial-data-pendaftar.php');
$check(str_contains($html, 'class="nav-group open" data-group="admin-tutorial"') && str_contains($html, 'submenu-toggle active')
    && str_contains($html, '<div class="submenu" style="display: block;">'), 'Halaman submenu membuka grup dan submenu');

$html = $render('admin', 'keuangan.php', [], ['view' => 'laporan']);
$check(str_contains($html, 'class="nav-group open" data-group="admin-keuangan"') && str_contains($html, 'keuangan.php?view=laporan" class="page-nav active"'), 'Keuangan: grup terbuka dan tampilan aktif');
$html = $render('admin', 'users.php', [], ['view' => 'laporan']);
$check(!str_contains($html, 'data-group="admin-keuangan" class="nav-group open"') && str_contains($html, 'class="nav-group " data-group="admin-keuangan"'), 'Parameter view di halaman lain tidak membuka grup Keuangan');
$html = $render('admin', 'pretes-ujian.php', [], ['cbt_bank' => '1']);
$check(str_contains($html, 'class="nav-group open" data-group="admin-pretes"') && str_contains($html, 'class="nav-group " data-group="admin-pretes-rpl"'), 'Bank soal reguler membuka grup Pretes Reguler saja');
$check(str_contains($render('admin', 'tutorial-cbt-review.php'), 'class="nav-group open" data-group="admin-tutorial"'), 'Halaman review CBT membuka grup Tutorial Reguler');

$hidden = ['admin.sidebar.kelola_nilai', 'admin.sidebar.pengambilan_sertifikat', 'admin.sidebar.tutorial_pendaftaran_kolektif', 'admin.sidebar.tutorial_data_pendaftar',
    'admin.sidebar.tutorial_pengaturan_generate', 'admin.sidebar.tutorial_hasil_plotting'];
$html = $render('admin', 'kelola-nilai.php', $hidden);
$check(!str_contains($html, 'admin-sertifikat') && !str_contains($html, 'Data Peserta Tutorial')
    && preg_match('~data-group="admin-tutorial">.*?<span class="nav-badge">4</span>~s', $html) === 1, 'Grup/submenu kosong disembunyikan dan badge menyesuaikan');

$html = $render('dosen', 'pretes.php', ['dosen.sidebar.tutorial_rpl']);
$check(str_contains($html, '<div class="menu-label">Akademik</div>') && str_contains($html, 'href="/b/dosen/pretes.php" class="active" data-no-spa')
    && str_contains($html, '<span class="icon">📝</span><span class="nav-text">Penilaian & Absensi Pretes</span>') && !str_contains($html, 'tutorial-rpl.php'), 'Menu tutor: label, tautan aktif, item tersembunyi');
$check(!str_contains($render('dosen', 'kelas.php', ['dosen.sidebar.pretes', 'dosen.sidebar.pretes_rekap', 'dosen.sidebar.kelas', 'dosen.sidebar.diktat', 'dosen.sidebar.rekap_nilai', 'dosen.sidebar.tutorial_rpl']), 'Akademik'), 'Label tanpa isi tidak tampil');

$html = $render('mahasiswa', 'absensi-tutorial.php');
$check(str_contains($html, '<div class="menu-label">Absensi</div>') && str_contains($html, 'submenu-toggle active') && str_contains($html, 'href="/b/absensi-tutorial.php" class="page-nav active"')
    && str_contains($html, 'Info &amp; Kelas RPL') && str_contains($html, '>Scan Pengambilan Sertifikat</span>'), 'Menu mahasiswa: submenu Absensi aktif dan label tampilan');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: susunan menu (katalog tiap role, render grup/label/submenu, badge, status aktif & terbuka, item tersembunyi).\n";
