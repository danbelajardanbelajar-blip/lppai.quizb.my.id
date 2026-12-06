<?php
/**
 * Pendaftaran pretes & tutorial: bebas selama periode dibuka, tidak salah program (RPL ↔ Reguler),
 * dan yang sudah lulus pretes/tutorial tidak mendaftar tutorial.
 */
if (session_status() === PHP_SESSION_NONE) $_SESSION = [];
ini_set('error_log', sys_get_temp_dir() . '/tutorial-registration-rules-test.log');
require_once __DIR__ . '/../includes/menu-rules.php';
require_once __DIR__ . '/../includes/pretes-helper.php';
require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';
require_once __DIR__ . '/../includes/tutorial-membership.php';
require_once __DIR__ . '/../includes/tutorial-rpl-registration.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, nim TEXT, role TEXT, jenis_program TEXT, nama_lengkap TEXT, username TEXT)");
$pdo->exec("CREATE TABLE master_gelombang (id INTEGER PRIMARY KEY, semester TEXT, tahun_ajaran TEXT, gelombang TEXT, status TEXT, created_at TEXT)");
$pdo->exec("CREATE TABLE tutorial_classes (id INTEGER PRIMARY KEY, nama_kelas TEXT, gelombang TEXT, semester TEXT, hari TEXT, jam TEXT, ruangan TEXT, dosen_pengampu TEXT)");
$pdo->exec("CREATE TABLE tutorial_registrations (id INTEGER PRIMARY KEY, user_id INTEGER, tutorial_class_id INTEGER, status TEXT, tahun_ajaran TEXT, tipe_nilai TEXT, nomor_sertifikat TEXT, created_at TEXT, hari_pilihan TEXT, gelombang TEXT)");
$pdo->exec("CREATE TABLE announcements (id INTEGER PRIMARY KEY, tipe TEXT, is_active INTEGER)");
$pdo->exec("CREATE TABLE master_pretes (id INTEGER PRIMARY KEY, periode TEXT, tahun_ajaran TEXT, target_program TEXT DEFAULT 'Semua', status TEXT, kuota_senin INT, kuota_selasa INT, kuota_rabu INT, kuota_kamis INT, kuota_jumat INT)");
$pdo->exec("CREATE TABLE pretes_registrations (id INTEGER PRIMARY KEY, user_id INTEGER, periode TEXT, status TEXT)");
ensureTutorialRplPeriodTable($pdo);

$user = static fn(int $id, string $program, string $role = 'mahasiswa') => ['id' => $id, 'nim' => "N$id", 'role' => $role, 'jenis_program' => $program, 'nama_lengkap' => "M$id", 'username' => "u$id"];
$students = [1 => 'Reguler', 2 => 'RPL', 3 => 'Reguler', 4 => 'Reguler', 5 => 'Reguler', 6 => 'RPL'];
foreach ($students as $id => $program) $pdo->prepare('INSERT INTO users VALUES (?,?,?,?,?,?)')->execute([$id, "N$id", 'mahasiswa', $program, "M$id", "u$id"]);
$pdo->exec("INSERT INTO users VALUES (9,'N9','dosen','','D9','u9')");
$pdo->exec("INSERT INTO master_gelombang VALUES (9,'Ganjil','2026-2027','gel1','aktif','2026-11-06 00:00:00')");
$context = static fn(int $id) => menuRuleContext($pdo, array_merge($user($id, $students[$id] ?? 'Reguler'), ['id' => $id]), 'mahasiswa');

// ── 1. Pendaftaran Tutorial Reguler dibuka: gelombang aktif belum diplot DAN ada pengumuman ──
$check(!tutorialRegistrationPeriodOpen($pdo), 'Tanpa pengumuman pendaftaran: dianggap belum dibuka');
$pdo->exec("INSERT INTO announcements VALUES (1,'pendaftaran_gel2',1), (2,'pendaftaran_gel1',0)");
$check(!tutorialRegistrationPeriodOpen($pdo), 'Pengumuman gelombang lain / nonaktif tidak membuka pendaftaran');
$pdo->exec("UPDATE announcements SET is_active = 1 WHERE id = 2");
$check(tutorialRegistrationPeriodOpen($pdo), 'Gelombang aktif + pengumuman aktif belum diplot: dibuka');
$pdo->exec("INSERT INTO tutorial_classes VALUES (1,'Kelas Baru','gel1','2026-2027-Ganjil','Selasa','09.00','R2','Ustadz B')");
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, tipe_nilai, gelombang, created_at) VALUES (90, 4, 1, 'terdaftar', '2026-2027', 'gel 1', 'gel1', '2026-11-10')");
$check(!tutorialRegistrationPeriodOpen($pdo), 'Sudah ada peserta yang diplot: pendaftaran ditutup');
$pdo->exec("DELETE FROM tutorial_registrations WHERE id = 90");

