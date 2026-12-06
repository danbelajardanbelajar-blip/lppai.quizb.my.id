<?php
/** Laporan CBT Tutorial RPL tidak boleh memuat pengerjaan sesi Reguler (dan sebaliknya tetap terpisah). */
require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';
$fail = [];
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, nama_lengkap TEXT, nim TEXT, program_studi TEXT, jenis_program TEXT);
CREATE TABLE tutorial_rpl_cbt_sessions (id INTEGER PRIMARY KEY, program_scope TEXT);
CREATE TABLE tutorial_rpl_cbt_attempts (id INTEGER PRIMARY KEY, user_id INT, session_id INT, submitted_at INT, deadline_at INT, score REAL, best_score REAL, class_id INT);
INSERT INTO users VALUES (1,'Rina','1','PGSD','RPL'),(2,'Hakim','2','PGSD','Reguler');
INSERT INTO tutorial_rpl_cbt_sessions VALUES (3,NULL),(4,'reguler'),(5,'rpl');
INSERT INTO tutorial_rpl_cbt_attempts VALUES (1,1,3,1,1,90,NULL,1),(2,2,4,1,1,80,NULL,1),(3,1,5,1,1,70,NULL,1),(4,2,NULL,1,1,60,NULL,1);");
$filters = ['status_filter' => '', 'pass_filter' => '', 'group_filter' => '', 'keyword' => '', 'package_filter' => '', 'session_filter' => '', 'result_filter' => ''];
$ids = static function (?string $program) use ($pdo, $filters) {
    [$w, $p] = tutorialRplCbtResultWhere($filters, time(), 70.0, false, $program);
    $st = $pdo->prepare("SELECT a.id FROM tutorial_rpl_cbt_attempts a JOIN users u ON u.id = a.user_id $w ORDER BY a.id");
    $st->execute($p);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
};
if ($ids(null) !== [1, 3, 4]) $fail[] = 'RPL harus memuat sesi RPL/umum, bukan sesi Reguler: ' . json_encode($ids(null));
if ($ids('reguler') !== [2, 4]) $fail[] = 'Reguler tetap difilter menurut program mahasiswa: ' . json_encode($ids('reguler'));
if ($fail) { echo "FAIL:\n - " . implode("\n - ", $fail) . "\n"; exit(1); }
echo "PASS: laporan CBT Tutorial RPL tidak memuat sesi Reguler.\n";
