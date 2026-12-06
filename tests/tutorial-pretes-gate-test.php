<?php
/**
 * Admin: tutorial program yang sama tidak boleh dibuka selama pretesnya masih aktif.
 * Juga: hitungan dashboard per tahun ajaran utuh (2025-2026 tidak dihitung sebagai 2026).
 */
require_once __DIR__ . '/../includes/tutorial-rpl-periods.php';
require_once __DIR__ . '/../includes/tutorial-pretes-gate.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) $failures[] = $label; };
$rejects = static function (callable $op, string $needle, string $label) use (&$failures): void {
    try { $op(); $failures[] = "Seharusnya ditolak: $label"; }
    catch (InvalidArgumentException $e) { if (strpos($e->getMessage(), $needle) === false) $failures[] = "Pesan salah ($label): " . $e->getMessage(); }
};

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT,nama_lengkap TEXT); INSERT INTO users VALUES(100,'dosen','Dosen RPL')");
$pdo->exec("CREATE TABLE master_pretes (id INTEGER PRIMARY KEY, periode TEXT, tahun_ajaran TEXT, target_program TEXT DEFAULT 'Semua', status TEXT)");
ensureTutorialRplPeriodTable($pdo);
$admin = ['id' => 7, 'role' => 'admin'];
$data = ['nama' => 'Tutorial RPL', 'gelombang' => 'Gelombang 1', 'opens_at' => '2026-11-23T00:00:00', 'closes_at' => '2026-11-27T23:59:59',
    'quota' => '10', 'active_slot' => '1', 'schedules_complete' => '1', 'schedules' => [['dosen_id' => 100, 'hari' => 'Senin', 'quota' => 10]]];

// Tidak ada pretes aktif → bebas dibuka.
$check(tutorialOpeningBlockedByPretes($pdo, 'reguler') === null, 'Tanpa pretes aktif, Reguler boleh dibuka');
$check(tutorialOpeningBlockedByPretes($pdo, 'rpl') === null, 'Tanpa pretes aktif, RPL boleh dibuka');

// Pretes selesai/nonaktif tidak menahan.
$pdo->exec("INSERT INTO master_pretes VALUES (1,'Pretes 2026/2027','2026 - 2027','Semua','selesai'), (2,'Pretes lama','2025 - 2026','Semua','nonaktif')");
$check(tutorialOpeningBlockedByPretes($pdo, 'reguler') === null, 'Pretes selesai tidak menahan Reguler');

// Pretes RPL aktif: hanya RPL yang tertahan.
$pdo->exec("INSERT INTO master_pretes VALUES (3,'Pretes RPL 2026/2027','2026 - 2027','RPL','aktif')");
$check(tutorialOpeningBlockedByPretes($pdo, 'reguler') === null, 'Pretes RPL tidak menahan tutorial Reguler');
$msg = tutorialOpeningBlockedByPretes($pdo, 'rpl');
$check($msg !== null && strpos($msg, 'Pretes RPL 2026/2027') !== false && strpos($msg, 'Selesai') !== false, 'Pesan RPL menyebut periode dan cara menutup');
$rejects(fn() => tutorialRplSavePeriod($pdo, $data, $admin), 'Tutup dulu pretesnya', 'RPL aktif saat pretes RPL aktif');
$check(tutorialRplActivePeriod($pdo) === null, 'Periode RPL tidak jadi aktif');

// Menyimpan periode RPL TIDAK aktif tetap boleh (hanya membuka yang dilarang).
$draftId = tutorialRplSavePeriod($pdo, array_replace($data, ['active_slot' => null]), $admin);
$check($draftId > 0, 'Periode RPL nonaktif boleh disimpan saat pretes aktif');

// Pretes ditutup → boleh dibuka.
$pdo->exec("UPDATE master_pretes SET status = 'selesai' WHERE id = 3");
$check(tutorialOpeningBlockedByPretes($pdo, 'rpl') === null, 'Setelah pretes RPL selesai, tutorial RPL boleh dibuka');
$openId = tutorialRplSavePeriod($pdo, $data, $admin);
$check((int)tutorialRplActivePeriod($pdo)['id'] === $openId, 'Periode RPL aktif setelah pretes ditutup');

// Pretes dibuka lagi ketika tutorial sudah aktif: mengedit periode yang SUDAH aktif tidak diblokir.
$pdo->exec("UPDATE master_pretes SET status = 'aktif' WHERE id = 3");
$row = tutorialRplActivePeriod($pdo);
$edited = tutorialRplSavePeriod($pdo, array_replace($row, ['nama' => 'Nama diubah', 'schedules_complete' => '1', 'schedules' => $data['schedules'], 'opens_at' => '2026-11-23T00:00:00', 'closes_at' => '2026-11-27T23:59:59']), $admin);
$check($edited === $openId, 'Mengedit periode yang sudah aktif tidak diblokir');

// Pretes "Semua" menahan kedua program; pretes Reguler hanya Reguler.
$pdo->exec("UPDATE master_pretes SET status = 'selesai'");
$pdo->exec("UPDATE master_pretes SET status = 'aktif' WHERE id = 1");
$check(tutorialOpeningBlockedByPretes($pdo, 'reguler') !== null && tutorialOpeningBlockedByPretes($pdo, 'rpl') !== null, 'Pretes Semua menahan Reguler dan RPL');
$pdo->exec("UPDATE master_pretes SET status = 'selesai' WHERE id = 1");
$pdo->exec("INSERT INTO master_pretes VALUES (4,'Pretes Reguler','2026 - 2027','Reguler','aktif')");
$check(tutorialOpeningBlockedByPretes($pdo, 'reguler') !== null, 'Pretes Reguler menahan Reguler');
$check(tutorialOpeningBlockedByPretes($pdo, 'rpl') === null, 'Pretes Reguler tidak menahan RPL');

// Tabel pretes tidak ada → tidak menghalangi (tidak error).
$bare = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$check(tutorialOpeningBlockedByPretes($bare, 'reguler') === null, 'Tanpa tabel pretes tidak error');

// Kode: penjaga terpasang di halaman admin & Daftar Pretes menolak yang sudah lulus.
$read = static fn(string $p) => file_get_contents(__DIR__ . '/../' . $p);
$kelas = $read('admin/tutorial-kelas.php');
$check(substr_count($kelas, "tutorialOpeningBlockedByPretes(\$pdo, 'reguler')") >= 4, 'Halaman Reguler: tambah, ubah, aktifkan, dan pemberitahuan memakai penjaga');
$check(strpos($read('admin/tutorial-rpl-periode.php'), "tutorialOpeningBlockedByPretes(\$pdo, 'rpl')") !== false, 'Halaman RPL memakai penjaga');
$check(strpos($read('admin/dashboard.php'), 'pretesTutorialAlerts') !== false, 'Dashboard admin menampilkan pemberitahuan');
$daftar = $read('pages/pretes-daftar.php');
$check(strpos($daftar, '$alreadyPassedPretes') !== false && strpos($daftar, 'isUserLulusPretes') !== false, 'Daftar Pretes menolak yang sudah lulus');
foreach (['admin/dashboard.php', 'dosen/dashboard.php'] as $file) {
    $check(!preg_match("~LIKE '%202[0-9]%'~", $read($file)), "$file tidak lagi memakai filter LIKE satu tahun");
}

if ($failures) { echo "FAIL:\n - " . implode("\n - ", $failures) . "\n"; exit(1); }
echo "PASS: tutorial tidak bisa dibuka sebelum pretes program yang sama ditutup; pemberitahuan admin; Daftar Pretes & dashboard per tahun ajaran.\n";
