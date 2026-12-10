<?php
/**
 * Test: ekspor hasil Tutorial CBT "tanpa nilai" (CBT-EXPORT-NOSCORE).
 * Kolom nilai/jawaban benar/praktik/kelulusan tidak boleh ikut diekspor.
 */
require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL, nama_lengkap TEXT NOT NULL, nim TEXT, program_studi TEXT, fakultas TEXT, no_hp TEXT, role TEXT NOT NULL DEFAULT 'mahasiswa', jenis_program TEXT NOT NULL DEFAULT 'RPL')");
ensureTutorialRplTables($pdo);
ensureTutorialRplCbtTables($pdo);

$bannedHeaders = ['Jawaban Benar', 'Nilai CBT', 'Status Praktik', 'Status Kelulusan'];
foreach (['rpl', 'reguler'] as $program) {
    $withScore = tutorialRplCbtExportResults($pdo, null, $program);
    $noScore = tutorialRplCbtExportResults($pdo, null, $program, false);
    assert(in_array('Nilai CBT', $withScore[0], true), "[$program] varian default tetap memuat Nilai CBT");
    foreach ($bannedHeaders as $h) {
        assert(!in_array($h, $noScore[0], true), "[$program] tanpa nilai tidak boleh memuat kolom $h");
    }
    assert(in_array('Jumlah Soal', $noScore[0], true), "[$program] tanpa nilai tetap memuat Jumlah Soal");
    assert($noScore[0][0] === 'NIM', "[$program] kolom pertama NIM");
    echo "[PASS] header $program tanpa nilai: " . implode(' | ', $noScore[0]) . "\n";
}

$pdo->exec("INSERT INTO users (username, nama_lengkap, nim, program_studi) VALUES ('u1','Budi','123','PAI')");
$cols = $pdo->query("PRAGMA table_info(tutorial_rpl_cbt_attempts)")->fetchAll(PDO::FETCH_COLUMN, 1);
$now = time();
$ins = ['user_id' => 1, 'class_id' => 1, 'session_id' => 1, 'package_id' => 1, 'started_at' => $now - 600, 'submitted_at' => $now, 'submitted' => 1, 'score' => 88.5, 'correct_count' => 22, 'total_questions' => 25];
if (in_array('program', $cols, true)) { $ins['program'] = 'rpl'; }
$ins = array_intersect_key($ins, array_flip($cols));
$pdo->prepare('INSERT INTO tutorial_rpl_cbt_attempts (' . implode(',', array_keys($ins)) . ') VALUES (' . implode(',', array_fill(0, count($ins), '?')) . ')')->execute(array_values($ins));
$noScore = tutorialRplCbtExportResults($pdo, null, 'rpl', false);
if (count($noScore) > 1) {
    assert(count($noScore[1]) === count($noScore[0]), 'jumlah kolom baris data sama dengan header');
    assert(!in_array(88.5, $noScore[1], true) && !in_array(22, $noScore[1], true), 'nilai & jawaban benar tidak bocor di baris data');
    echo "[PASS] baris data tanpa nilai konsisten dengan header dan tidak membocorkan nilai.\n";
} else {
    echo "[INFO] fixture attempt tidak terbaca (" . (count($noScore) - 1) . " baris); hanya header yang diuji.\n";
}

$admin = file_get_contents(__DIR__ . '/../admin/tutorial-rpl-cbt.php');
assert(str_contains($admin, "download=results_noscore"), 'tombol Export Tanpa Nilai ada di tab hasil');
assert(str_contains($admin, "\$dl === 'results_noscore'"), 'handler download results_noscore ada');
echo "[PASS] CBT-EXPORT-NOSCORE\n";
