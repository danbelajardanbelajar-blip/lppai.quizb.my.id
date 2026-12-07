<?php
/**
 * Test: Tombol "Coba Lagi" di dashboard hanya untuk peserta tutorial aktif (Reguler & RPL)
 * yang nilai CBT resminya < 70 dan sesi mengizinkan percobaan ulang.
 */
if (session_status() === PHP_SESSION_NONE) $_SESSION = [];
require_once __DIR__ . '/../includes/tutorial-rpl-cbt-engine.php';
require_once __DIR__ . '/../includes/tutorial-membership.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec("
    CREATE TABLE users (
        id INTEGER PRIMARY KEY, username TEXT, role TEXT, nama_lengkap TEXT,
        nim TEXT, no_hp TEXT, jenis_program TEXT, foto TEXT
    );
    CREATE TABLE tutorial_classes (
        id INTEGER PRIMARY KEY, nama_kelas TEXT, dosen_pengampu TEXT,
        hari TEXT, jam TEXT, ruangan TEXT, gelombang TEXT, semester TEXT
    );
    CREATE TABLE tutorial_registrations (
        id INTEGER PRIMARY KEY, user_id INTEGER, tutorial_class_id INTEGER,
        tahun_ajaran TEXT, gelombang TEXT, hari_pilihan TEXT, tipe_nilai TEXT,
        nomor_sertifikat TEXT, status TEXT DEFAULT 'terdaftar',
        status_lulus TEXT DEFAULT 'proses', nilai_akhir REAL,
        nilai_thaharah REAL, nilai_shalat REAL, nilai_surat_pendek REAL,
        nilai_amaliyah REAL, nilai_jenazah REAL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE pretes_registrations (
        id INTEGER PRIMARY KEY, user_id INTEGER, periode TEXT, status_lulus TEXT
    );
    CREATE TABLE pretes_results (
        id INTEGER PRIMARY KEY, user_id INTEGER, registration_id INTEGER, status_lulus TEXT
    );
");
ensureTutorialRplTables($pdo);
ensureTutorialRplCbtProctoringTables($pdo);
ensureTutorialRplCbtProgramScopeColumns($pdo);

$curYearNum = (int)tutorialCurrentAcademicYear($pdo)['year'];
$currentYear = $curYearNum . '/' . ($curYearNum + 1);
$pdo->exec("
    INSERT INTO users (id, username, role, nama_lengkap, nim, no_hp, jenis_program) VALUES
        (10, 'dosen1', 'dosen', 'Dr. Zaid', '0010', '0812', 'Reguler'),
        (201, 'mhs201', 'mahasiswa', 'RPL Aktif', '202601', '0813', 'RPL'),
        (202, 'mhs202', 'mahasiswa', 'RPL Nonaktif', '202602', '0814', 'RPL'),
        (301, 'mhs301', 'mahasiswa', 'Reguler Aktif', '202603', '0815', 'Reguler'),
        (302, 'mhs302', 'mahasiswa', 'Reguler Mengundurkan', '202604', '0816', 'Reguler');
    INSERT INTO tutorial_rpl_classes (id, nama_kelompok, periode, gelombang, dosen_id, dosen_nama, is_active) VALUES
        (10, 'Kelompok RPL Aktif', '2026/2027', 'Gelombang 1', 10, 'Dr. Zaid', 1),
        (11, 'Kelompok RPL Nonaktif', '2025/2026', 'Gelombang 1', 10, 'Dr. Zaid', 0);
    INSERT INTO tutorial_rpl_members (id, class_id, user_id) VALUES
        (50, 10, 201),
        (51, 11, 202);
    INSERT INTO tutorial_classes (id, nama_kelas, dosen_pengampu, hari, jam, ruangan, gelombang, semester) VALUES
        (20, 'Kelas Kamis D', 'Dr. Zainul', 'Kamis', '13.00', 'R.1', 'gel1', " . $pdo->quote($currentYear) . ");
    INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, tahun_ajaran, gelombang, hari_pilihan, status, status_lulus) VALUES
        (60, 301, 20, " . $pdo->quote($currentYear) . ", 'gel1', 'Kamis', 'terdaftar', 'proses'),
        (61, 302, 20, " . $pdo->quote($currentYear) . ", 'gel1', 'Kamis', 'mengundurkan_diri', 'proses');
");

$pdo->exec("UPDATE tutorial_rpl_cbt_packages SET question_count = 5 WHERE id = 1");
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET token_required = 0, camera_mode = 'tidak_aktif', duration_minutes = 30,
    passing_grade = 70.0, exam_open = 1, is_active = 1, mode = 'resmi', start_time = NULL, end_time = NULL,
    allow_retake = 1, max_attempts = 3 WHERE id = 1");

$now = 1700000000;
$takeExam = static function (int $userId, int $classId, int $correct, int $at) use ($pdo): array {
    $started = tutorialRplCbtStart($pdo, $userId, $classId, $at, null, false, 1);
    $attemptId = (int)$started['attempt']['id'];
    $items = $pdo->prepare('SELECT position, correct_answer FROM tutorial_rpl_cbt_items WHERE attempt_id = ? ORDER BY position');
    $items->execute([$attemptId]);
    foreach ($items->fetchAll() as $i => $item) {
        $answer = $i < $correct ? $item['correct_answer'] : ($item['correct_answer'] === 'A' ? 'B' : 'A');
        tutorialRplCbtChange($pdo, $userId, $classId, 'save', ['position' => (int)$item['position'], 'answer' => $answer, 'revision' => 0], $at + 10 + $i);
    }
    return tutorialRplCbtChange($pdo, $userId, $classId, 'submit', ['revision' => 0], $at + 60);
};

$userRplAktif = ['id' => 201, 'role' => 'mahasiswa', 'jenis_program' => 'RPL'];
$userRplNonaktif = ['id' => 202, 'role' => 'mahasiswa', 'jenis_program' => 'RPL'];
$userRegAktif = ['id' => 301, 'role' => 'mahasiswa', 'jenis_program' => 'Reguler'];
$userRegMundur = ['id' => 302, 'role' => 'mahasiswa', 'jenis_program' => 'Reguler'];

// 1. Belum submit: tidak boleh tampil tombol Coba Lagi
$check(!tutorialCbtDashboardRetakeState($pdo, $userRplAktif, 'rpl', null, null, $now)['can_retake'], 'RPL belum submit: can_retake false');
$check(!tutorialCbtDashboardRetakeState($pdo, $userRegAktif, 'reguler', null, null, $now)['can_retake'], 'Reguler belum submit: can_retake false');

// 2. Submit nilai < 70 (3/5 = 60.0): peserta aktif boleh mengulang
$takeExam(201, 10, 3, $now);
$takeExam(301, 20, 3, $now);
$takeExam(202, 11, 2, $now);
$takeExam(302, 20, 2, $now);

$rplState = tutorialCbtDashboardRetakeState($pdo, $userRplAktif, 'rpl', null, null, $now + 100);
$check($rplState['can_retake'] && (float)$rplState['score'] === 60.0 && $rplState['retake']['next_attempt_no'] === 2, 'RPL aktif nilai 60: can_retake true');

$regState = tutorialCbtDashboardRetakeState($pdo, $userRegAktif, 'reguler', null, null, $now + 100);
$check($regState['can_retake'] && (float)$regState['score'] === 60.0 && $regState['retake']['next_attempt_no'] === 2, 'Reguler aktif nilai 60: can_retake true');

// 3. Peserta nonaktif / mengundurkan diri / salah program / bukan mahasiswa: tidak boleh tampil
$check(!tutorialCbtDashboardRetakeState($pdo, $userRplNonaktif, 'rpl', null, null, $now + 100)['can_retake'], 'RPL kelas nonaktif: can_retake false');
$check(!tutorialCbtDashboardRetakeState($pdo, $userRegMundur, 'reguler', null, null, $now + 100)['can_retake'], 'Reguler mengundurkan diri: can_retake false');
$check(!tutorialCbtDashboardRetakeState($pdo, $userRplAktif, 'reguler', null, null, $now + 100)['can_retake'], 'RPL dicek sebagai reguler: can_retake false');
$check(!tutorialCbtDashboardRetakeState($pdo, ['id' => 201, 'role' => 'admin', 'jenis_program' => 'RPL'], 'rpl', null, null, $now + 100)['can_retake'], 'Bukan role mahasiswa: can_retake false');

// 4. Sesi ditutup / allow_retake = 0: tidak boleh tampil tombol
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 0 WHERE id = 1");
$closedState = tutorialCbtDashboardRetakeState($pdo, $userRegAktif, 'reguler', null, null, $now + 120);
$check(!$closedState['can_retake'] && !empty($closedState['retake']['policy_ok']), 'Ujian ditutup: can_retake false tetapi policy_ok true');

$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 1 WHERE id = 1");

// 5. Nilai >= 70 (4/5 = 80.0): tidak boleh tampil tombol Coba Lagi
tutorialRplCbtPrepareRetake($pdo, 301, 20, $now + 150);
$takeExam(301, 20, 4, $now + 200);
$passedState = tutorialCbtDashboardRetakeState($pdo, $userRegAktif, 'reguler', null, null, $now + 300);
$check(!$passedState['can_retake'] && (float)$passedState['score'] === 80.0, 'Reguler lulus (>= 70): can_retake false');

// 6. Pemeriksaan kode dashboard.php dan tutorial-rpl-cbt.php
$dashSrc = file_get_contents(__DIR__ . '/../pages/dashboard.php') ?: '';
$cbtSrc = file_get_contents(__DIR__ . '/../pages/tutorial-rpl-cbt.php') ?: '';
$check(str_contains($dashSrc, 'dashboard-tutorial-reguler-cbt') && str_contains($dashSrc, 'dashboard-tutorial-rpl-cbt'), 'Dashboard punya kartu Reguler & RPL CBT');
$check(str_contains($dashSrc, "action\" value=\"prepare_retake\"") && str_contains($cbtSrc, "=== 'prepare_retake'"), 'Form prepare_retake terhubung dengan handler POST di tutorial-rpl-cbt.php');

if ($failures) {
    fwrite(STDERR, "FAIL:\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "PASS: Tombol Coba Lagi di dashboard hanya tampil bagi peserta tutorial aktif (Reguler & RPL) dengan nilai CBT < 70 dan izin ulang aktif.\n";
