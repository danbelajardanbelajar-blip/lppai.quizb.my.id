<?php
declare(strict_types=1);

/**
 * Verifikasi duplikasi penuh CBT Tutorial RPL -> Tutorial Reguler beserta isolasi data & sidebar.
 */

$errors = [];
$check = static function (bool $cond, string $msg) use (&$errors): void {
    if (!$cond) {
        $errors[] = $msg;
    }
};

// 1. Wrapper files Tutorial Reguler CBT
foreach ([
    __DIR__ . '/../admin/tutorial-cbt.php',
    __DIR__ . '/../admin/tutorial-cbt-review.php',
    __DIR__ . '/../pages/tutorial-cbt.php',
] as $f) {
    $check(is_file($f), 'File wrapper harus ada: ' . basename($f));
    $src = is_file($f) ? (string)file_get_contents($f) : '';
    $check(str_contains($src, "TUTORIAL_CBT_PROGRAM") && str_contains($src, "'reguler'"), basename($f) . " harus mendefinisikan TUTORIAL_CBT_PROGRAM = 'reguler'.");
}

// 2. Sidebar Tutorial Reguler memuat menu Ujian Tulis Tutorial (CBT)
if (!defined('BASE_URL')) define('BASE_URL', '');
if (!defined('APP_NAME')) define('APP_NAME', 'LPPAI Corner');
if (!function_exists('getDBConnection')) {
    function getDBConnection() { return new PDO('sqlite::memory:'); }
}

global $currentUser;
$currentUser = ['id' => 1, 'role' => 'admin', 'nama_lengkap' => 'Admin'];
$_SERVER['PHP_SELF'] = '/admin/tutorial-cbt.php';
$_GET = [];
ob_start();
include __DIR__ . '/../includes/sidebar.php';
$sidebarHtml = (string)ob_get_clean();

$check(str_contains($sidebarHtml, '/admin/tutorial-cbt.php'), 'Sidebar Tutorial Reguler harus memuat tautan /admin/tutorial-cbt.php.');
$check(str_contains($sidebarHtml, 'nav-group open" data-group="admin-tutorial"'), 'Halaman tutorial-cbt.php harus membuka grup admin-tutorial.');
$check(!str_contains($sidebarHtml, 'nav-group open" data-group="admin-tutorial-rpl"'), 'Halaman tutorial-cbt.php tidak boleh membuka grup admin-tutorial-rpl.');

// 3. Verifikasi label dinamis & aturan kelulusan Tutorial Reguler (CBT + 5 komponen praktik >= 70)
$cbtMainSrc = (string)file_get_contents(__DIR__ . '/../admin/tutorial-rpl-cbt.php');
foreach ([
    'LPPAI / CBT TUTORIAL RPL',
    'REKAPITULASI HASIL UJIAN CBT TUTORIAL RPL',
    'Koordinator Tutorial RPL LPPAI',
    'Live Monitoring CBT Tutorial RPL',
    'Belum ada mahasiswa yang memulai CBT Tutorial RPL.',
] as $leakedLabel) {
    $check(!str_contains($cbtMainSrc, $leakedLabel), "admin/tutorial-rpl-cbt.php tidak boleh menyisakan label statis '{$leakedLabel}'.");
}
$check(str_contains($cbtMainSrc, 'tutorialCbtEvaluateGraduation('), 'admin/tutorial-rpl-cbt.php harus memakai tutorialCbtEvaluateGraduation().');

$engineSrc = (string)file_get_contents(__DIR__ . '/../includes/tutorial-rpl-cbt-engine.php');
$helperSrc = (string)file_get_contents(__DIR__ . '/../includes/tutorial-rpl-helper.php');
$check(str_contains($engineSrc, 'tutorialCbtSyncRegulerUtScore('), 'tutorial-rpl-cbt-engine.php harus memanggil tutorialCbtSyncRegulerUtScore() saat submit.');
$check(str_contains($helperSrc, 'function tutorialCbtSyncRegulerUtScore('), 'tutorial-rpl-helper.php harus mendefinisikan tutorialCbtSyncRegulerUtScore().');
$check(str_contains($helperSrc, 'function tutorialRegulerGetStudentMembership('), 'tutorial-rpl-helper.php harus mendefinisikan tutorialRegulerGetStudentMembership().');
$dashboardSrc = (string)file_get_contents(__DIR__ . '/../pages/dashboard.php');
$check(str_contains($dashboardSrc, 'dashboard-tutorial-reguler-cbt') && str_contains($dashboardSrc, '/tutorial-cbt.php'), 'pages/dashboard.php harus menampilkan kartu & tautan /tutorial-cbt.php untuk Tutorial Reguler.');

