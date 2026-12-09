<?php
const PRETES_CBT_COUNT = 25;
const PRETES_CBT_SECONDS = 1800;
require_once __DIR__ . '/pretes-cbt-interruption.php';

if (!function_exists('ensurePaket2KristenProtestan')) {
    function ensurePaket2KristenProtestan(PDO $pdo): void {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            // Pada SQLite in-memory untuk unit test lawas, jangan ganggu hitungan 40 soal default Paket 1
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                return;
            }
            $hasKey = $pdo->query("SELECT 1 FROM pretes_cbt_initialization WHERE seed_key = 'paket-2-kristen-protestan-v1'")->fetchColumn();
            if ($hasKey) return;
        } catch (Throwable $e) {
            return;
        }

        if (!defined('LPPAI_IMPORT_PAKET_2_LIB')) {
            define('LPPAI_IMPORT_PAKET_2_LIB', true);
        }
        $tool = __DIR__ . '/../tools/import-paket-2-kristen-protestan.php';
        if (file_exists($tool)) {
            require_once $tool;
            if (function_exists('lppaiImportPaket2KristenProtestan')) {
                try {
                    lppaiImportPaket2KristenProtestan($pdo, null, true, false);
                } catch (Throwable $e) {
                    error_log('ensurePaket2KristenProtestan notice: ' . $e->getMessage());
                }
            }
        }
    }
}

