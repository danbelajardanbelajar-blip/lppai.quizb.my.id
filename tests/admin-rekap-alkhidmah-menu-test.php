<?php
/**
 * Test: Menu Rekap Kehadiran Al Khidmah dipisah dari halaman Absensi Al Khidmah.
 */

$root = dirname(__DIR__);
$sidebarFile = $root . '/includes/sidebar.php';
$absensiSrc = file_get_contents($root . '/admin/absensi-alkhidmah.php');
$rekapSrc = file_get_contents($root . '/admin/rekap-alkhidmah.php');

function check(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "[FAIL] $msg\n");
        exit(1);
    }
    echo " [PASS] $msg\n";
}

// 1. Halaman Absensi hanya memuat pengaturan & QR; data kehadiran pindah ke Rekap.
check(str_contains($absensiSrc, 'save_settings') && str_contains($absensiSrc, 'generateQRCode'), 'Absensi tetap memuat pengaturan dan QR Code.');
check(!str_contains($absensiSrc, 'Data Absensi (Tampilan Thumbnail)') && !str_contains($absensiSrc, 'add_manual') && !str_contains($absensiSrc, "'delete'"), 'Daftar, tambah manual, dan hapus tidak lagi di halaman Absensi.');
check(str_contains($absensiSrc, '/admin/rekap-alkhidmah.php'), 'Absensi menautkan ke halaman Rekap.');

check(str_contains($rekapSrc, "define('PAGE_TITLE', 'Rekap Kehadiran Al Khidmah')") && str_contains($rekapSrc, 'requireAdmin()'), 'Rekap berjudul benar dan khusus admin.');
check(str_contains($rekapSrc, 'add_manual') && str_contains($rekapSrc, "=== 'delete'") && str_contains($rekapSrc, 'LIMIT :limit OFFSET :offset'), 'Rekap memuat tambah manual, hapus, dan paginasi.');
check(!str_contains($rekapSrc, 'absensi-alkhidmah.php?') && !str_contains($rekapSrc, 'href="absensi-alkhidmah.php"'), 'Redirect dan tautan Rekap mengarah ke halamannya sendiri.');

// 2. Sidebar admin: menu baru tepat di bawah Absensi Al Khidmah.
define('BASE_URL', '');
define('APP_NAME', 'LPPAI Corner');
$renderSidebar = static function (string $path) use ($sidebarFile): string {
    global $currentPage;
    $_SERVER['PHP_SELF'] = $path;
    $currentUser = ['id' => 1, 'role' => 'admin'];
    ob_start();
    include $sidebarFile;
    return ob_get_clean();
};

$html = $renderSidebar('/admin/rekap-alkhidmah.php');
check(preg_match('~class="nav-group open" data-group="admin-pengguna">\s*<button[^>]*aria-expanded="true"~', $html) === 1, 'Grup Pengguna & Fasilitas terbuka di halaman Rekap.');
check(str_contains($html, 'href="/admin/rekap-alkhidmah.php" class="page-nav active"'), 'Menu Rekap aktif di halaman Rekap.');
$posAbsensi = strpos($html, 'href="/admin/absensi-alkhidmah.php"');
$posRekap = strpos($html, 'href="/admin/rekap-alkhidmah.php"');
check($posAbsensi !== false && $posRekap > $posAbsensi
    && preg_match('~Absensi Al Khidmah\s*</a>\s*<a href="/admin/rekap-alkhidmah.php"~', $html) === 1, 'Menu Rekap tepat di bawah Absensi Al Khidmah.');
check(str_contains($html, 'Rekap Kehadiran Al Khidmah'), 'Label menu Rekap Kehadiran Al Khidmah tampil.');
check(preg_match('~data-group="admin-pengguna">.*?<span class="nav-badge">4</span>~s', $html) === 1, 'Badge grup Pengguna & Fasilitas berjumlah 4.');

echo "OK: admin rekap Al Khidmah menu test passed.\n";
