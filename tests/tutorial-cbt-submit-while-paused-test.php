<?php
/** Test: submit Tutorial CBT tidak boleh terblokir oleh jeda pengawasan atau revision basi. */
if (session_status() === PHP_SESSION_NONE) $_SESSION = [];
require_once __DIR__ . '/../includes/tutorial-rpl-cbt-engine.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) $failures[] = $label; };
$throws = static function (callable $fn, string $needle) : bool {
    try { $fn(); } catch (Throwable $e) { return str_contains($e->getMessage(), $needle); }
    return false;
};

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, nama_lengkap TEXT, nim TEXT, no_hp TEXT, jenis_program TEXT, foto TEXT)");
ensureTutorialRplTables($pdo); ensureTutorialRplCbtProctoringTables($pdo); ensureTutorialRplCbtProgramScopeColumns($pdo);
$pdo->exec("INSERT INTO users (id, username, role, nama_lengkap, nim, jenis_program) VALUES (201,'m','mahasiswa','A','1','RPL'), (202,'n','mahasiswa','B','2','RPL');
 INSERT INTO tutorial_rpl_classes (id,nama_kelompok,periode,gelombang,dosen_id,dosen_nama,is_active) VALUES (10,'K','2026','G1',10,'D',1);
 INSERT INTO tutorial_rpl_members (id,class_id,user_id) VALUES (50,10,201), (51,10,202)");
$pdo->exec("UPDATE tutorial_rpl_cbt_packages SET question_count = 5 WHERE id = 1");
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET token_required=0,camera_mode='tidak_aktif',duration_minutes=30,exam_open=1,is_active=1,mode='resmi',start_time=NULL,end_time=NULL WHERE id=1");
$now = 1700000000; $c = 10;
$interrupt = static fn(int $u, int $rev, int $at) => tutorialRplCbtChange($pdo, $u, $c, 'interrupt',
    ['event_id' => 'evt_' . $u . '_' . $at, 'reason' => 'page_hidden', 'position' => 2, 'revision' => $rev, 'pending' => []], $at);

// 1. Submit saat server masih jeda berhasil.
tutorialRplCbtStart($pdo, 201, $c, $now, null, false, 1);
tutorialRplCbtChange($pdo, 201, $c, 'save', ['position' => 1, 'answer' => 'A', 'revision' => 0], $now + 5);
$interrupt(201, 0, $now + 10);
$res = tutorialRplCbtChange($pdo, 201, $c, 'submit', ['revision' => 1], $now + 20);
$check($res['attempt']['submitted'] === true, 'Submit saat jeda berhasil');

// 2. Submit dengan revision basi berhasil.
tutorialRplCbtStart($pdo, 202, $c, $now, null, false, 1);
$interrupt(202, 0, $now + 10);
tutorialRplCbtChange($pdo, 202, $c, 'resume', [], $now + 30);
$res = tutorialRplCbtChange($pdo, 202, $c, 'submit', ['revision' => 0], $now + 40);
$check($res['attempt']['submitted'] === true, 'Submit dengan revision basi berhasil');

// 3. Aksi save tetap diblokir saat jeda / revision basi (perilaku lama dipertahankan).
$pdo->exec("DELETE FROM tutorial_rpl_cbt_items WHERE attempt_id IN (SELECT id FROM tutorial_rpl_cbt_attempts WHERE user_id = 201)");
$pdo->exec("DELETE FROM tutorial_rpl_cbt_attempts WHERE user_id = 201");
tutorialRplCbtStart($pdo, 201, $c, $now + 100, null, false, 1);
$interrupt(201, 0, $now + 110);
$check($throws(fn() => tutorialRplCbtChange($pdo, 201, $c, 'save', ['position' => 1, 'answer' => 'A', 'revision' => 1], $now + 120), 'dijeda'), 'Save saat jeda tetap ditolak');

if ($failures) { fwrite(STDERR, "GAGAL:\n- " . implode("\n- ", $failures) . "\n"); exit(1); }
echo "tutorial-cbt-submit-while-paused-test OK\n";
