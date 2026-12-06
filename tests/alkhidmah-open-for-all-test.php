<?php
/**
 * Absensi al Khidmah terbuka untuk semua mahasiswa: menu tanpa syarat, halaman tanpa penahan tahap pretes,
 * pengingat Jum'at awal bulan tidak lagi bergantung pada status pretes.
 */
require_once __DIR__ . '/../includes/menu-rules.php';
ini_set('error_log', sys_get_temp_dir() . '/alkhidmah-open-for-all-test.log');

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};

$item = menuRuleItems()['mhs.sidebar.absensi_alkhidmah'];
$check($item['rule'] === [] && $item['role'] === 'mahasiswa', 'Aturan bawaan menu Absensi al Khidmah: tanpa syarat');
$check(!in_array('mhs.sidebar.absensi_alkhidmah', MENU_RULE_LOCKED, true), 'Menu tetap bisa diatur admin (tidak dikunci)');

$profiles = [
    'mahasiswa baru' => [],
    'sedang pretes' => ['pretes_terdaftar' => true, 'pretes_aktif' => true],
    'lulus pretes' => ['pretes_terdaftar' => true, 'lulus_pretes' => true],
    'peserta tutorial' => ['tutorial_terdaftar' => true, 'tutorial_aktif' => true],
    'alumni tutorial' => ['tutorial_terdaftar' => true],
    'RPL' => ['program_rpl' => true],
    'RPL terdaftar' => ['program_rpl' => true, 'rpl_terdaftar' => true],
    'RPL lulus' => ['program_rpl' => true, 'rpl_lulus' => true, 'lulus_pretes' => true],
];
foreach ($profiles as $label => $facts) {
    $check(menuRuleVisible('mhs.sidebar.absensi_alkhidmah', new MenuRuleContext('mahasiswa', $facts)), "Menu Absensi al Khidmah tampil: $label");
}
// Admin tetap dapat menyembunyikannya lewat Manajemen Menu.
$hidden = new MenuRuleContext('mahasiswa', [], 0, ['mhs.sidebar.absensi_alkhidmah' => ['mode' => 'sembunyi', 'rule' => null, 'updated_by' => 1, 'updated_at' => null]]);
$check(!menuRuleVisible('mhs.sidebar.absensi_alkhidmah', $hidden), 'Admin tetap dapat menyembunyikan menu lewat Manajemen Menu');

// Pengingat Jum'at awal bulan: tidak bergantung pada status pretes; tetap disembunyikan bila sudah ada jadwal sesi.
$card = static fn(array $facts) => menuRuleVisible('mhs.card.alkhidmah_jumat', new MenuRuleContext('mahasiswa', $facts));
$check($card(['jumat_pertama' => true]) && $card(['jumat_pertama' => true, 'pretes_terdaftar' => true]), "Pengingat Jum'at awal bulan tampil untuk semua, termasuk peserta pretes");
$check(!$card(['jumat_pertama' => true, 'beranda_jadwal_alkhidmah' => true]) && !$card(['pretes_terdaftar' => false]), 'Pengingat tidak tampil bila sudah ada kartu jadwal atau bukan Jum\'at awal bulan');

// Halaman & AJAX
$page = file_get_contents(__DIR__ . '/../absensi-alkhidmah.php');
$check(!str_contains($page, 'pretesStageGate(') && !str_contains($page, 'pretes-stage.php'), 'Halaman Absensi al Khidmah tidak lagi ditahan oleh tahap pretes');
$check(str_contains($page, 'requireLogin();') && str_contains($page, 'isAdmin()') && str_contains($page, 'isDosen()'), 'Halaman tetap hanya untuk mahasiswa yang login (admin & dosen dialihkan)');
$ajax = file_get_contents(__DIR__ . '/../ajax-alkhidmah.php');
$check(str_contains($ajax, "\$_SESSION['role'] !== 'mahasiswa'") && !str_contains($ajax, 'pretesStageGate'), 'AJAX absensi tetap khusus mahasiswa tanpa penahan tahap pretes');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: Absensi al Khidmah untuk semua mahasiswa (menu tanpa syarat, halaman tanpa penahan pretes, pengingat Jum'at, admin tetap bisa menyembunyikan).\n";
