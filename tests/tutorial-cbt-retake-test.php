<?php
/**
 * Test: CBT Tutorial resmi — "Perbolehkan mencoba kembali" (sesi allow_retake).
 * Kebijakan: hanya bila nilai terbaik < KKM, dibatasi max_attempts (0 = tanpa batas, termasuk pengerjaan
 * pertama), nilai resmi = nilai tertinggi, percobaan lama diarsipkan beserta butir soalnya.
 */
if (session_status() === PHP_SESSION_NONE) $_SESSION = [];
require_once __DIR__ . '/../includes/tutorial-rpl-cbt-engine.php';

$failures = [];
$check = static function (bool $ok, string $label) use (&$failures): void {
    if (!$ok) $failures[] = $label;
};
$throws = static function (callable $fn, string $needle = ''): bool {
    try {
        $fn();
    } catch (Throwable $e) {
        return $needle === '' || str_contains($e->getMessage(), $needle);
    }
    return false;
};

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, nama_lengkap TEXT, nim TEXT, no_hp TEXT, jenis_program TEXT, foto TEXT)");
ensureTutorialRplTables($pdo);
ensureTutorialRplCbtProctoringTables($pdo);
ensureTutorialRplCbtProgramScopeColumns($pdo);
$pdo->exec("
    INSERT INTO users (id, username, role, nama_lengkap, nim, no_hp, jenis_program) VALUES
        (10, 'dosen1', 'dosen', 'Dr. Zaid', '0010', '0812', 'Reguler'),
        (201, 'mhs201', 'mahasiswa', 'Ahmad RPL', '202601', '0813', 'RPL'),
        (202, 'mhs202', 'mahasiswa', 'Budi RPL', '202602', '0814', 'RPL');
    INSERT INTO tutorial_rpl_classes (id, nama_kelompok, periode, gelombang, dosen_id, dosen_nama, is_active)
        VALUES (10, 'Kelompok A', '2026/2027', 'Gelombang 1', 10, 'Dr. Zaid', 1);
    INSERT INTO tutorial_rpl_members (id, class_id, user_id) VALUES (50, 10, 201), (51, 10, 202);
");
$pdo->exec("UPDATE tutorial_rpl_cbt_packages SET question_count = 5 WHERE id = 1");
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET token_required = 0, camera_mode = 'tidak_aktif', duration_minutes = 30,
    passing_grade = 75.0, exam_open = 1, is_active = 1, mode = 'resmi', start_time = NULL, end_time = NULL, allow_retake = 0, max_attempts = 1 WHERE id = 1");

$now = 1700000000;
$classId = 10;
/** Jawab $correct soal dengan benar dan sisanya salah, lalu kumpulkan. Mengembalikan state publik. */
$takeExam = static function (int $userId, int $correct, int $at) use ($pdo, $classId): array {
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
$member = static fn(int $userId) => $pdo->query("SELECT nilai_ujian_tulis, status_lulus FROM tutorial_rpl_members WHERE user_id = $userId")->fetch();
$active = static fn(int $userId) => $pdo->query("SELECT * FROM tutorial_rpl_cbt_attempts WHERE user_id = $userId AND class_id = 10")->fetch();
$archiveCount = static fn(int $userId) => (int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_attempt_archive WHERE user_id = $userId")->fetchColumn();

// ── 1. Tanpa izin mencoba kembali: perilaku lama (1× pengerjaan) ───────────────
$res = $takeExam(201, 2, $now); // 2/5 = 40
$check($res['attempt']['submitted'] && (float)$res['attempt']['score'] === 40.0 && $res['attempt']['retake'] === null, 'Sesi tanpa izin: hasil tanpa info percobaan ulang');
$check($throws(fn() => tutorialRplCbtPrepareRetake($pdo, 201, $classId, $now + 100), 'tidak mengizinkan'), 'Sesi tanpa izin: Coba Lagi ditolak');
$again = tutorialRplCbtStart($pdo, 201, $classId, $now + 120, null, false, 1);
$check($again['attempt']['submitted'] && (int)$again['attempt']['id'] === (int)$res['attempt']['id'], 'Sesi tanpa izin: Mulai Ujian tetap mengembalikan attempt yang sama');

// ── 2. Admin mengizinkan mencoba kembali (maks 3× total) ─────────────────────
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET allow_retake = 1, max_attempts = 3 WHERE id = 1");
$state = tutorialRplCbtState($pdo, 201, $classId, $now + 200);
$retake = $state['attempt']['retake'];
$check($retake !== null && $retake['allowed'] && $retake['attempt_no'] === 1 && $retake['next_attempt_no'] === 2 && $retake['remaining'] === 2
    && (float)$retake['best_score'] === 40.0 && (float)$retake['passing_grade'] === 75.0 && count($retake['history']) === 1, 'Info percobaan ulang: diizinkan, ke-2 dari 3, nilai terbaik 40');
$check((float)$member(201)['nilai_ujian_tulis'] === 40.0, 'Nilai percobaan pertama tersinkron ke anggota');

$prepared = tutorialRplCbtPrepareRetake($pdo, 201, $classId, $now + 210);
$check($prepared['pending'] && (int)$active(201)['retake_requested_at'] === $now + 210, 'Coba Lagi menandai attempt');
$state = tutorialRplCbtState($pdo, 201, $classId, $now + 220);
$check($state['attempt'] === null && ($state['retake_pending']['next_attempt_no'] ?? 0) === 2 && empty($state['available_sessions']), 'State setelah Coba Lagi: layar mulai percobaan ke-2 (tanpa pilihan sesi)');
$check($archiveCount(201) === 0 && (int)$active(201)['submitted'] === 1, 'Belum ada yang diarsipkan sebelum Mulai Ujian (hasil lama tetap terlihat admin)');

// Percobaan ke-2 lebih buruk: nilai resmi tetap tertinggi
$firstId = (int)$active(201)['id'];
$pdo->prepare('INSERT INTO tutorial_rpl_cbt_interruptions (attempt_id, revision, paused_at, resume_position) VALUES (?, 0, NULL, 1)')->execute([$firstId]);
$res2 = $takeExam(201, 1, $now + 300); // 1/5 = 20
$row2 = $active(201);
$check((int)$row2['attempt_no'] === 2 && (int)$row2['id'] !== $firstId && $row2['retake_requested_at'] === null, 'Percobaan ke-2 tersimpan sebagai baris aktif baru');
$check((float)$row2['score'] === 20.0 && (float)$row2['best_score'] === 40.0, 'Nilai percobaan ke-2 = 20, nilai resmi (best_score) tetap 40');
$check((float)$member(201)['nilai_ujian_tulis'] === 40.0, 'Anggota tetap memakai nilai tertinggi (40)');
$arc = $pdo->query("SELECT * FROM tutorial_rpl_cbt_attempt_archive WHERE user_id = 201")->fetchAll();
$check(count($arc) === 1 && (int)$arc[0]['id'] === $firstId && (int)$arc[0]['attempt_no'] === 1 && (float)$arc[0]['score'] === 40.0, 'Percobaan ke-1 diarsipkan dengan nomor & nilainya');
$check((int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_archive_items WHERE archive_id = $firstId")->fetchColumn() === 5
    && (int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_items WHERE attempt_id = $firstId")->fetchColumn() === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_interruptions WHERE attempt_id = $firstId")->fetchColumn() === 0, 'Butir soal ke-1 ikut diarsipkan; butir & status jeda lama dibersihkan');
$check($res2['attempt']['retake']['allowed'] && $res2['attempt']['retake']['remaining'] === 1 && count($res2['attempt']['retake']['history']) === 2, 'Setelah ke-2: masih boleh 1 kali lagi, riwayat 2 percobaan');

// Percobaan ke-3 lulus KKM
tutorialRplCbtPrepareRetake($pdo, 201, $classId, $now + 400);
$res3 = $takeExam(201, 4, $now + 500); // 4/5 = 80
$row3 = $active(201);
$check((int)$row3['attempt_no'] === 3 && (float)$row3['best_score'] === 80.0 && (float)$member(201)['nilai_ujian_tulis'] === 80.0 && $archiveCount(201) === 2, 'Percobaan ke-3 = 80 menjadi nilai resmi');
$r3 = $res3['attempt']['retake'];
$check(!$r3['allowed'] && $r3['passed'] && str_contains($r3['reason'], 'KKM'), 'Sudah mencapai KKM: tidak boleh mengulang lagi');
$check($throws(fn() => tutorialRplCbtPrepareRetake($pdo, 201, $classId, $now + 600), 'KKM'), 'Coba Lagi ditolak setelah lulus KKM');
$check(tutorialCbtOfficialScore($row3) === 80.0 && tutorialCbtOfficialScore(['score' => '55.5']) === 55.5 && tutorialCbtOfficialScore([]) === null, 'tutorialCbtOfficialScore memakai best_score lalu score');

// ── 3. Jatah habis, ujian ditutup, izin dicabut ──────────────────────────────
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET max_attempts = 2 WHERE id = 1");
$takeExam(202, 1, $now); // 20
tutorialRplCbtPrepareRetake($pdo, 202, $classId, $now + 100);
$res = $takeExam(202, 2, $now + 200); // 40
$check(!$res['attempt']['retake']['allowed'] && str_contains($res['attempt']['retake']['reason'], 'Batas 2 kali') && $res['attempt']['retake']['remaining'] === 0, 'Jatah 2× habis: tidak boleh mengulang');

$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET max_attempts = 0 WHERE id = 1");
$check(tutorialRplCbtState($pdo, 202, $classId, $now + 300)['attempt']['retake']['allowed'] === true
    && tutorialRplCbtState($pdo, 202, $classId, $now + 300)['attempt']['retake']['remaining'] === null, 'Batas 0 = tanpa batas');

$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 0 WHERE id = 1");
$closed = tutorialRplCbtState($pdo, 202, $classId, $now + 310)['attempt']['retake'];
$check($closed['policy_ok'] && !$closed['allowed'] && str_contains($closed['reason'], 'ditutup'), 'Ujian ditutup admin: Coba Lagi belum tersedia');
$check($throws(fn() => tutorialRplCbtPrepareRetake($pdo, 202, $classId, $now + 320), 'ditutup'), 'Coba Lagi ditolak saat ujian ditutup');

$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 1 WHERE id = 1");
tutorialRplCbtPrepareRetake($pdo, 202, $classId, $now + 330);
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 0 WHERE id = 1");
$before = $active(202);
$check($throws(fn() => tutorialRplCbtStart($pdo, 202, $classId, $now + 340, null, false, 1), 'ditutup'), 'Mulai percobaan ditolak saat ujian ditutup');
$after = $active(202);
$check((int)$after['id'] === (int)$before['id'] && $archiveCount(202) === 1 && (int)$pdo->query('SELECT COUNT(*) FROM tutorial_rpl_cbt_items WHERE attempt_id = ' . (int)$before['id'])->fetchColumn() === 5,
    'Gagal mulai: transaksi dibatalkan, attempt & butir soal tetap utuh');

$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET exam_open = 1, end_time = '2020-01-01 00:00' WHERE id = 1");
$check(str_contains(tutorialRplCbtState($pdo, 201, $classId, $now)['attempt']['retake']['reason'] ?? '', 'KKM'), 'Pesan KKM diutamakan di atas jadwal');
$pending = tutorialRplCbtState($pdo, 202, $classId, $now + 350);
$check($pending['attempt'] === null && isset($pending['retake_pending']), 'Masih menunggu Mulai Ujian walau jadwal sesi lewat (Mulai akan menolak dengan pesan jadwal)');
$check($throws(fn() => tutorialRplCbtStart($pdo, 202, $classId, $now + 360, null, false, 1), 'telah ditutup'), 'Mulai percobaan ditolak setelah jadwal tutup');
$pdo->exec("UPDATE tutorial_rpl_cbt_sessions SET end_time = NULL, allow_retake = 0 WHERE id = 1");
$revoked = tutorialRplCbtState($pdo, 202, $classId, $now + 370);
$check($revoked['attempt'] !== null && $revoked['attempt']['submitted'] && $revoked['attempt']['retake'] === null && $active(202)['retake_requested_at'] === null,
    'Izin dicabut admin: penanda Coba Lagi dibatalkan, hasil kembali tampil');

// ── 4. Statistik & filter memakai nilai resmi ───────────────────────────────
$counts = tutorialRplCbtResultPassCounts($pdo, tutorialRplCbtResultFilters([]), $now + 400, 30.0, 'rpl');
$check($counts['lulus'] === 2 && $counts['tidak_lulus'] === 0, 'Hitungan lulus memakai nilai tertinggi (40 & 80 ≥ 30), bukan nilai percobaan terakhir');

// ── 5. Reset admin menghapus seluruh percobaan ───────────────────────────────
tutorialRplCbtResetAttempt($pdo, 201, $classId);
$check($active(201) === false && $archiveCount(201) === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_archive_items ai JOIN tutorial_rpl_cbt_attempt_archive a ON a.id = ai.archive_id WHERE a.user_id = 201")->fetchColumn() === 0
    && (int)$pdo->query("SELECT COUNT(*) FROM tutorial_rpl_cbt_archive_items")->fetchColumn() === 5, 'Reset admin menghapus attempt & arsip mahasiswa itu saja');
$fresh = $takeExam(201, 1, $now + 900);
$check((int)$active(201)['attempt_no'] === 1, 'Setelah reset, pengerjaan dimulai lagi dari percobaan ke-1');

// ── 6. Simpan sesi dari form admin ───────────────────────────────────────────
$base = ['title' => 'Sesi Uji', 'mode' => 'resmi', 'package_ids' => [1], 'passing_grade' => 70, 'duration_minutes' => 30, 'is_active' => 0];
$sid = tutorialRplCbtSaveSession($pdo, $base + ['allow_retake' => '1', 'retake_max_attempts' => '3']);
$row = $pdo->query("SELECT allow_retake, max_attempts FROM tutorial_rpl_cbt_sessions WHERE id = $sid")->fetch();
$check((int)$row['allow_retake'] === 1 && (int)$row['max_attempts'] === 3, 'Simpan sesi: centang mencoba kembali & batas 3');
tutorialRplCbtSaveSession($pdo, $base + ['id' => $sid, 'allow_retake' => '0', 'retake_max_attempts' => '3']);
$row = $pdo->query("SELECT allow_retake, max_attempts FROM tutorial_rpl_cbt_sessions WHERE id = $sid")->fetch();
$check((int)$row['allow_retake'] === 0 && (int)$row['max_attempts'] === 1, 'Simpan sesi tanpa centang: kembali 1× pengerjaan');
tutorialRplCbtSaveSession($pdo, $base + ['id' => $sid, 'allow_retake' => '1', 'retake_max_attempts' => '0']);
$check((int)$pdo->query("SELECT max_attempts FROM tutorial_rpl_cbt_sessions WHERE id = $sid")->fetchColumn() === 0, 'Batas 0 = tanpa batas tersimpan');
$check($throws(fn() => tutorialRplCbtSaveSession($pdo, $base + ['id' => $sid, 'allow_retake' => '1', 'retake_max_attempts' => '1']), '2–99'), 'Batas 1 ditolak untuk sesi yang boleh diulang');
$check($throws(fn() => tutorialRplCbtSaveSession($pdo, $base + ['id' => $sid, 'allow_retake' => '1', 'retake_max_attempts' => '100']), '2–99'), 'Batas di atas 99 ditolak');
$tid = tutorialRplCbtSaveSession($pdo, ['mode' => 'tryout', 'max_attempts' => '5', 'allow_retake' => '1'] + $base);
$row = $pdo->query("SELECT allow_retake, max_attempts, mode FROM tutorial_rpl_cbt_sessions WHERE id = $tid")->fetch();
$check($row['mode'] === 'tryout' && (int)$row['allow_retake'] === 0 && (int)$row['max_attempts'] === 5, 'Sesi tryout tidak memakai centang mencoba kembali');
$check((int)(tutorialRplCbtGetSession($pdo, null, 'reguler')['allow_retake'] ?? -1) === 0, 'Sesi bawaan (belum ada sesi) tidak mengizinkan mencoba kembali');

if ($failures) {
    echo "FAIL:\n - " . implode("\n - ", $failures) . "\n";
    exit(1);
}
echo "PASS: CBT Tutorial boleh mencoba kembali (izin per sesi, syarat < KKM, batas pengerjaan, nilai tertinggi, arsip percobaan & butir soal, ujian ditutup/jadwal/izin dicabut, reset, simpan sesi).\n";