// ── 2. Penjaga halaman Pendaftaran Tutorial Reguler ─────────────────────────
$block = static fn(int $id) => tutorialRegulerRegistrationBlock($pdo, $user($id, $students[$id] ?? 'Reguler'));
$check($block(1) === null, 'Mahasiswa reguler baru boleh melanjutkan');
$check(($block(2)['reason'] ?? '') === 'wrong_program' && $block(2)['link'] === '/tutorial-rpl-daftar.php', 'Mahasiswa RPL ditolak dan diarahkan ke Daftar Tutorial RPL');
$check(($user(2, ' rpl ')['jenis_program'] ?? '') !== '' && (tutorialRegulerRegistrationBlock($pdo, $user(2, ' rpl '))['reason'] ?? '') === 'wrong_program', 'Program RPL dikenali walau huruf/spasi berbeda');
$check((tutorialRegulerRegistrationBlock($pdo, $user(9, '', 'dosen'))['reason'] ?? '') === 'not_student' && (tutorialRegulerRegistrationBlock($pdo, null)['reason'] ?? '') === 'not_student', 'Bukan mahasiswa ditolak');
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, status, tahun_ajaran, tipe_nilai, created_at) VALUES (91, 3, 'lulus', '2025-2026', 'gel 1', '2025-09-01')");
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, status, tahun_ajaran, tipe_nilai, nomor_sertifikat, created_at) VALUES (92, 4, 'terdaftar', '2024-2025', 'gel 2', '7/LPPAI', '2025-01-01')");
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, status, tahun_ajaran, tipe_nilai, created_at) VALUES (93, 5, 'terdaftar', '2025-2026', 'gel 1', '2025-09-01')");
$check(($block(3)['reason'] ?? '') === 'passed_tutorial' && ($block(4)['reason'] ?? '') === 'passed_tutorial', 'Sudah lulus tutorial (status atau sertifikat): ditolak');
$check($block(5) === null, 'Belum lulus tahun lalu: boleh mendaftar lagi');
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, status, tahun_ajaran, tipe_nilai, created_at) VALUES (94, 1, 'lulus', '2026 - 2027', 'pretest', '2026-11-20')");
$check($block(1) === null, 'Hasil pretes yang disalin ke tabel tutorial tidak dihitung sebagai lulus tutorial (kelulusan pretes dijaga halaman)');

// ── 3. Gelombang yang sama hanya diperiksa pada tahun ajaran sekarang ───────
$current = tutorialCurrentAcademicYear($pdo);
$currentRows = static fn(int $id) => tutorialRegistrationEligibility(tutorialStudentRegistrations($pdo, $id), $current)['current'];
$check(!tutorialRegisteredInWave($currentRows(5), 'gel1'), 'Pendaftaran gel1 tahun lalu tidak menghalangi gel1 tahun ini');
$pdo->exec("INSERT INTO tutorial_registrations (id, user_id, status, tahun_ajaran, tipe_nilai, gelombang, created_at) VALUES (95, 5, 'terdaftar', '2026 - 2027', 'gel 1', 'gel1', '2026-11-20')");
$check(tutorialRegisteredInWave($currentRows(5), 'gel1') && tutorialRegisteredInWave($currentRows(5), 'Gel 1') && !tutorialRegisteredInWave($currentRows(5), 'gel2'), 'Pendaftaran gel1 tahun ini terdeteksi (tulisan gelombang disamakan)');
$check(tutorialWaveKey(' Gel 2 ') === 'gel2', 'Normalisasi gelombang');

