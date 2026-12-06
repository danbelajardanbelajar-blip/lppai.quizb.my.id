<?php
/**
 * Kelayakan Tutorial Reguler per tahun ajaran (beranda & CBT):
 * peserta periode sekarang = tahun ajaran aktif; peserta mengulang = tahun ajaran sebelumnya yang
 * belum lulus; "2025-2026" tidak boleh dianggap tahun 2026-2027.
 */
require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';
require_once __DIR__ . '/../includes/tutorial-membership.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};

// ── 1. Pembacaan tahun ajaran ───────────────────────────────────────────────
$check(tutorialAcademicYear('2025-2026') === 2025 && tutorialAcademicYear('2026 - 2027') === 2026 && tutorialAcademicYear('2026/2027') === 2026
    && tutorialAcademicYear('Ganjil 2026-2027') === 2026 && tutorialAcademicYear('') === null && tutorialAcademicYear('2026') === null, 'Berbagai tulisan tahun ajaran dibaca konsisten');
$check(tutorialRegistrationPassed(['status' => 'lulus']) && tutorialRegistrationPassed(['status' => 'terdaftar', 'nomor_sertifikat' => '12/LPPAI'])
    && !tutorialRegistrationPassed(['status' => 'terdaftar', 'nomor_sertifikat' => '  ']) && !tutorialRegistrationPassed(['status' => 'tidak_lulus']), 'Lulus = status lulus atau bernomor sertifikat');

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, nim TEXT, role TEXT, jenis_program TEXT)");
$pdo->exec("CREATE TABLE master_gelombang (id INTEGER PRIMARY KEY, semester TEXT, tahun_ajaran TEXT, gelombang TEXT, status TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE tutorial_classes (id INTEGER PRIMARY KEY, nama_kelas TEXT, gelombang TEXT, semester TEXT, hari TEXT, jam TEXT, ruangan TEXT, dosen_pengampu TEXT)");
$pdo->exec("CREATE TABLE tutorial_registrations (id INTEGER PRIMARY KEY, user_id INTEGER, tutorial_class_id INTEGER, status TEXT, tahun_ajaran TEXT, tipe_nilai TEXT, nomor_sertifikat TEXT, created_at TEXT, hari_pilihan TEXT, gelombang TEXT)");

// ── 2. Tahun ajaran aktif ───────────────────────────────────────────────────
$check(tutorialCurrentAcademicYear($pdo, strtotime('2026-12-06'))['year'] === 2026 && tutorialCurrentAcademicYear($pdo, strtotime('2027-03-01'))['year'] === 2026, 'Tanpa data gelombang: dari tanggal (mulai Agustus)');
$pdo->exec("INSERT INTO master_gelombang VALUES (8,'Genap','2025-2026','mandiri','nonaktif','2026-05-01'), (9,'Ganjil','2026-2027','gel1','nonaktif','2026-11-06 00:00:00')");
$check(tutorialCurrentAcademicYear($pdo)['year'] === 2026, 'Tidak ada gelombang aktif: tahun ajaran terbaru');
$pdo->exec("UPDATE master_gelombang SET status = 'aktif' WHERE id = 9");
$current = tutorialCurrentAcademicYear($pdo);
$check($current['year'] === 2026 && $current['opened_at'] === '2026-11-06 00:00:00', 'Gelombang aktif menentukan tahun ajaran');