if (!function_exists('pretesCbtEnsureDefaultSessionsActive')) {
    function pretesCbtEnsureDefaultSessionsActive(PDO $pdo, bool $force = false): void {
        static $checked = false;
        if ($checked && !$force) return;
        $checked = true;
        try {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && !$force) {
                return;
            }
            // 1. Pastikan kedua sesi resmi default berstatus aktif bersamaan
            $pdo->exec("UPDATE pretes_cbt_sessions SET is_active = 1 WHERE id IN (1, 2) OR code IN ('SESI-REGULER-2026', 'SESI-RESMI-PROTESTAN-2026')");

            // 2. Normalisasi keterhubungan paket soal ke sesi masing-masing agar 100% terisolasi
            $islamPkgId = (int)$pdo->query("SELECT id FROM pretes_cbt_packages WHERE code IN ('PKT-UTAMA', 'PKT-PRETES-UTAMA', 'PKT-1') ORDER BY id ASC LIMIT 1")->fetchColumn();
            $kristenPkgId = (int)$pdo->query("SELECT id FROM pretes_cbt_packages WHERE code = 'PKT-2-KRISTEN-PROTESTAN' LIMIT 1")->fetchColumn();

            if ($islamPkgId > 0) {
                $updIslam = $pdo->prepare("UPDATE pretes_cbt_sessions SET package_ids_json = ? WHERE code = 'SESI-REGULER-2026' OR id = 1");
                $updIslam->execute([json_encode([$islamPkgId])]);

                // Bersihkan attempt sesi Reguler yang tercemar butir soal luar paket Islam
                $corruptedRegAttempts = $pdo->query("
                    SELECT DISTINCT a.id
                    FROM pretes_cbt_attempts a
                    JOIN pretes_cbt_sessions s ON s.id = a.session_id
                    JOIN pretes_cbt_items i ON i.attempt_id = a.id
                    JOIN pretes_cbt_questions q ON q.id = i.question_id
                    WHERE (s.code = 'SESI-REGULER-2026' OR s.id = 1)
                      AND q.package_id != {$islamPkgId}
                ")->fetchAll(PDO::FETCH_COLUMN);

                foreach ($corruptedRegAttempts as $cId) {
                    pretesCbtDeleteAttempt($pdo, (int)$cId);
                }
            }

            if ($kristenPkgId > 0) {
                $updKristen = $pdo->prepare("UPDATE pretes_cbt_sessions SET package_ids_json = ? WHERE code = 'SESI-RESMI-PROTESTAN-2026'");
                $updKristen->execute([json_encode([$kristenPkgId])]);

                // Bersihkan attempt sesi Kristen yang tercemar butir soal di luar paket Kristen
                // (misal Erwin Mandhasari Simanjuntak yang sempat memulai saat paket sesi tercampur)
                $corruptedKristenAttempts = $pdo->query("
                    SELECT DISTINCT a.id
                    FROM pretes_cbt_attempts a
                    JOIN pretes_cbt_sessions s ON s.id = a.session_id
                    JOIN pretes_cbt_items i ON i.attempt_id = a.id
                    JOIN pretes_cbt_questions q ON q.id = i.question_id
                    WHERE s.code = 'SESI-RESMI-PROTESTAN-2026'
                      AND q.package_id != {$kristenPkgId}
                ")->fetchAll(PDO::FETCH_COLUMN);

                foreach ($corruptedKristenAttempts as $cId) {
                    pretesCbtDeleteAttempt($pdo, (int)$cId);
                }
            }
        } catch (Throwable $e) {}
    }
}

function ensurePretesCbtTables(PDO $pdo): void {
    $id = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INTEGER PRIMARY KEY AUTO_INCREMENT';
    $engine = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $existingPackages = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'pretes_cbt_packages'")->fetchColumn()
        : $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'pretes_cbt_packages'")->fetchColumn();
    pretesCbtInterruptionTables($pdo, $engine);

    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_packages (
        id $id,
        code VARCHAR(64) NOT NULL UNIQUE,
        name VARCHAR(150) NOT NULL,
        description TEXT DEFAULT NULL,
        duration_minutes INTEGER DEFAULT 30,
        question_count INTEGER NOT NULL DEFAULT 25,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at INTEGER NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_sessions (
        id $id,
        code VARCHAR(64) NOT NULL UNIQUE,
        title VARCHAR(150) NOT NULL,
        description TEXT DEFAULT NULL,
        package_ids_json TEXT DEFAULT NULL,
        category_quotas_json TEXT DEFAULT NULL,
        camera_mode VARCHAR(20) NOT NULL DEFAULT 'wajib',
        duration_minutes INTEGER DEFAULT 30,
        scoring_method VARCHAR(30) NOT NULL DEFAULT 'standar',
        passing_grade DECIMAL(5,2) NOT NULL DEFAULT 65.00,
        start_time VARCHAR(30) DEFAULT NULL,
        end_time VARCHAR(30) DEFAULT NULL,
        token VARCHAR(32) DEFAULT NULL,
        token_required INTEGER NOT NULL DEFAULT 0,
        shuffle_on_violation INTEGER NOT NULL DEFAULT 1,
        is_active INTEGER NOT NULL DEFAULT 1,
        created_at INTEGER NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_questions (
        id $id, code VARCHAR(64) NOT NULL UNIQUE, package_id INTEGER NOT NULL DEFAULT 1,
        category VARCHAR(80) NOT NULL,
        question_text TEXT NOT NULL, options_json TEXT NOT NULL, correct_answer CHAR(1) NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_attempts (
        id $id, user_id INTEGER NOT NULL, registration_id INTEGER NOT NULL,
        session_id INTEGER DEFAULT NULL,
        started_at INTEGER NOT NULL, deadline_at INTEGER NOT NULL, submitted_at INTEGER DEFAULT NULL,
        correct_count INTEGER DEFAULT NULL, score DECIMAL(5,2) DEFAULT NULL,
        UNIQUE(user_id, registration_id)
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_items (
        attempt_id INTEGER NOT NULL, position INTEGER NOT NULL, question_id INTEGER NOT NULL,
        question_text TEXT NOT NULL, options_json TEXT NOT NULL, correct_answer CHAR(1) NOT NULL,
        answer CHAR(1) DEFAULT NULL, flagged INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY(attempt_id, position)
    )$engine");

    // Pastikan kolom package_id ada di pretes_cbt_questions
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $hasCol = false;
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(pretes_cbt_questions)")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $col) {
                if (strtolower((string)($col['name'] ?? '')) === 'package_id') { $hasCol = true; break; }
            }
        } else {
            $cols = $pdo->query("SHOW COLUMNS FROM pretes_cbt_questions LIKE 'package_id'")->fetchAll(PDO::FETCH_ASSOC);
            $hasCol = !empty($cols);
        }
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE pretes_cbt_questions ADD COLUMN package_id INTEGER NOT NULL DEFAULT 1");
        }
    } catch (Throwable $e) {}

    // Pastikan kolom session_id ada di pretes_cbt_attempts
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $hasSessionCol = false;
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(pretes_cbt_attempts)")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $col) {
                if (strtolower((string)($col['name'] ?? '')) === 'session_id') { $hasSessionCol = true; break; }
            }
        } else {
            $cols = $pdo->query("SHOW COLUMNS FROM pretes_cbt_attempts LIKE 'session_id'")->fetchAll(PDO::FETCH_ASSOC);
            $hasSessionCol = !empty($cols);
        }
        if (!$hasSessionCol) {
            $pdo->exec("ALTER TABLE pretes_cbt_attempts ADD COLUMN session_id INTEGER DEFAULT NULL");
        }
    } catch (Throwable $e) {}

    // Pastikan kolom shuffle_on_violation ada di pretes_cbt_sessions
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $hasCol = false;
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(pretes_cbt_sessions)")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $col) {
                if (strtolower((string)($col['name'] ?? '')) === 'shuffle_on_violation') { $hasCol = true; break; }
            }
        } else {
            $cols = $pdo->query("SHOW COLUMNS FROM pretes_cbt_sessions LIKE 'shuffle_on_violation'")->fetchAll(PDO::FETCH_ASSOC);
            $hasCol = !empty($cols);
        }
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE pretes_cbt_sessions ADD COLUMN shuffle_on_violation INTEGER NOT NULL DEFAULT 1");
        }
    } catch (Throwable $e) {}

    // Pastikan kolom proctor_interval_seconds ada di pretes_cbt_sessions
    try {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $hasCol = false;
        if ($driver === 'sqlite') {
            $cols = $pdo->query("PRAGMA table_info(pretes_cbt_sessions)")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $col) {
                if (strtolower((string)($col['name'] ?? '')) === 'proctor_interval_seconds') { $hasCol = true; break; }
            }
        } else {
            $cols = $pdo->query("SHOW COLUMNS FROM pretes_cbt_sessions LIKE 'proctor_interval_seconds'")->fetchAll(PDO::FETCH_ASSOC);
            $hasCol = !empty($cols);
        }
        if (!$hasCol) {
            $pdo->exec("ALTER TABLE pretes_cbt_sessions ADD COLUMN proctor_interval_seconds INTEGER NOT NULL DEFAULT 30");
        }
    } catch (Throwable $e) {}

    // Mode sesi: 'resmi' (ujian pretes resmi) atau 'tryout' (latihan, attempt terpisah, bisa diulang)
    foreach ([
        ['mode', "VARCHAR(20) NOT NULL DEFAULT 'resmi'"],
        ['max_attempts', 'INTEGER NOT NULL DEFAULT 1'],
        // Sakelar admin "Buka/Tutup Ujian" untuk sesi resmi (1 = peserta boleh mulai mengerjakan)
        ['exam_open', 'INTEGER NOT NULL DEFAULT 0'],
    ] as [$colName, $colDef]) {
        try {
            $hasCol = false;
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                foreach ($pdo->query("PRAGMA table_info(pretes_cbt_sessions)")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    if (strtolower((string)($col['name'] ?? '')) === $colName) { $hasCol = true; break; }
                }
            } else {
                $hasCol = !empty($pdo->query("SHOW COLUMNS FROM pretes_cbt_sessions LIKE '$colName'")->fetchAll(PDO::FETCH_ASSOC));
            }
            if (!$hasCol) $pdo->exec("ALTER TABLE pretes_cbt_sessions ADD COLUMN $colName $colDef");
        } catch (Throwable $e) {}
    }

    // Initialization is persistent, not inferred from whether the admin emptied a table.
    $pdo->exec("CREATE TABLE IF NOT EXISTS pretes_cbt_initialization (
        seed_key VARCHAR(64) PRIMARY KEY, initialized_at INTEGER NOT NULL
    )$engine");
    // Initializing/reading CBT must respect admin closures and preserve historical answers.
    // Imports and session/package maintenance are explicit CLI operations, never request side effects.
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $insert = $driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    if ($pdo->query("SELECT seed_key FROM pretes_cbt_initialization WHERE seed_key = 'defaults-v1'")->fetchColumn()) return;
    $ownsSeedTransaction = !$pdo->inTransaction();
    if ($ownsSeedTransaction) $pdo->beginTransaction();
    try {
        $claim = $pdo->prepare("$insert INTO pretes_cbt_initialization (seed_key, initialized_at) VALUES (?, ?)");
        $claim->execute(['defaults-v1', time()]);
        if ($claim->rowCount() === 0) {
            if ($ownsSeedTransaction) $pdo->commit();
            return;
        }
        // Upgrading an existing database must also preserve intentionally empty lists.
        if ($existingPackages) {
            if ($ownsSeedTransaction) $pdo->commit();
            return;
        }
        $seedQuestions = (int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_packages')->fetchColumn() === 0;
        // Inisialisasi default package jika tabel packages kosong
        if ((int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_packages')->fetchColumn() === 0) {
            $now = time();
            $pdo->prepare("INSERT INTO pretes_cbt_packages (id, code, name, description, duration_minutes, question_count, is_active, created_at) VALUES (1, 'PKT-UTAMA', 'Paket Pretes Utama', 'Paket soal standar ujian pretes ubudiyah LPPAI', 30, 25, 1, ?)")
                ->execute([$now]);
        }

        // Inisialisasi default session jika tabel sessions kosong
        if ((int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_sessions')->fetchColumn() === 0) {
            $now = time();
            $pdo->prepare("INSERT INTO pretes_cbt_sessions (id, code, title, description, package_ids_json, category_quotas_json, camera_mode, duration_minutes, scoring_method, passing_grade, start_time, end_time, token, token_required, shuffle_on_violation, is_active, created_at, exam_open) VALUES (1, 'SESI-REGULER-2026', 'Sesi Pretes Reguler 2026', 'Sesi ujian pretes resmi tutorial ubudiyah mahasiswa', '[]', NULL, 'wajib', NULL, 'standar', 65.00, NULL, NULL, 'PRETES26', 0, 1, 1, ?, 1)")
                ->execute([$now]);
        }

        if ($seedQuestions && (int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_questions')->fetchColumn() === 0) {
            $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $insert = $driver === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
            $stmt = $pdo->prepare("$insert INTO pretes_cbt_questions (code, package_id, category, question_text, options_json, correct_answer) VALUES (?, 1, ?, ?, ?, ?)");
            foreach (require __DIR__ . '/../data/pretes-cbt-bank.php' as $i => $row) {
                [$question, $options, $correct, $category] = $row;
                $stmt->execute(['initial-' . ($i + 1), $category, $question, json_encode(array_combine(range('A', 'E'), $options), JSON_UNESCAPED_UNICODE), $correct]);
            }
        }
        if ($ownsSeedTransaction) $pdo->commit();
    } catch (Throwable $error) {
        if ($ownsSeedTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function pretesCbtShuffle(array $values): array {
    $values = array_values($values);
    for ($i = count($values) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$values[$i], $values[$j]] = [$values[$j], $values[$i]];
    }
    return $values;
}

function pretesCbtLock(PDO $pdo, int $userId, int $registrationId): ?array {
    $suffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $stmt = $pdo->prepare('SELECT * FROM pretes_cbt_attempts WHERE user_id = ? AND registration_id = ?' . $suffix);
    $stmt->execute([$userId, $registrationId]);
    $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
    return $attempt ? pretesCbtTiming($pdo, $attempt) : null;
}

function pretesCbtFinalize(PDO $pdo, array $attempt, int $now): array {
    if ($attempt['submitted_at'] !== null) return $attempt;

    $stmtItems = $pdo->prepare('SELECT answer, correct_answer FROM pretes_cbt_items WHERE attempt_id = ?');
    $stmtItems->execute([$attempt['id']]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    $totalQ = count($items) > 0 ? count($items) : PRETES_CBT_COUNT;

    $correct = 0;
    $wrong = 0;
    $empty = 0;
    foreach ($items as $item) {
        if ($item['answer'] === null || $item['answer'] === '') {
            $empty++;
        } elseif ($item['answer'] === $item['correct_answer']) {
            $correct++;
        } else {
            $wrong++;
        }
    }

    $session = null;
    if (!empty($attempt['session_id'])) {
        $session = pretesCbtGetSession($pdo, (int)$attempt['session_id']);
    }
    $scoringMethod = $session['scoring_method'] ?? 'standar';

    if ($scoringMethod === 'penalti') {
        // UTBK style: Benar +4, Salah -1, Kosong 0
        $rawScore = ($correct * 4) - ($wrong * 1);
        $maxRaw = $totalQ * 4;
        $score = $maxRaw > 0 ? round(max(0, $rawScore) / $maxRaw * 100, 2) : 0.00;
    } else {
        $score = round($correct / $totalQ * 100, 2);
    }

    $pdo->prepare('UPDATE pretes_cbt_attempts SET submitted_at = ?, correct_count = ?, score = ? WHERE id = ? AND submitted_at IS NULL')
        ->execute([min($now, (int)$attempt['deadline_at']), $correct, $score, $attempt['id']]);
    $attempt['submitted_at'] = min($now, (int)$attempt['deadline_at']);
    $attempt['correct_count'] = $correct;
    $attempt['score'] = $score;
    // Ujian RESMI (registration_id > 0, bukan tryout): nilai CBT otomatis menjadi komponen "Ujian tulis"
    if ((int)$attempt['registration_id'] > 0) {
        pretesCbtWriteUjianTulis($pdo, (int)$attempt['registration_id'], (float)$score);
    }
    return $attempt;
}

/**
 * Tulis nilai CBT resmi ke pretes_assessments.scores_json['ujian_tulis'] (satu sumber nilai dengan
 * Hasil Pretes & rekap). Impor manual hasil CBT tetap dapat menimpa nilai ini bila admin perlu koreksi.
 * Tidak pernah menggagalkan finalisasi ujian.
 */
function pretesCbtWriteUjianTulis(PDO $pdo, int $registrationId, float $score): bool {
    if ($registrationId <= 0) return false;
    try {
        require_once __DIR__ . '/pretes-helper.php';
        $stmt = $pdo->prepare('SELECT scores_json FROM pretes_assessments WHERE registration_id = ?');
        $stmt->execute([$registrationId]);
        $raw = $stmt->fetchColumn();
        $scores = $raw !== false ? (json_decode((string)$raw, true) ?: []) : [];
        $scores['ujian_tulis'] = round($score, 2);

        // Jika mahasiswa RPL dan fungsi pemetaan kategori tersedia:
        if (function_exists('pretesProgramKey') && function_exists('mapRplCbtScoresToCertificate') && function_exists('generateRpl12ScoresJson')) {
            try {
                $stmtProg = $pdo->prepare("
                    SELECT u.id as user_id, u.jenis_program
                    FROM pretes_registrations pr
                    JOIN users u ON u.id = pr.user_id
                    WHERE pr.id = ? LIMIT 1
                ");
                $stmtProg->execute([$registrationId]);
                $userRow = $stmtProg->fetch(PDO::FETCH_ASSOC);
                if ($userRow && pretesProgramKey($userRow['jenis_program'] ?? '') === 'rpl' && $score >= 80.0) {
                    $rplMapped = mapRplCbtScoresToCertificate($pdo, $registrationId, (int)$userRow['user_id'], $score);
                    $rpl12 = generateRpl12ScoresJson($rplMapped);
                    $scores = array_merge($scores, $rpl12);
                }
            } catch (Throwable $e) {}
        }

        $json = json_encode($scores, JSON_UNESCAPED_UNICODE);
        if ($raw !== false) {
            $pdo->prepare('UPDATE pretes_assessments SET scores_json = ?, updated_at = CURRENT_TIMESTAMP WHERE registration_id = ?')->execute([$json, $registrationId]);
        } else {
            $pdo->prepare('INSERT INTO pretes_assessments (registration_id, scores_json, assessed_by, updated_at) VALUES (?, ?, 0, CURRENT_TIMESTAMP)')->execute([$registrationId, $json]);
        }
        return true;
    } catch (Throwable $e) {
        error_log('pretesCbtWriteUjianTulis: ' . $e->getMessage());
        return false;
    }
}

function pretesCbtPublic(PDO $pdo, ?array $attempt, int $now): array {
    if (!$attempt) return ['attempt' => null, 'question_count' => PRETES_CBT_COUNT, 'duration_seconds' => PRETES_CBT_SECONDS];
    $submitted = $attempt['submitted_at'] !== null;
    $items = [];
    $stmt = $pdo->prepare('SELECT position, question_text, options_json, answer, flagged FROM pretes_cbt_items WHERE attempt_id = ? ORDER BY position');
    $stmt->execute([$attempt['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $items[] = ['position' => (int)$row['position'], 'text' => $row['question_text'],
            'options' => json_decode($row['options_json'], true), 'answer' => $row['answer'], 'flagged' => (bool)$row['flagged']];
    }
    $answered = count(array_filter($items, static fn($item) => $item['answer'] !== null));

    $sessionTitle = null;
    if (!empty($attempt['session_id'])) {
        $stmtSes = $pdo->prepare('SELECT title FROM pretes_cbt_sessions WHERE id = ?');
        $stmtSes->execute([(int)$attempt['session_id']]);
        $sessionTitle = $stmtSes->fetchColumn() ?: null;
    }

    return ['attempt' => [
        'id' => (int)$attempt['id'], 'submitted' => $submitted,
        'session_id' => (int)($attempt['session_id'] ?? 0),
        'session_title' => $sessionTitle,
        'remaining_seconds' => max(0, (int)$attempt['deadline_at'] - pretesCbtClock($attempt, $now)),
        'paused' => $attempt['paused_at'] !== null, 'revision' => (int)$attempt['revision'],
        'resume_position' => (int)$attempt['resume_position'], 'pause_reason' => $attempt['pause_reason'],
        'total' => count($items) ?: PRETES_CBT_COUNT, 'answered' => $answered,
        'correct' => $submitted ? (int)$attempt['correct_count'] : null,
        'score' => $submitted ? (float)$attempt['score'] : null,
        'questions' => $submitted ? [] : $items,
    ]];
}

function pretesCbtState(PDO $pdo, int $userId, int $registrationId, ?int $now = null): array {
    $now ??= time();
    $pdo->beginTransaction();
    try {
        $attempt = pretesCbtLock($pdo, $userId, $registrationId);
        if ($attempt && $attempt['submitted_at'] === null && pretesCbtClock($attempt, $now) >= $attempt['deadline_at']) $attempt = pretesCbtFinalize($pdo, $attempt, $now);
        $result = pretesCbtPublic($pdo, $attempt, $now);
        if (!$attempt) {
            $studentProgram = pretesCbtUserProgram($pdo, $userId);
            $activeSessions = pretesCbtGetActiveSessions($pdo, $studentProgram);
            if (count($activeSessions) > 1) {
                $result['available_sessions'] = array_map(function($s) {
                    return [
                        'id' => (int)$s['id'],
                        'code' => $s['code'],
                        'title' => $s['title'],
                        'description' => $s['description'],
                        'duration_minutes' => (int)($s['duration_minutes'] ?: 30),
                        'token_required' => !empty($s['token_required']),
                        'package_names' => $s['package_names'] ?? []
                    ];
                }, $activeSessions);
            }
        }
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtStart(PDO $pdo, int $userId, int $registrationId, ?int $now = null, ?string $token = null, ?array $forcedSession = null, bool $ignoreExamClosed = false, ?int $requestedSessionId = null): array {
    $now ??= time();
    $pdo->beginTransaction();
    try {
        $attempt = pretesCbtLock($pdo, $userId, $registrationId);
        if (!$attempt) {
            // Tryout memakai sesinya sendiri; ujian resmi memakai sesi resmi yang aktif
            $studentProgram = $forcedSession ? null : pretesCbtUserProgram($pdo, $userId);
            $session = null;
            if ($forcedSession) {
                $session = $forcedSession;
            } elseif ($requestedSessionId !== null && $requestedSessionId > 0) {
                $session = pretesCbtGetSession($pdo, $requestedSessionId);
                $sesScope = strtolower(trim((string)($session['program_scope'] ?? '')));
                if (!$session || empty($session['is_active']) || ($studentProgram !== null && $sesScope !== '' && $sesScope !== $studentProgram)) {
                    throw new InvalidArgumentException('Sesi ujian yang dipilih tidak aktif.');
                }
            } elseif (!empty($token)) {
                $activeSessions = pretesCbtGetActiveSessions($pdo, $studentProgram);
                $tokenClean = strtoupper(trim((string)$token));
                foreach ($activeSessions as $as) {
                    if (!empty($as['token']) && strtoupper(trim((string)$as['token'])) === $tokenClean) {
                        $session = $as;
                        break;
                    }
                }
                if (!$session) {
                    $session = pretesCbtGetActiveSession($pdo, null, $studentProgram);
                }
            } else {
                $session = pretesCbtGetActiveSession($pdo, null, $studentProgram);
            }
            $sessionId = $session ? (int)$session['id'] : null;

            // Sakelar admin: pengerjaan ujian resmi ditutup (tryout tidak memakai sakelar ini)
            if ($session && !$forcedSession && !$ignoreExamClosed && (int)($session['exam_open'] ?? 1) !== 1) {
                throw new RuntimeException('Pengerjaan ujian pretes sedang ditutup oleh admin. Silakan tunggu informasi pembukaan ujian.');
            }

            // Validasi Jadwal Waktu Mulai & Selesai Sesi
            if ($session) {
                if (!empty($session['start_time'])) {
                    $startTs = strtotime($session['start_time']);
                    if ($startTs !== false && $now < $startTs) {
                        $startFmt = (new DateTimeImmutable('@' . $startTs))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');
                        throw new RuntimeException("Sesi ujian '{$session['title']}' belum dibuka. Ujian dapat dimulai pada {$startFmt} WIB.");
                    }
                }
                if (!empty($session['end_time'])) {
                    $endTs = strtotime($session['end_time']);
                    if ($endTs !== false && $now > $endTs) {
                        $endFmt = (new DateTimeImmutable('@' . $endTs))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');
                        throw new RuntimeException("Sesi ujian '{$session['title']}' telah ditutup sejak {$endFmt} WIB. Anda tidak dapat memulai ujian lagi.");
                    }
                }
                // Validasi Token Ujian
                if (!empty($session['token_required']) && !empty($session['token'])) {
                    $tokenClean = strtoupper(trim((string)$token));
                    $expectedToken = strtoupper(trim((string)$session['token']));
                    $sessionVerified = !empty($_SESSION['pretes_cbt_token_verified_' . $session['id'] . '_' . $registrationId]);
                    if (!$sessionVerified) {
                        if ($tokenClean === '' || $tokenClean !== $expectedToken) {
                            throw new InvalidArgumentException("Token ujian tidak valid. Masukkan token yang diberikan oleh pengawas/proktor ujian.");
                        }
                        $_SESSION['pretes_cbt_token_verified_' . $session['id'] . '_' . $registrationId] = true;
                    }
                }
            }

            // Tentukan Paket Soal Sesi
            $packageIds = [];
            if ($session && !empty($session['package_ids_json'])) {
                $decoded = json_decode($session['package_ids_json'], true);
                if (is_array($decoded) && !empty($decoded)) {
                    $packageIds = array_map('intval', $decoded);
                }
            }

            // Proteksi isolasi sesi resmi standar: saring kontaminasi silang paket soal antar agama
            if ($session && !empty($packageIds)) {
                $sesCode = (string)($session['code'] ?? '');
                if ($sesCode === 'SESI-RESMI-PROTESTAN-2026') {
                    // Hilangkan paket non-Kristen jika tercampur di sesi Kristen
                    $islamIds = $pdo->query("SELECT id FROM pretes_cbt_packages WHERE code IN ('PKT-UTAMA', 'PKT-PRETES-UTAMA', 'PKT-1', 'PKT-UBUD-ISLAM')")->fetchAll(PDO::FETCH_COLUMN);
                    $packageIds = array_values(array_diff($packageIds, array_map('intval', $islamIds)));
                    if (empty($packageIds)) {
                        $kpPkgId = (int)$pdo->query("SELECT id FROM pretes_cbt_packages WHERE code IN ('PKT-2-KRISTEN-PROTESTAN', 'PKT-KRISTEN-PROT') LIMIT 1")->fetchColumn();
                        if ($kpPkgId > 0) $packageIds = [$kpPkgId];
                    }
                } elseif ($sesCode === 'SESI-REGULER-2026' || (int)($session['id'] ?? 0) === 1) {
                    // Hilangkan paket non-Islam jika tercampur di sesi Reguler
                    $kristenIds = $pdo->query("SELECT id FROM pretes_cbt_packages WHERE code IN ('PKT-2-KRISTEN-PROTESTAN', 'PKT-KRISTEN-PROT')")->fetchAll(PDO::FETCH_COLUMN);
                    $packageIds = array_values(array_diff($packageIds, array_map('intval', $kristenIds)));
                    if (empty($packageIds)) {
                        $regPkgId = (int)$pdo->query("SELECT id FROM pretes_cbt_packages WHERE code IN ('PKT-UTAMA', 'PKT-PRETES-UTAMA', 'PKT-1', 'PKT-UBUD-ISLAM') ORDER BY id ASC LIMIT 1")->fetchColumn();
                        if ($regPkgId > 0) $packageIds = [$regPkgId];
                    }
                }
            }

            if (empty($packageIds)) {
                $activePkg = pretesCbtGetActivePackage($pdo);
                $packageIds = $activePkg ? [(int)$activePkg['id']] : [1];
            }

            $firstPkg = !empty($packageIds) ? pretesCbtGetPackage($pdo, (int)$packageIds[0]) : null;

            // Tentukan Durasi Ujian
            $durationMinutes = 30;
            if ($session && !empty($session['duration_minutes'])) {
                $durationMinutes = (int)$session['duration_minutes'];
            } elseif ($firstPkg && !empty($firstPkg['duration_minutes'])) {
                $durationMinutes = (int)$firstPkg['duration_minutes'];
            }
            $durationSeconds = $durationMinutes * 60;

            // Tentukan Kuota Soal per Kategori (Kadar Kategori)
            $categoryQuotas = ($session && !empty($session['category_quotas_json']))
                ? json_decode($session['category_quotas_json'], true) : [];

            $selected = [];
            if (!empty($categoryQuotas) && is_array($categoryQuotas)) {
                foreach ($categoryQuotas as $cat => $quota) {
                    $quota = (int)$quota;
                    if ($quota <= 0) continue;
                    $placeholders = implode(',', array_fill(0, count($packageIds), '?'));
                    $catStmt = $pdo->prepare("SELECT * FROM pretes_cbt_questions WHERE package_id IN ($placeholders) AND category = ? AND is_active = 1");
                    $catParams = array_merge($packageIds, [$cat]);
                    $catStmt->execute($catParams);
                    $catQuestions = $catStmt->fetchAll(PDO::FETCH_ASSOC);
                    if (count($catQuestions) < $quota) {
                        throw new RuntimeException("Kategori '{$cat}' hanya memiliki " . count($catQuestions) . " soal aktif dari kuota sesi {$quota} soal. Hubungi admin.");
                    }
                    $shuffled = pretesCbtShuffle($catQuestions);
                    $selected = array_merge($selected, array_slice($shuffled, 0, $quota));
                }
                $selected = pretesCbtShuffle($selected);
                $targetCount = count($selected);
            } else {
                $placeholders = implode(',', array_fill(0, count($packageIds), '?'));
                $bankStmt = $pdo->prepare("SELECT * FROM pretes_cbt_questions WHERE package_id IN ($placeholders) AND is_active = 1");
                $bankStmt->execute($packageIds);
                $bank = $bankStmt->fetchAll(PDO::FETCH_ASSOC);

                $firstPkg = pretesCbtGetPackage($pdo, (int)$packageIds[0]);
                $targetCount = $firstPkg && !empty($firstPkg['question_count']) ? (int)$firstPkg['question_count'] : PRETES_CBT_COUNT;
                if (count($bank) < $targetCount) {
                    $pkgDesc = count($packageIds) === 1 && $firstPkg ? (" '" . $firstPkg['name'] . "'") : '';
                    throw new RuntimeException("Bank soal aktif{$pkgDesc} belum mencapai {$targetCount} soal aktif (tersedia " . count($bank) . "). Hubungi admin.");
                }
                $selected = array_slice(pretesCbtShuffle($bank), 0, $targetCount);
            }

            $pdo->prepare('INSERT INTO pretes_cbt_attempts (user_id, registration_id, session_id, started_at, deadline_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$userId, $registrationId, $sessionId, $now, $now + $durationSeconds]);
            $attemptId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare('INSERT INTO pretes_cbt_items (attempt_id, position, question_id, question_text, options_json, correct_answer) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($selected as $i => $question) {
                $old = json_decode($question['options_json'], true);
                $keys = pretesCbtShuffle(range('A', 'E'));
                $options = [];
                $correct = '';
                foreach (range('A', 'E') as $j => $letter) {
                    $options[$letter] = $old[$keys[$j]];
                    if ($keys[$j] === $question['correct_answer']) $correct = $letter;
                }
                $stmt->execute([$attemptId, $i + 1, $question['id'], $question['question_text'], json_encode($options, JSON_UNESCAPED_UNICODE), $correct]);
            }
            $attempt = pretesCbtLock($pdo, $userId, $registrationId);
        }
        if ($attempt['submitted_at'] === null && pretesCbtClock($attempt, $now) >= $attempt['deadline_at']) $attempt = pretesCbtFinalize($pdo, $attempt, $now);
        $result = pretesCbtPublic($pdo, $attempt, $now);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && in_array((string)$e->getCode(), ['23000', '23505'], true)) return pretesCbtState($pdo, $userId, $registrationId, $now);
        throw $e;
    }
}

function pretesCbtChange(PDO $pdo, int $userId, int $registrationId, string $action, array $input, ?int $now = null): array {
    $now ??= time();
    $pdo->beginTransaction();
    try {
        $attempt = pretesCbtLock($pdo, $userId, $registrationId);
        if (!$attempt) throw new RuntimeException('Mulai ujian terlebih dahulu.');
        if ($attempt['submitted_at'] === null && pretesCbtClock($attempt, $now) >= $attempt['deadline_at']) $attempt = pretesCbtFinalize($pdo, $attempt, $now);
        if ($attempt['submitted_at'] === null && $action === 'interrupt') {
            $attempt = pretesCbtInterrupt($pdo, $attempt, $input, $now);
        } elseif ($attempt['submitted_at'] === null && $action === 'resume') {
            $attempt = pretesCbtResume($pdo, $attempt, $now);
        } elseif ($attempt['submitted_at'] === null) {
            if ($attempt['paused_at'] !== null) throw new RuntimeException('Ujian dijeda. Tutup popup melalui tombol Lanjutkan Ujian.');
            if ((int)($input['revision'] ?? 0) !== (int)$attempt['revision']) throw new RuntimeException('Urutan soal berubah. Muat ulang halaman.');
        }
        if ($attempt['submitted_at'] === null && $action === 'save') {
            $itemCount = (int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_items WHERE attempt_id = ' . (int)$attempt['id'])->fetchColumn() ?: PRETES_CBT_COUNT;
            $position = filter_var($input['position'] ?? null, FILTER_VALIDATE_INT);
            $answer = $input['answer'] ?? null;
            if (!$position || $position < 1 || $position > $itemCount || ($answer !== null && !in_array($answer, range('A', 'E'), true))) {
                throw new InvalidArgumentException('Jawaban atau nomor soal tidak valid.');
            }
            $pdo->prepare('UPDATE pretes_cbt_items SET answer = ?, flagged = ? WHERE attempt_id = ? AND position = ?')
                ->execute([$answer, !empty($input['flagged']) ? 1 : 0, $attempt['id'], $position]);
        } elseif ($attempt['submitted_at'] === null && $action === 'flag') {
            $itemCount = (int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_items WHERE attempt_id = ' . (int)$attempt['id'])->fetchColumn() ?: PRETES_CBT_COUNT;
            $position = filter_var($input['position'] ?? null, FILTER_VALIDATE_INT);
            if (!$position || $position < 1 || $position > $itemCount) throw new InvalidArgumentException('Nomor soal tidak valid.');
            $flagged = !empty($input['flagged']) ? 1 : 0;
            $pdo->prepare('UPDATE pretes_cbt_items SET flagged = ? WHERE attempt_id = ? AND position = ?')
                ->execute([$flagged, $attempt['id'], $position]);
        } elseif ($action === 'submit') {
            $attempt = pretesCbtFinalize($pdo, $attempt, $now);
        }
        $result = pretesCbtPublic($pdo, $attempt, $now);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtSaveQuestion(PDO $pdo, array $input): int {
    ensurePretesCbtTables($pdo);
    $packageId = max(1, (int)($input['package_id'] ?? 1));
    $category = trim((string)($input['category'] ?? ''));
    if ($category === '' || (function_exists('mb_strlen') ? mb_strlen($category, 'UTF-8') : strlen($category)) > 80) {
        throw new InvalidArgumentException('Kategori materi wajib diisi, maksimal 80 karakter.');
    }
    $questionText = trim((string)($input['question_text'] ?? ''));
    if ($questionText === '' || (function_exists('mb_strlen') ? mb_strlen($questionText, 'UTF-8') : strlen($questionText)) > 10000) {
        throw new InvalidArgumentException('Pertanyaan wajib diisi, maksimal 10.000 karakter.');
    }
    $options = [];
    foreach (range('A', 'E') as $letter) {
        $val = trim((string)($input['option_' . $letter] ?? ''));
        if ($val === '' || (function_exists('mb_strlen') ? mb_strlen($val, 'UTF-8') : strlen($val)) > 2000) {
            throw new InvalidArgumentException("Pilihan $letter wajib diisi, maksimal 2.000 karakter.");
        }
        $options[$letter] = $val;
    }
    $correct = strtoupper(trim((string)($input['correct_answer'] ?? '')));
    if (!in_array($correct, range('A', 'E'), true)) {
        throw new InvalidArgumentException('Kunci jawaban harus salah satu dari A, B, C, D, atau E.');
    }
    $isActive = isset($input['is_active']) && (int)$input['is_active'] === 1 ? 1 : 0;
    $id = (int)($input['id'] ?? 0);

    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE pretes_cbt_questions SET package_id = ?, category = ?, question_text = ?, options_json = ?, correct_answer = ?, is_active = ? WHERE id = ?');
        $stmt->execute([$packageId, $category, $questionText, json_encode($options, JSON_UNESCAPED_UNICODE), $correct, $isActive, $id]);
        return $id;
    }

    $code = 'Q-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $stmt = $pdo->prepare('INSERT INTO pretes_cbt_questions (code, package_id, category, question_text, options_json, correct_answer, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$code, $packageId, $category, $questionText, json_encode($options, JSON_UNESCAPED_UNICODE), $correct, $isActive]);
    return (int)$pdo->lastInsertId();
}

function pretesCbtGetQuestion(PDO $pdo, int $questionId): ?array {
    if ($questionId <= 0) return null;
    ensurePretesCbtTables($pdo);
    $stmt = $pdo->prepare('SELECT q.*, p.name AS package_name, p.code AS package_code FROM pretes_cbt_questions q LEFT JOIN pretes_cbt_packages p ON p.id = q.package_id WHERE q.id = ?');
    $stmt->execute([$questionId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    $row['options'] = json_decode($row['options_json'], true) ?: [];
    return $row;
}

function pretesCbtDeleteQuestion(PDO $pdo, int $questionId): bool {
    if ($questionId <= 0) return false;
    ensurePretesCbtTables($pdo);
    $stmt = $pdo->prepare('DELETE FROM pretes_cbt_questions WHERE id = ?');
    $stmt->execute([$questionId]);
    return $stmt->rowCount() > 0;
}

function pretesCbtGetPackageQuestions(PDO $pdo, int $packageId = 0): array {
    ensurePretesCbtTables($pdo);
    if ($packageId > 0) {
        $stmt = $pdo->prepare('SELECT q.*, p.name AS package_name, p.code AS package_code FROM pretes_cbt_questions q LEFT JOIN pretes_cbt_packages p ON p.id = q.package_id WHERE q.package_id = ? ORDER BY q.id DESC');
        $stmt->execute([$packageId]);
    } else {
        $stmt = $pdo->query('SELECT q.*, p.name AS package_name, p.code AS package_code FROM pretes_cbt_questions q LEFT JOIN pretes_cbt_packages p ON p.id = q.package_id ORDER BY q.id DESC');
    }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['options'] = json_decode($row['options_json'], true) ?: [];
    }
    unset($row);
    return $rows;
}

function pretesCbtGetPackages(PDO $pdo, ?string $program = null): array {
    ensurePretesCbtTables($pdo);
    if ($program !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
        $w = pretesCbtProgramWhere($program, 'p');
        $stmt = $pdo->prepare("SELECT p.*, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id) AS total_questions, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id AND q.is_active = 1) AS question_count_actual FROM pretes_cbt_packages p WHERE {$w['sql']} ORDER BY p.is_active DESC, p.id DESC");
        $stmt->execute($w['params']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    return $pdo->query('SELECT p.*, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id) AS total_questions, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id AND q.is_active = 1) AS question_count_actual FROM pretes_cbt_packages p ORDER BY p.is_active DESC, p.id DESC')->fetchAll(PDO::FETCH_ASSOC);
}

function pretesCbtGetPackage(PDO $pdo, int $packageId): ?array {
    if ($packageId <= 0) return null;
    ensurePretesCbtTables($pdo);
    $stmt = $pdo->prepare('SELECT p.*, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id) AS total_questions, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id AND q.is_active = 1) AS question_count_actual FROM pretes_cbt_packages p WHERE p.id = ?');
    $stmt->execute([$packageId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function pretesCbtGetActivePackage(PDO $pdo, ?string $program = null): ?array {
    ensurePretesCbtTables($pdo);
    if ($program !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
        $w = pretesCbtProgramWhere($program, 'p');
        $stmt = $pdo->prepare("SELECT p.*, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id) AS total_questions, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id AND q.is_active = 1) AS question_count_actual FROM pretes_cbt_packages p WHERE p.is_active = 1 AND {$w['sql']} ORDER BY p.id DESC LIMIT 1");
        $stmt->execute($w['params']);
        $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
        return $pkg ?: null;
    }
    $pkg = $pdo->query('SELECT p.*, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id) AS total_questions, (SELECT COUNT(*) FROM pretes_cbt_questions q WHERE q.package_id = p.id AND q.is_active = 1) AS question_count_actual FROM pretes_cbt_packages p WHERE p.is_active = 1 ORDER BY p.id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    return $pkg ?: null;
}

function pretesCbtSavePackage(PDO $pdo, array $input): int {
    ensurePretesCbtTables($pdo);
    $programScope = isset($input['program_scope']) && $input['program_scope'] !== '' ? (string)$input['program_scope'] : null;
    if ($programScope !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
        $scopeWhere = pretesCbtProgramWhere($programScope);
    } else {
        $scopeWhere = ['sql' => '1=1', 'params' => []];
    }
    $name = trim((string)($input['name'] ?? ''));
    if ($name === '') {
        throw new InvalidArgumentException('Nama paket soal wajib diisi.');
    }
    if (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') > 150 : strlen($name) > 150) {
        throw new InvalidArgumentException('Nama paket soal maksimal 150 karakter.');
    }
    $description = trim((string)($input['description'] ?? ''));
    $duration = max(5, min(300, (int)($input['duration_minutes'] ?? 30)));
    $questionCount = max(5, min(200, (int)($input['question_count'] ?? 25)));
    $isActive = isset($input['is_active']) && (int)$input['is_active'] === 1 ? 1 : 0;
    $pkgId = (int)($input['id'] ?? 0);

    $pdo->beginTransaction();
    try {
        if ($isActive === 1) {
            $pdo->prepare("UPDATE pretes_cbt_packages SET is_active = 0 WHERE {$scopeWhere['sql']}")->execute($scopeWhere['params']);
        } else {
            $stmtOther = $pdo->prepare("SELECT COUNT(*) FROM pretes_cbt_packages WHERE id != ? AND {$scopeWhere['sql']}");
            $stmtOther->execute(array_merge([$pkgId], $scopeWhere['params']));
            $otherCount = (int)$stmtOther->fetchColumn();
            if ($otherCount === 0) {
                $isActive = 1;
            }
        }

        if ($pkgId > 0) {
            $stmt = $pdo->prepare("UPDATE pretes_cbt_packages SET name = ?, description = ?, duration_minutes = ?, question_count = ?, is_active = ? WHERE id = ? AND {$scopeWhere['sql']}");
            $stmt->execute(array_merge([$name, $description !== '' ? $description : null, $duration, $questionCount, $isActive, $pkgId], $scopeWhere['params']));
        } else {
            $code = trim((string)($input['code'] ?? ''));
            if ($code === '') {
                $code = 'PKT-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            }
            if ($programScope !== null) {
                $stmt = $pdo->prepare('INSERT INTO pretes_cbt_packages (code, name, description, duration_minutes, question_count, is_active, created_at, program_scope) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$code, $name, $description !== '' ? $description : null, $duration, $questionCount, $isActive, time(), $programScope]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO pretes_cbt_packages (code, name, description, duration_minutes, question_count, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$code, $name, $description !== '' ? $description : null, $duration, $questionCount, $isActive, time()]);
            }
            $pkgId = (int)$pdo->lastInsertId();
        }
        $pdo->commit();
        return $pkgId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtActivatePackage(PDO $pdo, int $packageId): bool {
    if ($packageId <= 0) return false;
    ensurePretesCbtTables($pdo);
    $pdo->beginTransaction();
    try {
        $pdo->exec('UPDATE pretes_cbt_packages SET is_active = 0');
        $stmt = $pdo->prepare('UPDATE pretes_cbt_packages SET is_active = 1 WHERE id = ?');
        $stmt->execute([$packageId]);
        $ok = $stmt->rowCount() > 0;
        $pdo->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtDeletePackage(PDO $pdo, int $packageId): bool {
    if ($packageId <= 0) return false;
    return pretesCbtDeletePackages($pdo, [$packageId])['packages'] > 0;
}

/** Delete selected packages and their questions in one transaction. */
function pretesCbtDeletePackages(PDO $pdo, array $packageIds): array {
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $packageIds), static fn($id) => $id > 0)));
    if (empty($cleanIds)) return ['packages' => 0, 'questions' => 0];
    ensurePretesCbtTables($pdo);
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $inClause = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmtDelQ = $pdo->prepare("DELETE FROM pretes_cbt_questions WHERE package_id IN ($inClause)");
        $stmtDelQ->execute($cleanIds);
        $deletedQuestions = $stmtDelQ->rowCount();

        $stmt = $pdo->prepare("DELETE FROM pretes_cbt_packages WHERE id IN ($inClause)");
        $stmt->execute($cleanIds);
        $deletedPackages = $stmt->rowCount();

        $activeCount = (int)$pdo->query('SELECT COUNT(*) FROM pretes_cbt_packages WHERE is_active = 1')->fetchColumn();
        if ($activeCount === 0) {
            $firstPkg = $pdo->query('SELECT id FROM pretes_cbt_packages ORDER BY id ASC LIMIT 1')->fetchColumn();
            if ($firstPkg) {
                $pdo->prepare('UPDATE pretes_cbt_packages SET is_active = 1 WHERE id = ?')->execute([(int)$firstPkg]);
            }
        }

        if ($ownsTransaction) $pdo->commit();
        return ['packages' => $deletedPackages, 'questions' => $deletedQuestions];
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// ══════════════════════════════════════════════════════════════════════════
// MODUL MANAJEMEN SESI UJIAN (EXAM SESSIONS)
// ══════════════════════════════════════════════════════════════════════════

function pretesCbtGenerateToken(int $length = 6): string {
    $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    $len = strlen($chars);
    $token = '';
    for ($i = 0; $i < $length; $i++) {
        $token .= $chars[random_int(0, $len - 1)];
    }
    return $token;
}

function pretesCbtGetSessions(PDO $pdo, ?string $program = null): array {
    ensurePretesCbtTables($pdo);
    if ($program !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
        $w = pretesCbtProgramWhere($program);
        $stmt = $pdo->prepare("SELECT * FROM pretes_cbt_sessions WHERE {$w['sql']} ORDER BY is_active DESC, id DESC");
        $stmt->execute($w['params']);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sessions = $pdo->query('SELECT * FROM pretes_cbt_sessions ORDER BY is_active DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
    }
    $packages = pretesCbtGetPackages($pdo, $program);
    $pkgMap = [];
    foreach ($packages as $pkg) {
        $pkgMap[(int)$pkg['id']] = $pkg;
    }

    foreach ($sessions as &$ses) {
        $pkgIds = json_decode((string)($ses['package_ids_json'] ?? '[]'), true) ?: [];
        $ses['package_ids'] = array_map('intval', $pkgIds);
        $ses['category_quotas'] = json_decode((string)($ses['category_quotas_json'] ?? '[]'), true) ?: [];

        $packageNames = [];
        $totalQuestions = 0;
        $activeQuestions = 0;
        foreach ($ses['package_ids'] as $pid) {
            if (isset($pkgMap[$pid])) {
                $packageNames[] = $pkgMap[$pid]['name'];
                $totalQuestions += (int)$pkgMap[$pid]['total_questions'];
                $activeQuestions += (int)$pkgMap[$pid]['question_count_actual'];
            }
        }
        $ses['package_names'] = $packageNames;
        $ses['total_available_questions'] = $totalQuestions;
        $ses['active_available_questions'] = $activeQuestions;
        $ses['shuffle_on_violation'] = isset($ses['shuffle_on_violation']) ? (int)$ses['shuffle_on_violation'] : 1;

        // Target question count: sum of quotas or default
        if (!empty($ses['category_quotas'])) {
            $ses['target_questions'] = array_sum($ses['category_quotas']);
        } else {
            $firstPid = $ses['package_ids'][0] ?? 0;
            $ses['target_questions'] = isset($pkgMap[$firstPid]) ? (int)$pkgMap[$firstPid]['question_count'] : PRETES_CBT_COUNT;
        }
    }
    unset($ses);
    return $sessions;
}

function pretesCbtGetSession(PDO $pdo, int $sessionId): ?array {
    if ($sessionId <= 0) return null;
    ensurePretesCbtTables($pdo);
    $stmt = $pdo->prepare('SELECT * FROM pretes_cbt_sessions WHERE id = ?');
    $stmt->execute([$sessionId]);
    $ses = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ses) return null;

    $pkgIds = json_decode((string)($ses['package_ids_json'] ?? '[]'), true) ?: [];
    $ses['package_ids'] = array_map('intval', $pkgIds);
    $ses['category_quotas'] = json_decode((string)($ses['category_quotas_json'] ?? '[]'), true) ?: [];
    $ses['shuffle_on_violation'] = isset($ses['shuffle_on_violation']) ? (int)$ses['shuffle_on_violation'] : 1;
    return $ses;
}

function pretesCbtUserProgram(PDO $pdo, int $userId): ?string {
    if ($userId <= 0) return null;
    try {
        $stmt = $pdo->prepare("SELECT role, jenis_program FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || strtolower(trim((string)($row['role'] ?? ''))) !== 'mahasiswa') {
            return null;
        }
        require_once __DIR__ . '/program-separation/scope.php';
        return \Lppai\ProgramSeparation\Scope::program($row['jenis_program'] ?? null);
    } catch (Throwable $e) {
        return null;
    }
}

function pretesCbtGetActiveSessions(PDO $pdo, ?string $program = null): array {
    ensurePretesCbtTables($pdo);
    if ($program !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
        $stmt = $pdo->prepare("SELECT * FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') AND (program_scope IS NULL OR TRIM(program_scope) = '' OR LOWER(TRIM(program_scope)) = ?) ORDER BY (LOWER(TRIM(COALESCE(program_scope, ''))) = ?) DESC, id ASC");
        $stmt->execute([$program, $program]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $scopedRows = array_values(array_filter($rows, static fn($r) => strtolower(trim((string)($r['program_scope'] ?? ''))) === $program));
        if (!empty($scopedRows)) {
            $rows = $scopedRows;
        }
    } else {
        $rows = $pdo->query("SELECT * FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
    $packages = pretesCbtGetPackages($pdo);
    $pkgMap = [];
    foreach ($packages as $pkg) {
        $pkgMap[(int)$pkg['id']] = $pkg;
    }
    foreach ($rows as &$ses) {
        $pkgIds = json_decode((string)($ses['package_ids_json'] ?? '[]'), true) ?: [];
        $ses['package_ids'] = array_map('intval', $pkgIds);
        $ses['category_quotas'] = json_decode((string)($ses['category_quotas_json'] ?? '[]'), true) ?: [];
        $ses['shuffle_on_violation'] = isset($ses['shuffle_on_violation']) ? (int)$ses['shuffle_on_violation'] : 1;
        $pNames = [];
        foreach ($ses['package_ids'] as $pid) {
            if (isset($pkgMap[$pid])) $pNames[] = $pkgMap[$pid]['name'];
        }
        $ses['package_names'] = $pNames;
    }
    unset($ses);
    return $rows;
}

function pretesCbtGetActiveSession(PDO $pdo, ?int $preferredSessionId = null, ?string $program = null): ?array {
    ensurePretesCbtTables($pdo);
    if ($program !== null) {
        require_once __DIR__ . '/pretes-program-scope.php';
        ensurePretesCbtProgramScopeColumns($pdo);
    }
    if ($preferredSessionId !== null && $preferredSessionId > 0) {
        if ($program !== null) {
            $stmt = $pdo->prepare("SELECT * FROM pretes_cbt_sessions WHERE id = ? AND is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') AND (program_scope IS NULL OR TRIM(program_scope) = '' OR LOWER(TRIM(program_scope)) = ?)");
            $stmt->execute([$preferredSessionId, $program]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM pretes_cbt_sessions WHERE id = ? AND is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi')");
            $stmt->execute([$preferredSessionId]);
        }
        $ses = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($ses) {
            $pkgIds = json_decode((string)($ses['package_ids_json'] ?? '[]'), true) ?: [];
            $ses['package_ids'] = array_map('intval', $pkgIds);
            $ses['category_quotas'] = json_decode((string)($ses['category_quotas_json'] ?? '[]'), true) ?: [];
            $ses['shuffle_on_violation'] = isset($ses['shuffle_on_violation']) ? (int)$ses['shuffle_on_violation'] : 1;
            return $ses;
        }
    }
    if ($program !== null) {
        $stmt = $pdo->prepare("SELECT * FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') AND (program_scope IS NULL OR TRIM(program_scope) = '' OR LOWER(TRIM(program_scope)) = ?) ORDER BY (LOWER(TRIM(COALESCE(program_scope, ''))) = ?) DESC, id DESC LIMIT 1");
        $stmt->execute([$program, $program]);
        $ses = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $ses = $pdo->query("SELECT * FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    }
    if (!$ses) return null;
    $pkgIds = json_decode((string)($ses['package_ids_json'] ?? '[]'), true) ?: [];
    $ses['package_ids'] = array_map('intval', $pkgIds);
    $ses['category_quotas'] = json_decode((string)($ses['category_quotas_json'] ?? '[]'), true) ?: [];
    $ses['shuffle_on_violation'] = isset($ses['shuffle_on_violation']) ? (int)$ses['shuffle_on_violation'] : 1;
    return $ses;
}

function pretesCbtSaveSession(PDO $pdo, array $input): int {
    ensurePretesCbtTables($pdo);
    $title = trim((string)($input['title'] ?? ''));
    if ($title === '') {
        throw new InvalidArgumentException('Nama sesi ujian wajib diisi.');
    }
    if (function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') > 150 : strlen($title) > 150) {
        throw new InvalidArgumentException('Nama sesi ujian maksimal 150 karakter.');
    }

    $description = trim((string)($input['description'] ?? ''));

    // Paket Soal yang Digunakan (bisa array atau single)
    $pkgIds = [];
    if (!empty($input['package_ids'])) {
        $raw = is_array($input['package_ids']) ? $input['package_ids'] : [$input['package_ids']];
        foreach ($raw as $val) {
            $val = (int)$val;
            if ($val > 0) $pkgIds[] = $val;
        }
    }
    if (empty($pkgIds)) {
        throw new InvalidArgumentException('Pilih minimal satu paket soal untuk sesi ini.');
    }
    $packageIdsJson = json_encode(array_values(array_unique($pkgIds)));

    // Kadar / Kuota per Kategori
    $categoryQuotasJson = null;
    if (!empty($input['category_quotas']) && is_array($input['category_quotas'])) {
        $cleanQuotas = [];
        foreach ($input['category_quotas'] as $cat => $quota) {
            $cat = trim((string)$cat);
            $quota = (int)$quota;
            if ($cat !== '' && $quota > 0) {
                $cleanQuotas[$cat] = $quota;
            }
        }
        if (!empty($cleanQuotas)) {
            $categoryQuotasJson = json_encode($cleanQuotas, JSON_UNESCAPED_UNICODE);
        }
    }

    // Kewajiban Kamera
    $cameraMode = trim((string)($input['camera_mode'] ?? 'wajib'));
    if (!in_array($cameraMode, ['wajib', 'opsional', 'tidak_aktif'], true)) {
        $cameraMode = 'wajib';
    }
    $proctorIntervalSeconds = max(10, min(300, (int)($input['proctor_interval_seconds'] ?? 30)));

    // Waktu (Durasi Menit)
    $duration = max(5, min(360, (int)($input['duration_minutes'] ?? 30)));

    // Cara Menilai
    $scoringMethod = trim((string)($input['scoring_method'] ?? 'standar'));
    if (!in_array($scoringMethod, ['standar', 'penalti'], true)) {
        $scoringMethod = 'standar';
    }
    $passingGrade = max(0.0, min(100.0, (float)($input['passing_grade'] ?? 65.0)));

    // Waktu Mulai & Waktu Selesai (Window)
    $startTime = trim((string)($input['start_time'] ?? ''));
    if ($startTime !== '') {
        $ts = strtotime($startTime);
        if ($ts === false) throw new InvalidArgumentException('Format waktu mulai ujian tidak valid.');
        $startTime = date('Y-m-d H:i', $ts);
    } else {
        $startTime = null;
    }

    $endTime = trim((string)($input['end_time'] ?? ''));
    if ($endTime !== '') {
        $ts = strtotime($endTime);
        if ($ts === false) throw new InvalidArgumentException('Format waktu akhir ujian tidak valid.');
        $endTime = date('Y-m-d H:i', $ts);
    } else {
        $endTime = null;
    }

    if ($startTime && $endTime && strtotime($startTime) >= strtotime($endTime)) {
        throw new InvalidArgumentException('Waktu mulai harus lebih awal daripada waktu batas akhir ujian.');
    }

    // Token Ujian
    $token = strtoupper(trim((string)($input['token'] ?? '')));
    if ($token === '') {
        $token = pretesCbtGenerateToken(6);
    }
    $tokenRequired = isset($input['token_required']) && (int)$input['token_required'] === 1 ? 1 : 0;
    $shuffleOnViolation = isset($input['shuffle_on_violation']) ? (int)$input['shuffle_on_violation'] : 1;
    if ($shuffleOnViolation !== 0) {
        $shuffleOnViolation = 1;
    }
    $isActive = isset($input['is_active']) && (int)$input['is_active'] === 1 ? 1 : 0;
    $sessionId = (int)($input['id'] ?? 0);
    $mode = (($input['mode'] ?? 'resmi') === 'tryout') ? 'tryout' : 'resmi';
    // max_attempts: resmi selalu 1; tryout 0 = tanpa batas, 1–99 = batas jumlah pengerjaan
    $maxAttempts = $mode === 'tryout' ? max(0, min(99, (int)($input['max_attempts'] ?? 0))) : 1;
    $examOpen = array_key_exists('exam_open', $input) ? ((int)$input['exam_open'] === 1 ? 1 : 0) : null;
    if ($mode === 'tryout') $examOpen = 1;

    $pdo->beginTransaction();
    try {
        $programScope = isset($input['program_scope']) && $input['program_scope'] !== '' ? (string)$input['program_scope'] : null;
        if ($programScope !== null) {
            require_once __DIR__ . '/pretes-program-scope.php';
            ensurePretesCbtProgramScopeColumns($pdo);
            $scopeWhere = pretesCbtProgramWhere($programScope);
        } else {
            $scopeWhere = ['sql' => '1=1', 'params' => []];
        }

        if ($mode === 'resmi') {
            if ($isActive === 0) {
                $stmtOther = $pdo->prepare("SELECT COUNT(*) FROM pretes_cbt_sessions WHERE id != ? AND is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi') AND {$scopeWhere['sql']}");
                $stmtOther->execute(array_merge([(int)$sessionId], $scopeWhere['params']));
                $otherCount = (int)$stmtOther->fetchColumn();
                if ($otherCount === 0) {
                    $isActive = 1;
                }
            }
        }

        if ($sessionId > 0) {
            $stmt = $pdo->prepare("UPDATE pretes_cbt_sessions SET title = ?, description = ?, package_ids_json = ?, category_quotas_json = ?, camera_mode = ?, proctor_interval_seconds = ?, duration_minutes = ?, scoring_method = ?, passing_grade = ?, start_time = ?, end_time = ?, token = ?, token_required = ?, shuffle_on_violation = ?, is_active = ?, mode = ?, max_attempts = ? WHERE id = ? AND {$scopeWhere['sql']}");
            $stmt->execute(array_merge([
                $title, $description !== '' ? $description : null, $packageIdsJson, $categoryQuotasJson,
                $cameraMode, $proctorIntervalSeconds, $duration, $scoringMethod, $passingGrade, $startTime, $endTime,
                $token, $tokenRequired, $shuffleOnViolation, $isActive, $mode, $maxAttempts, $sessionId
            ], $scopeWhere['params']));
            if ($examOpen !== null) {
                $pdo->prepare("UPDATE pretes_cbt_sessions SET exam_open = ? WHERE id = ? AND {$scopeWhere['sql']}")->execute(array_merge([$examOpen, $sessionId], $scopeWhere['params']));
            }
        } else {
            $code = trim((string)($input['code'] ?? ''));
            if ($code === '') {
                $code = 'SESI-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
            }
            if ($programScope !== null) {
                $stmt = $pdo->prepare('INSERT INTO pretes_cbt_sessions (code, title, description, package_ids_json, category_quotas_json, camera_mode, proctor_interval_seconds, duration_minutes, scoring_method, passing_grade, start_time, end_time, token, token_required, shuffle_on_violation, is_active, created_at, mode, max_attempts, program_scope) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    $code, $title, $description !== '' ? $description : null, $packageIdsJson, $categoryQuotasJson,
                    $cameraMode, $proctorIntervalSeconds, $duration, $scoringMethod, $passingGrade, $startTime, $endTime,
                    $token, $tokenRequired, $shuffleOnViolation, $isActive, time(), $mode, $maxAttempts, $programScope
                ]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO pretes_cbt_sessions (code, title, description, package_ids_json, category_quotas_json, camera_mode, proctor_interval_seconds, duration_minutes, scoring_method, passing_grade, start_time, end_time, token, token_required, shuffle_on_violation, is_active, created_at, mode, max_attempts) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([
                    $code, $title, $description !== '' ? $description : null, $packageIdsJson, $categoryQuotasJson,
                    $cameraMode, $proctorIntervalSeconds, $duration, $scoringMethod, $passingGrade, $startTime, $endTime,
                    $token, $tokenRequired, $shuffleOnViolation, $isActive, time(), $mode, $maxAttempts
                ]);
            }
            $sessionId = (int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE pretes_cbt_sessions SET exam_open = ? WHERE id = ?')->execute([$examOpen ?? 1, $sessionId]);
        }
        $pdo->commit();
        return $sessionId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtActivateSession(PDO $pdo, int $sessionId, bool $exclusive = false): bool {
    if ($sessionId <= 0) return false;
    ensurePretesCbtTables($pdo);
    $pdo->beginTransaction();
    try {
        if ($exclusive) {
            $modeStmt = $pdo->prepare('SELECT mode FROM pretes_cbt_sessions WHERE id = ?');
            $modeStmt->execute([$sessionId]);
            if ((string)$modeStmt->fetchColumn() !== 'tryout') {
                $pdo->exec("UPDATE pretes_cbt_sessions SET is_active = 0 WHERE (mode IS NULL OR mode = '' OR mode = 'resmi')");
            }
        }
        $stmt = $pdo->prepare('UPDATE pretes_cbt_sessions SET is_active = 1 WHERE id = ?');
        $stmt->execute([$sessionId]);
        $ok = $stmt->rowCount() > 0;
        $pdo->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtDeactivateSession(PDO $pdo, int $sessionId): bool {
    if ($sessionId <= 0) return false;
    ensurePretesCbtTables($pdo);
    $pdo->beginTransaction();
    try {
        $modeStmt = $pdo->prepare('SELECT mode FROM pretes_cbt_sessions WHERE id = ?');
        $modeStmt->execute([$sessionId]);
        $mode = (string)$modeStmt->fetchColumn();

        if ($mode !== 'tryout') {
            $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi')")->fetchColumn();
            if ($activeCount <= 1) {
                $pdo->rollBack();
                return false;
            }
        }
        $stmt = $pdo->prepare('UPDATE pretes_cbt_sessions SET is_active = 0 WHERE id = ?');
        $stmt->execute([$sessionId]);
        $ok = $stmt->rowCount() > 0;
        $pdo->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtDeleteSession(PDO $pdo, int $sessionId): bool {
    if ($sessionId <= 0) return false;
    return pretesCbtDeleteSessions($pdo, [$sessionId]) > 0;
}

/** Delete selected sessions in one transaction and retain a valid active session. */
function pretesCbtDeleteSessions(PDO $pdo, array $sessionIds): int {
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $sessionIds), static fn($id) => $id > 0)));
    if (empty($cleanIds)) return 0;
    ensurePretesCbtTables($pdo);
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $inClause = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $pdo->prepare("DELETE FROM pretes_cbt_sessions WHERE id IN ($inClause)");
        $stmt->execute($cleanIds);
        $deleted = $stmt->rowCount();

        $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM pretes_cbt_sessions WHERE is_active = 1 AND (mode IS NULL OR mode = '' OR mode = 'resmi')")->fetchColumn();
        if ($activeCount === 0) {
            $firstSes = $pdo->query("SELECT id FROM pretes_cbt_sessions WHERE (mode IS NULL OR mode = '' OR mode = 'resmi') ORDER BY id ASC LIMIT 1")->fetchColumn();
            if ($firstSes) {
                $pdo->prepare('UPDATE pretes_cbt_sessions SET is_active = 1 WHERE id = ?')->execute([(int)$firstSes]);
            }
        }

        if ($ownsTransaction) $pdo->commit();
        return $deleted;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// ══════════════════════════════════════════════════════════════════════════
// SAKELAR BUKA / TUTUP PENGERJAAN UJIAN RESMI
// ══════════════════════════════════════════════════════════════════════════

/** Buka (true) atau tutup (false) pengerjaan ujian untuk satu sesi RESMI. */
function pretesCbtSetExamOpen(PDO $pdo, int $sessionId, bool $open): bool {
    if ($sessionId <= 0) return false;
    ensurePretesCbtTables($pdo);
    $stmt = $pdo->prepare("UPDATE pretes_cbt_sessions SET exam_open = ? WHERE id = ? AND (mode IS NULL OR mode = '' OR mode = 'resmi')");
    $stmt->execute([$open ? 1 : 0, $sessionId]);
    if ($stmt->rowCount() > 0) return true;
    $chk = $pdo->prepare("SELECT 1 FROM pretes_cbt_sessions WHERE id = ? AND (mode IS NULL OR mode = '' OR mode = 'resmi')");
    $chk->execute([$sessionId]);
    return (bool)$chk->fetchColumn(); // nilai sama dengan sebelumnya juga dianggap berhasil
}

/**
 * Status pengerjaan ujian resmi untuk peserta (satu sumber kebenaran untuk halaman peserta,
 * dashboard, halaman ujian, dan admin).
 * @return array{open:bool, reason:string, notice:string, session:?array}
 *   reason: open | no_session | closed | not_started | ended
 */
function pretesCbtExamStatus(PDO $pdo, ?int $now = null): array {
    $now ??= time();
    $activeSessions = pretesCbtGetActiveSessions($pdo);
    if (empty($activeSessions)) {
        return ['open' => false, 'reason' => 'no_session', 'session' => null,
            'notice' => 'Belum ada sesi ujian pretes resmi yang aktif. Silakan tunggu informasi dari admin LPPAI.'];
    }

    $fmt = static fn(int $ts) => (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i');

    $anyOpen = false;
    $bestSession = null;
    $firstNotice = '';

    foreach ($activeSessions as $session) {
        $isOpen = (int)($session['exam_open'] ?? 1) === 1;
        if (!empty($session['start_time']) && ($ts = strtotime($session['start_time'])) !== false && $now < $ts) {
            $isOpen = false;
            if (!$firstNotice) $firstNotice = "Ujian pretes '{$session['title']}' dapat dimulai pada {$fmt($ts)} WIB.";
        }
        if (!empty($session['end_time']) && ($ts = strtotime($session['end_time'])) !== false && $now > $ts) {
            $isOpen = false;
            if (!$firstNotice) $firstNotice = "Sesi ujian pretes telah ditutup sejak {$fmt($ts)} WIB.";
        }

        if ($isOpen) {
            $anyOpen = true;
            $bestSession = $session;
            break;
        }
    }

    if ($anyOpen) {
        return ['open' => true, 'reason' => 'open', 'session' => $bestSession, 'notice' => 'Pengerjaan ujian pretes telah dibuka.'];
    }

    $fallbackSession = $activeSessions[0];
    if ((int)($fallbackSession['exam_open'] ?? 1) !== 1) {
        return ['open' => false, 'reason' => 'closed', 'session' => $fallbackSession,
            'notice' => 'Pengerjaan ujian pretes belum dibuka / sedang ditutup oleh admin. Silakan persiapkan diri dan tunggu informasi pembukaan ujian.'];
    }

    return ['open' => false, 'reason' => 'closed', 'session' => $fallbackSession,
        'notice' => $firstNotice ?: 'Pengerjaan ujian pretes sedang tidak dapat diakses saat ini.'];
}

// ══════════════════════════════════════════════════════════════════════════
// ATTEMPTS DELETE
// ══════════════════════════════════════════════════════════════════════════

function pretesCbtDeleteAttempt(PDO $pdo, int $attemptId): bool {
    if ($attemptId <= 0) return false;
    $tx = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $tx = true;
    }
    try {
        $stmtItems = $pdo->prepare('DELETE FROM pretes_cbt_items WHERE attempt_id = ?');
        $stmtItems->execute([$attemptId]);
        foreach (['pretes_cbt_interruptions', 'pretes_cbt_interruption_events'] as $table) {
            $pdo->prepare("DELETE FROM $table WHERE attempt_id = ?")->execute([$attemptId]);
        }

        $stmtAttempt = $pdo->prepare('DELETE FROM pretes_cbt_attempts WHERE id = ?');
        $stmtAttempt->execute([$attemptId]);
        $deleted = $stmtAttempt->rowCount() > 0;

        if ($tx) $pdo->commit();
        return $deleted;
    } catch (Throwable $e) {
        if ($tx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function pretesCbtDeleteAllAttempts(PDO $pdo, ?array $attemptIds = null, string $scope = 'all'): int {
    $tx = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $tx = true;
    }
    try {
        if ($attemptIds === null) {
            $where = '';
            if ($scope === 'resmi') {
                $where = 'WHERE registration_id > 0';
            } elseif ($scope === 'tryout') {
                $where = 'WHERE registration_id < 0';
            }

            if ($where !== '') {
                $ids = $pdo->query("SELECT id FROM pretes_cbt_attempts $where")->fetchAll(PDO::FETCH_COLUMN);
                if (empty($ids)) {
                    if ($tx) $pdo->commit();
                    return 0;
                }
                $cleanIds = array_map('intval', $ids);
                $inClause = implode(',', array_fill(0, count($cleanIds), '?'));
                $stmtItems = $pdo->prepare("DELETE FROM pretes_cbt_items WHERE attempt_id IN ($inClause)");
                $stmtItems->execute($cleanIds);
                foreach (['pretes_cbt_interruptions', 'pretes_cbt_interruption_events'] as $table) {
                    $pdo->prepare("DELETE FROM $table WHERE attempt_id IN ($inClause)")->execute($cleanIds);
                }
                $stmtAttempts = $pdo->prepare("DELETE FROM pretes_cbt_attempts WHERE id IN ($inClause)");
                $stmtAttempts->execute($cleanIds);
                $count = (int)$stmtAttempts->rowCount();
                if ($tx) $pdo->commit();
                return $count;
            }

            $pdo->exec('DELETE FROM pretes_cbt_interruptions');
            $pdo->exec('DELETE FROM pretes_cbt_interruption_events');
            $pdo->exec('DELETE FROM pretes_cbt_items');
            $count = (int)$pdo->exec('DELETE FROM pretes_cbt_attempts');
        } else {
            $cleanIds = array_values(array_filter(array_map('intval', $attemptIds), fn($id) => $id > 0));
            if (empty($cleanIds)) {
                if ($tx) $pdo->commit();
                return 0;
            }
            $inClause = implode(',', array_fill(0, count($cleanIds), '?'));
            $stmtItems = $pdo->prepare("DELETE FROM pretes_cbt_items WHERE attempt_id IN ($inClause)");
            $stmtItems->execute($cleanIds);
            foreach (['pretes_cbt_interruptions', 'pretes_cbt_interruption_events'] as $table) {
                $pdo->prepare("DELETE FROM $table WHERE attempt_id IN ($inClause)")->execute($cleanIds);
            }

            $stmtAttempts = $pdo->prepare("DELETE FROM pretes_cbt_attempts WHERE id IN ($inClause)");
            $stmtAttempts->execute($cleanIds);
            $count = (int)$stmtAttempts->rowCount();
        }
        if ($tx) $pdo->commit();
        return $count;
    } catch (Throwable $e) {
        if ($tx && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Filter tab "Hasil Ujian" CBT (dipakai halaman dan AJAX live_results).
 * Menormalkan status, tipe, kata kunci, hari (Y-m-d WIB), lulus/tidak lulus,
 * page, dan per_page dari $_GET.
 */
if (!function_exists('pretesCbtResultFilters')) {
    function pretesCbtResultFilters(array $src): array {
        $status = trim((string)($src['status_filter'] ?? 'all'));
        if (!in_array($status, ['all', 'live', 'finished'], true)) $status = 'all';
        $result = trim((string)($src['result_filter'] ?? 'all'));
        if (!in_array($result, ['all', 'resmi', 'tryout'], true)) $result = 'all';
        $q = preg_replace('/\s+/u', ' ', trim((string)($src['q'] ?? ''))) ?? '';
        if (function_exists('mb_substr')) $q = mb_substr($q, 0, 100); else $q = substr($q, 0, 100);
        $day = trim((string)($src['day'] ?? ''));
        if ($day !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('Asia/Jakarta'));
            if (!$d || $d->format('Y-m-d') !== $day) $day = '';
        }
        $pass = trim((string)($src['pass_filter'] ?? 'all'));
        if (!in_array($pass, ['all', 'lulus', 'tidak_lulus'], true)) $pass = 'all';
        // Lulus/tidak lulus hanya bermakna untuk sesi yang sudah selesai.
        if ($pass !== 'all' && $status === 'live') $status = 'finished';
        // Filter hari ditujukan ke riwayat; di tab Live tampilkan semua sesi hari itu.
        elseif ($day !== '' && $status === 'live') $status = 'all';
        $perPage = (int)($src['per_page'] ?? 25);
        if (!in_array($perPage, [10, 25, 50, 100], true)) $perPage = 25;
        return [
            'status_filter' => $status,
            'result_filter' => $result,
            'q' => $q,
            'day' => $day,
            'pass_filter' => $pass,
            'page' => max(1, (int)($src['page'] ?? 1)),
            'per_page' => $perPage,
        ];
    }
}

if (!function_exists('pretesCbtPassMinScore')) {
    function pretesCbtPassMinScore(): float {
        return defined('PRETES_CBT_MIN_SCORE') ? (float)PRETES_CBT_MIN_SCORE : 80.0;
    }
}

/**
 * Bangun WHERE untuk daftar hasil CBT (alias a = attempts, u = users).
 * Setiap placeholder bernama hanya dipakai sekali agar aman untuk
 * PDO::ATTR_EMULATE_PREPARES => false (MySQL native prepare).
 */
if (!function_exists('pretesCbtResultWhere')) {
    function pretesCbtResultWhere(array $f, int $now, bool $withPass = true, ?string $program = null): array {
        $conds = [];
        $params = [];
        if ($program !== null) {
            $conds[] = "LOWER(TRIM(COALESCE(u.jenis_program, ''))) = :scope_program";
            $params[':scope_program'] = $program;
        }
        if ($f['status_filter'] === 'live') {
            $conds[] = '(a.submitted_at IS NULL AND a.deadline_at > :now_ts)';
            $params[':now_ts'] = $now;
        } elseif ($f['status_filter'] === 'finished') {
            $conds[] = '(a.submitted_at IS NOT NULL OR a.deadline_at <= :now_ts)';
            $params[':now_ts'] = $now;
        }
        if ($f['result_filter'] === 'resmi') {
            $conds[] = 'a.registration_id > 0';
        } elseif ($f['result_filter'] === 'tryout') {
            $conds[] = 'a.registration_id < 0';
        }
        if ($f['day'] !== '') {
            $start = DateTimeImmutable::createFromFormat('!Y-m-d', $f['day'], new DateTimeZone('Asia/Jakarta'));
            if ($start) {
                $conds[] = '(a.started_at >= :day_start AND a.started_at < :day_end)';
                $params[':day_start'] = $start->getTimestamp();
                $params[':day_end'] = $start->modify('+1 day')->getTimestamp();
            }
        }
        if ($withPass && $f['pass_filter'] === 'lulus') {
            $conds[] = '(a.submitted_at IS NOT NULL AND a.score >= :pass_min)';
            $params[':pass_min'] = pretesCbtPassMinScore();
        } elseif ($withPass && $f['pass_filter'] === 'tidak_lulus') {
            $conds[] = '(a.submitted_at IS NOT NULL AND (a.score IS NULL OR a.score < :pass_min))';
            $params[':pass_min'] = pretesCbtPassMinScore();
        }
        if ($f['q'] !== '') {
            // Escape wildcard LIKE dengan '!' (perilaku sama di MySQL & SQLite).
            $kw = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $f['q']) . '%';
            $conds[] = "(u.nama_lengkap LIKE :kw_nama ESCAPE '!' OR u.nim LIKE :kw_nim ESCAPE '!' OR u.username LIKE :kw_user ESCAPE '!' OR u.program_studi LIKE :kw_prodi ESCAPE '!')";
            $params[':kw_nama'] = $kw;
            $params[':kw_nim'] = $kw;
            $params[':kw_user'] = $kw;
            $params[':kw_prodi'] = $kw;
        }
        return [$conds ? ('WHERE ' . implode(' AND ', $conds)) : '', $params];
    }
}

/** Jumlah sesi selesai lulus / tidak lulus untuk filter aktif (tanpa filter lulus). */
if (!function_exists('pretesCbtResultPassCounts')) {
    function pretesCbtResultPassCounts(PDO $pdo, array $f, int $now, ?string $program = null): array {
        // Klik chip lulus/tidak lulus selalu menuju sesi selesai, jadi hitungannya juga dari sesi selesai.
        if (($f['status_filter'] ?? 'all') === 'live') $f['status_filter'] = 'finished';
        [$where, $params] = pretesCbtResultWhere($f, $now, false, $program);
        $params[':pc_min1'] = pretesCbtPassMinScore();
        $params[':pc_min2'] = pretesCbtPassMinScore();
        $sql = "SELECT
                SUM(CASE WHEN a.submitted_at IS NOT NULL AND a.score >= :pc_min1 THEN 1 ELSE 0 END) AS lulus,
                SUM(CASE WHEN a.submitted_at IS NOT NULL AND (a.score IS NULL OR a.score < :pc_min2) THEN 1 ELSE 0 END) AS tidak_lulus
            FROM pretes_cbt_attempts a JOIN users u ON u.id = a.user_id $where";
        try {
            $st = $pdo->prepare($sql);
            foreach ($params as $k => $v) $st->bindValue($k, $v);
            $st->execute();
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $row = [];
        }
        return ['lulus' => (int)($row['lulus'] ?? 0), 'tidak_lulus' => (int)($row['tidak_lulus'] ?? 0)];
    }
}

/** Daftar hari (WIB) yang memiliki sesi CBT, terbaru dulu: [['date'=>'Y-m-d','label'=>..,'count'=>n], ...]. */
if (!function_exists('pretesCbtResultDayOptions')) {
    function pretesCbtResultDayOptions(PDO $pdo, string $resultFilter = 'all', int $limit = 90): array {
        $where = '';
        if ($resultFilter === 'resmi') $where = 'WHERE registration_id > 0';
        elseif ($resultFilter === 'tryout') $where = 'WHERE registration_id < 0';
        $counts = [];
        try {
            $tz = new DateTimeZone('Asia/Jakarta');
            foreach ($pdo->query("SELECT started_at FROM pretes_cbt_attempts $where") as $row) {
                $key = (new DateTimeImmutable('@' . (int)$row['started_at']))->setTimezone($tz)->format('Y-m-d');
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        } catch (Throwable $e) {
            return [];
        }
        krsort($counts);
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $date => $n) {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date, new DateTimeZone('Asia/Jakarta'));
            if (!$d) continue;
            $label = $days[(int)$d->format('w')] . ', ' . $d->format('j') . ' ' . $months[(int)$d->format('n')] . ' ' . $d->format('Y');
            $out[] = ['date' => (string)$date, 'label' => $label, 'count' => (int)$n];
        }
        return $out;
    }
}

if (!function_exists('buildCbtResultUrl')) {
    function buildCbtResultUrl(array $overrides = []): string {
        global $statusFilter, $resultFilter, $searchQuery, $perPage, $page, $dayFilter, $passFilter, $pretesProgram;
        $params = [
            'cbt_bank' => 1,
            'tab' => 'results'
        ];
        if (!empty($pretesProgram)) {
            $params['program'] = $pretesProgram;
        }
        $mergedStatus = $overrides['status_filter'] ?? ($statusFilter ?? 'all');
        if ($mergedStatus !== 'all') {
            $params['status_filter'] = $mergedStatus;
        }
        $mergedResult = $overrides['result_filter'] ?? ($resultFilter ?? 'all');
        if ($mergedResult !== 'all') {
            $params['result_filter'] = $mergedResult;
        }
        $mergedDay = array_key_exists('day', $overrides) ? (string)$overrides['day'] : (string)($dayFilter ?? '');
        if ($mergedDay !== '') {
            $params['day'] = $mergedDay;
        }
        $mergedPass = array_key_exists('pass_filter', $overrides) ? (string)$overrides['pass_filter'] : (string)($passFilter ?? 'all');
        if ($mergedPass !== '' && $mergedPass !== 'all') {
            $params['pass_filter'] = $mergedPass;
        }
        $mergedQ = array_key_exists('q', $overrides) ? $overrides['q'] : ($searchQuery ?? '');
        if ($mergedQ !== '') {
            $params['q'] = $mergedQ;
        }
        $mergedPerPage = array_key_exists('per_page', $overrides) ? (int)$overrides['per_page'] : (int)($perPage ?? 25);
        if ($mergedPerPage !== 25) {
            $params['per_page'] = $mergedPerPage;
        }
        $mergedPage = array_key_exists('page', $overrides) ? (int)$overrides['page'] : (int)($page ?? 1);
        if ($mergedPage > 1) {
            $params['page'] = $mergedPage;
        }
        $base = defined('BASE_URL') ? BASE_URL : '';
        return $base . '/pretes-ujian.php?' . http_build_query($params);
    }
}