// ── 4. Fakta menu dari data ─────────────────────────────────────────────────
$check($context(5)->fact('tutorial_peserta_periode_ini') && !$context(3)->fact('tutorial_peserta_periode_ini') && !$context(2)->fact('tutorial_peserta_periode_ini'), 'Fakta peserta periode ini: tahun ajaran sekarang saja, bukan RPL');
$check($context(3)->fact('lulus_tutorial') && $context(4)->fact('lulus_tutorial') && !$context(1)->fact('lulus_tutorial') && !$context(5)->fact('lulus_tutorial'), 'Fakta lulus tutorial');
$pdo->exec("INSERT INTO master_pretes VALUES (1,'Pretes 2026/2027','2026 - 2027','Reguler','aktif',30,30,30,30,30), (2,'Pretes RPL 2026/2027','2026 - 2027','RPL','aktif',30,30,30,30,30)");
$pdo->exec("INSERT INTO pretes_registrations VALUES (1, 1, 'Pretes 2026/2027', 'terdaftar'), (2, 2, 'Pretes 2025/2026', 'terdaftar')");
$check($context(1)->fact('pretes_terdaftar_periode_aktif') && !$context(5)->fact('pretes_terdaftar_periode_aktif') && !$context(2)->fact('pretes_terdaftar_periode_aktif'), 'Terdaftar pada periode pretes yang dibuka untuk programnya (periode lama tidak dihitung)');
$check(menuRuleVisible('mhs.sidebar.pretes_daftar', $context(5)) && !menuRuleVisible('mhs.sidebar.pretes_daftar', $context(1)), 'Daftar Pretes: tampil untuk yang belum mendaftar, hilang untuk yang sudah');
$check(menuRuleVisible('mhs.sidebar.pretes_daftar', $context(2)), 'RPL yang belum mendaftar pretes RPL melihat Daftar Pretes');
// Periode pretes khusus program lain tidak membuka pendaftaran
$pdo->exec("UPDATE master_pretes SET status = 'nonaktif' WHERE id = 1");
$check(!menuRuleVisible('mhs.sidebar.pretes_daftar', $context(5)) && menuRuleVisible('mhs.sidebar.pretes_daftar', $context(2)), 'Periode pretes khusus RPL tidak membuka Daftar Pretes untuk mahasiswa Reguler (dan sebaliknya)');

// ── 5. Pendaftaran Tutorial RPL dibuka hanya dalam jadwal periode aktif ─────
$check(!$context(2)->fact('pendaftaran_rpl_dibuka') && !$context(5)->fact('pendaftaran_rpl_dibuka'), 'Tanpa periode RPL aktif: tidak dibuka');
$pdo->exec("INSERT INTO tutorial_rpl_registration_periods (nama, gelombang, opens_at, closes_at, quota, active_slot, created_by, updated_by, created_at, updated_at)
    VALUES ('RPL', 'Gelombang 1', '2000-01-01 00:00:00', '2999-01-01 00:00:00', 10, 1, 1, 1, '2026-11-01 00:00:00', '2026-11-01 00:00:00')");
$check($context(2)->fact('pendaftaran_rpl_dibuka') && !$context(5)->fact('pendaftaran_rpl_dibuka'), 'Periode RPL dalam jadwal: dibuka hanya bagi mahasiswa RPL');
$check(menuRuleVisible('mhs.sidebar.rpl_daftar', $context(2)) && !menuRuleVisible('mhs.sidebar.rpl_daftar', $context(5)), 'Daftar Tutorial RPL: RPL saja');
$pdo->exec("UPDATE tutorial_rpl_registration_periods SET closes_at = '2001-01-01 00:00:00'");
$check(!$context(2)->fact('pendaftaran_rpl_dibuka') && !menuRuleVisible('mhs.sidebar.rpl_daftar', $context(2)), 'Periode RPL lewat jadwal: ditutup');
$pdo->exec("UPDATE tutorial_rpl_registration_periods SET closes_at = '2999-01-01 00:00:00', active_slot = NULL");
$check(!$context(2)->fact('pendaftaran_rpl_dibuka'), 'Periode RPL nonaktif: ditutup');

// ── 6. Halaman memakai penjaga ──────────────────────────────────────────────
$page = file_get_contents(__DIR__ . '/../pages/tutorial-pendaftaran.php');
$check(str_contains($page, 'tutorialRegulerRegistrationBlock($pdo, $user)') && str_contains($page, 'tutorial-registration-blocked.php')
    && strpos($page, 'tutorialRegulerRegistrationBlock') < strpos($page, '$active_gel ='), 'Halaman Pendaftaran Tutorial memeriksa program sebelum apa pun');
$check(str_contains($page, 'tutorialRegisteredInWave(') && str_contains($page, '$currentRegistrationIds') && str_contains($page, 'in_array((int)$candidate[\'id\'], $currentRegistrationIds, true)'), 'Pemeriksaan gelombang ganda & status daftar memakai tahun ajaran sekarang');
$check(str_contains(file_get_contents(__DIR__ . '/../pages/tutorial-rpl-daftar.php'), "!== 'RPL'"), 'Halaman Daftar Tutorial RPL khusus RPL');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: pendaftaran pretes & tutorial (dibuka bebas, tidak salah program, lulus pretes/tutorial dibebaskan, gelombang per tahun ajaran, periode RPL, penjaga halaman).\n";