$pdo->exec("INSERT INTO tutorial_classes VALUES (1,'Kelas Lama','gel1','2025-2026-Ganjil','Senin','08.00','R1','Ustadz A'), (2,'Kelas Baru','gel1','2026-2027-Ganjil','Selasa','09.00','R2','Ustadz B')");
$users = range(1, 10);
foreach ($users as $id) $pdo->exec("INSERT INTO users VALUES ($id, 'N$id', 'mahasiswa', 'Reguler')");
$reg = static function (int $id, int $user, ?int $class, string $status, string $year, ?string $cert = null, string $type = 'gel 1', string $created = '2025-09-01') use ($pdo): void {
    $pdo->prepare('INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, tipe_nilai, nomor_sertifikat, created_at, hari_pilihan, gelombang) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$id, $user, $class, $status, $year, $type, $cert, $created, 'Senin', 'gel1']);
};
$reg(1, 1, 1, 'lulus', '2025-2026');                       // 1: lulus tahun lalu
$reg(2, 2, 1, 'terdaftar', '2025-2026', '15/LPPAI/2026');  // 2: bersertifikat walau status terdaftar
$reg(3, 3, 1, 'terdaftar', '2025-2026');                   // 3: belum lulus tahun lalu → mengulang
$reg(4, 4, 1, 'tidak_lulus', '2025 - 2026');               // 4: tidak lulus, tulisan berspasi → mengulang
$reg(5, 5, 2, 'terdaftar', '2026-2027');                   // 5: peserta periode sekarang
$reg(6, 6, 1, 'terdaftar', '2025-2026'); $reg(7, 6, null, 'terdaftar', '2026 - 2027'); // 6: mengulang lalu daftar baru (belum diplot)
$reg(8, 7, 1, 'terdaftar', '2024-2025');                   // 7: dua tahun lalu
$reg(9, 8, 1, 'mengundurkan_diri', '2025-2026');           // 8: mengundurkan diri tahun lalu
$reg(10, 9, 1, 'terdaftar', '2025-2026'); $reg(11, 9, null, 'lulus', '2026 - 2027', null, 'pretest'); // 9: lulus pretes
$reg(12, 10, 2, 'mengundurkan_diri', '2026-2027'); $reg(13, 10, 1, 'terdaftar', '2025-2026'); // 10: mengundurkan diri periode ini

$elig = static fn(int $user, bool $pretes = false) => tutorialRegistrationEligibility(tutorialStudentRegistrations($pdo, $user), $current, $pretes);
$member = static fn(int $user) => tutorialRegulerGetStudentMembership($pdo, $user);

$check($elig(1)['eligible'] === [] && $member(1) === null && $elig(1)['passed'], 'Lulus tahun lalu: tidak dianggap peserta periode ini (bug 2025-2026)');
$check($member(2) === null, 'Bersertifikat tahun lalu: ditolak walau status masih terdaftar');
$check($elig(3)['repeat']['id'] == 3 && $elig(3)['eligible'][0]['kelayakan'] === 'mengulang' && $member(3)['class_id'] === 1 && $member(3)['nama_kelompok'] === 'Kelas Lama' && $member(3)['hari'] === 'Senin', 'Belum lulus tahun lalu: boleh ikut sebagai mengulang');
$check($member(4) !== null && $elig(4)['repeat'] !== null, 'Tidak lulus (tahun berspasi): mengulang');
$check($member(5)['class_id'] === 2 && $elig(5)['eligible'][0]['kelayakan'] === 'berjalan' && $elig(5)['repeat'] === null, 'Peserta tahun ajaran aktif: berlaku');
$check($elig(6)['repeat'] === null && count($elig(6)['eligible']) === 1 && (int)$member(6)['id'] === 7 && $member(6)['class_id'] === 0, 'Sudah daftar periode ini: pendaftaran baru yang dipakai, bukan kelas lama');
$check($member(7) === null && $elig(7)['recent'] === [], 'Dua tahun lalu: tidak berlaku');
$check($member(8) === null, 'Mengundurkan diri tahun lalu: tidak dianggap mengulang');
$check($member(9) === null && $elig(9)['passed'], 'Sudah lulus pretes: tidak mengulang tutorial');
$check($member(10) === null && $elig(10)['repeat'] === null, 'Mengundurkan diri pada periode ini: tidak kembali ke pendaftaran lama');
$check($elig(3, true)['repeat'] === null, 'Dinyatakan lulus pretes (dari data pretes): tidak mengulang');
$pdo->exec("CREATE TABLE pretes_results (id INTEGER PRIMARY KEY, user_id INTEGER, status_lulus TEXT)");
$pdo->exec("INSERT INTO pretes_results VALUES (1, 4, 'lulus')");
$check($member(4) === null, 'Keanggotaan CBT memeriksa kelulusan pretes');

// Data lama tanpa tahun ajaran: dinilai dari semester kelas / tanggal daftar
$pdo->exec("INSERT INTO users VALUES (11,'N11','mahasiswa','Reguler'), (12,'N12','mahasiswa','Reguler')");
$reg(20, 11, null, 'terdaftar', '', null, 'gel 1', '2026-11-10');
$reg(21, 12, null, 'terdaftar', '', null, 'gel 1', '2024-01-01');
$check($member(11) !== null && $member(12) === null, 'Tanpa tahun ajaran: hanya yang dibuat setelah periode aktif dibuka');

// Pergantian tahun ajaran otomatis
$pdo->exec("UPDATE master_gelombang SET status = 'nonaktif'");
$pdo->exec("INSERT INTO master_gelombang VALUES (10,'Ganjil','2027-2028','gel1','aktif','2027-09-01')");
$check($member(5) !== null && $member(5)['kelayakan'] === 'mengulang' && $member(3) === null, 'Tahun ajaran baru diaktifkan: 2026-2027 yang belum lulus mengulang, 2025-2026 tidak lagi');

// ── 3. Beranda & halaman CBT memakai aturan ini ─────────────────────────────
$dashboard = file_get_contents(__DIR__ . '/../pages/dashboard.php');
$check(!str_contains($dashboard, "tr.tahun_ajaran LIKE '%2026%'") && str_contains($dashboard, 'tutorialRegistrationEligibility(') && str_contains($dashboard, 'tutorial-repeat-notice'), 'Beranda tidak lagi memakai LIKE tahun');
$check(str_contains(file_get_contents(__DIR__ . '/../pages/tutorial-rpl-cbt.php'), 'atau mahasiswa tahun ajaran'), 'Halaman CBT menjelaskan siapa yang dilayani');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: kelayakan tutorial per tahun ajaran (aktif, mengulang bila belum lulus, lulus/sertifikat/pretes dikecualikan, tahun berspasi, data tanpa tahun, pergantian tahun, beranda & CBT).\n";