require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';

$gradRpl = tutorialCbtEvaluateGraduation(75.0, 70.0, 'rpl', null);
$check($gradRpl['passed'] === true && $gradRpl['practice_required'] === false, 'Tutorial RPL cukup lulus CBT (>= 70).');

$gradRegNoPractice = tutorialCbtEvaluateGraduation(85.0, 70.0, 'reguler', []);
$check($gradRegNoPractice['passed'] === false && $gradRegNoPractice['cbt_passed'] === true && $gradRegNoPractice['practice_passed'] === false, 'Tutorial Reguler dengan CBT lulus tetapi nilai praktik kosong tidak boleh lulus.');

$gradRegLowPractice = tutorialCbtEvaluateGraduation(85.0, 70.0, 'reguler', [
    'nilai_thaharah' => 80,
    'nilai_shalat' => 65,
    'nilai_surat_pendek' => 80,
    'nilai_amaliyah' => 80,
    'nilai_jenazah' => 80,
]);
$check($gradRegLowPractice['passed'] === false, 'Tutorial Reguler dengan salah satu nilai praktik < 70 tidak boleh lulus.');

$gradRegPass = tutorialCbtEvaluateGraduation(70.0, 70.0, 'reguler', [
    'nilai_thaharah' => 70,
    'nilai_shalat' => 75,
    'nilai_surat_pendek' => 80,
    'nilai_amaliyah' => 85,
    'nilai_jenazah' => 90,
]);
$check($gradRegPass['passed'] === true && $gradRegPass['practice_passed'] === true, 'Tutorial Reguler lulus jika CBT >= 70 dan seluruh 5 praktik >= 70.');

// 4. Isolasi program_scope pada helper CBT
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE tutorial_rpl_cbt_packages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT, name TEXT, description TEXT,
    duration_minutes INTEGER DEFAULT 90, question_count INTEGER DEFAULT 25, is_active INTEGER DEFAULT 1
)");
$pdo->exec("CREATE TABLE tutorial_rpl_cbt_questions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    package_id INTEGER, category TEXT, question_text TEXT, is_active INTEGER DEFAULT 1
)");
$pdo->exec("CREATE TABLE tutorial_rpl_cbt_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT, title TEXT, description TEXT, package_ids_json TEXT, category_quotas_json TEXT,
    camera_mode TEXT, duration_minutes INTEGER, scoring_method TEXT, passing_grade REAL,
    start_time TEXT, end_time TEXT, token TEXT, token_required INTEGER, shuffle_on_violation INTEGER,
    is_active INTEGER DEFAULT 1, mode TEXT DEFAULT 'resmi', max_attempts INTEGER DEFAULT 1, exam_open INTEGER DEFAULT 1
)");

$rplPkgId = tutorialRplCbtSavePackage($pdo, ['code' => 'PKT-RPL', 'name' => 'Paket RPL']);
$regPkgId = tutorialRplCbtSavePackage($pdo, ['code' => 'PKT-REG', 'name' => 'Paket Reguler', 'program_scope' => 'reguler']);

$rplPkgs = tutorialRplCbtGetPackages($pdo, null);
$regPkgs = tutorialRplCbtGetPackages($pdo, 'reguler');
$check(count($rplPkgs) === 1 && $rplPkgs[0]['code'] === 'PKT-RPL', 'Paket RPL tidak boleh tercampur paket Reguler.');
$check(count($regPkgs) === 1 && $regPkgs[0]['code'] === 'PKT-REG', 'Paket Reguler hanya mengambil paket program_scope=reguler.');

$rplSesId = tutorialRplCbtSaveSession($pdo, ['title' => 'Sesi RPL', 'package_ids' => [$rplPkgId]]);
$regSesId = tutorialRplCbtSaveSession($pdo, ['title' => 'Sesi Reguler', 'package_ids' => [$regPkgId], 'program_scope' => 'reguler']);

$rplSess = tutorialRplCbtGetSessions($pdo, null);
$regSess = tutorialRplCbtGetSessions($pdo, 'reguler');
$check(count($rplSess) === 1 && $rplSess[0]['title'] === 'Sesi RPL', 'Sesi RPL tidak boleh tercampur sesi Reguler.');
$check(count($regSess) === 1 && $regSess[0]['title'] === 'Sesi Reguler', 'Sesi Reguler hanya mengambil sesi program_scope=reguler.');

if ($errors) {
    fwrite(STDERR, "FAILED:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}

echo "OK: tutorial-reguler-cbt-duplication-test\n";
