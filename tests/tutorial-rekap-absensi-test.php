<?php
/**
 * Test otomatis end-to-end untuk Rekapitulasi Kehadiran Tutorial (Dosen & Admin)
 */
$tempDir = sys_get_temp_dir() . '/rekap-test-' . bin2hex(random_bytes(6));
mkdir($tempDir . '/admin', 0777, true);
mkdir($tempDir . '/dosen', 0777, true);
mkdir($tempDir . '/includes', 0777, true);

// Salin file yang diuji
$_SERVER['REQUEST_METHOD'] = 'GET';
copy(__DIR__ . '/../admin/tutorial-rekap-absensi.php', $tempDir . '/admin/tutorial-rekap-absensi.php');
copy(__DIR__ . '/../dosen/detail-kelas.php', $tempDir . '/dosen/detail-kelas.php');
copy(__DIR__ . '/../dosen/kelas.php', $tempDir . '/dosen/kelas.php');
copy(__DIR__ . '/../dosen/dashboard.php', $tempDir . '/dosen/dashboard.php');
copy(__DIR__ . '/../includes/sidebar.php', $tempDir . '/includes/sidebar.php');
copy(__DIR__ . '/../includes/menu-rules.php', $tempDir . '/includes/menu-rules.php');
copy(__DIR__ . '/../includes/menu-layout.php', $tempDir . '/includes/menu-layout.php');
copy(__DIR__ . '/../includes/user-helper.php', $tempDir . '/includes/user-helper.php');
copy(__DIR__ . '/../includes/admin-tutorial-registration.php', $tempDir . '/includes/admin-tutorial-registration.php');
copy(__DIR__ . '/../includes/pretes-helper.php', $tempDir . '/includes/pretes-helper.php');
copy(__DIR__ . '/../includes/pretes-examiner.php', $tempDir . '/includes/pretes-examiner.php');
copy(__DIR__ . '/../includes/pretes-face-engine.php', $tempDir . '/includes/pretes-face-engine.php');
if (file_exists(__DIR__ . '/../includes/tutorial-membership.php')) {
    copy(__DIR__ . '/../includes/tutorial-membership.php', $tempDir . '/includes/tutorial-membership.php');
}

// Mock auth.php, header.php, footer.php
file_put_contents($tempDir . '/includes/auth.php', '<?php
define("BASE_URL", "/test");
define("APP_NAME", "LPPAI Test");
function requireAdmin() { global $currentUserMock; if (($currentUserMock["role"] ?? "") !== "admin") { http_response_code(403); exit("Forbidden"); } }
function requireDosen() { global $currentUserMock; if (($currentUserMock["role"] ?? "") !== "dosen") { http_response_code(403); exit("Forbidden"); } }
function requireLogin() {}
function isAdmin() { global $currentUserMock; return ($currentUserMock["role"] ?? "") === "admin"; }
function isDosen() { global $currentUserMock; return ($currentUserMock["role"] ?? "") === "dosen"; }
function getCurrentUser() { global $currentUserMock; return $currentUserMock; }
function getDBConnection() { global $pdoFixture; return $pdoFixture; }
function sanitize($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function csrfToken() { return "csrf_test_token"; }
function verifyCsrf($t) { return $t === "csrf_test_token"; }
function adminUserProfileLink($name, $userId = null) { return "<a href=\'/profil?id=" . (int)$userId . "\'>" . sanitize($name) . "</a>"; }
function renderJenisProgramBadge($jp = "Reguler", $small = false) { return "<span class=\'badge\'>" . sanitize($jp) . "</span>"; }
');
file_put_contents($tempDir . '/includes/header.php', '<?php // mock header ?>');
file_put_contents($tempDir . '/includes/footer.php', '<?php // mock footer ?>');

// Setup in-memory SQLite fixture
$pdoFixture = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

$pdoFixture->exec("
CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    nama_lengkap TEXT,
    nim TEXT,
    role TEXT,
    program_studi TEXT,
    jenis_program TEXT
);
INSERT INTO users VALUES (1, 'Dr. Ahmad Fauzi, M.Pd.', '0711', 'dosen', 'PAI', 'Reguler');
INSERT INTO users VALUES (2, 'Siti Aminah', '240101', 'mahasiswa', 'Pendidikan Agama Islam', 'Reguler');
INSERT INTO users VALUES (3, 'Budi Santoso', '240102', 'mahasiswa', 'Pendidikan Agama Islam', 'RPL');
INSERT INTO users VALUES (4, 'Dewi Lestari', '240103', 'mahasiswa', 'Hukum Keluarga Islam', 'Reguler');
INSERT INTO users VALUES (99, 'Admin LPPAI', 'admin', 'admin', 'LPPAI', 'Reguler');

CREATE TABLE master_gelombang (
    id INTEGER PRIMARY KEY,
    semester TEXT,
    tahun_ajaran TEXT,
    gelombang TEXT,
    status TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO master_gelombang VALUES (1, 'Ganjil', '2026/2027', 'gel1', 'aktif', '2026-09-01 08:00:00');

CREATE TABLE tutorial_classes (
    id INTEGER PRIMARY KEY,
    nama_kelas TEXT,
    dosen_pengampu TEXT,
    semester TEXT,
    gelombang TEXT,
    hari TEXT,
    jam TEXT,
    ruangan TEXT,
    kuota INTEGER,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO tutorial_classes VALUES (10, 'Kelas PAI A', 'Dr. Ahmad Fauzi, M.Pd.', '2026/2027-Ganjil', 'gel1', 'Senin', '08:00 - 09:30', 'R.101', 30, '2026-09-02 08:00:00');
INSERT INTO tutorial_classes VALUES (20, 'Kelas PAI B', 'Dr. Ahmad Fauzi, M.Pd.', '2026/2027-Ganjil', 'gel1', 'Selasa', '10:00 - 11:30', 'R.102', 30, '2026-09-02 08:00:00');

CREATE TABLE tutorial_registrations (
    id INTEGER PRIMARY KEY,
    user_id INTEGER,
    tutorial_class_id INTEGER,
    status TEXT,
    tahun_ajaran TEXT,
    gelombang TEXT,
    hari_pilihan TEXT,
    nilai_thaharah REAL,
    nilai_shalat REAL,
    nilai_surat_pendek REAL,
    nilai_amaliyah REAL,
    nilai_jenazah REAL,
    nilai_ujian_tulis REAL,
    nilai_detail TEXT,
    tipe_nilai TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, gelombang)
VALUES (101, 2, 10, 'terdaftar', '2026/2027', 'gel1');
INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, gelombang)
VALUES (102, 3, 10, 'terdaftar', '2026/2027', 'gel1');
INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, gelombang)
VALUES (103, 4, 20, 'terdaftar', '2026/2027', 'gel1');

CREATE TABLE tutorial_attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tutorial_class_id INTEGER,
    user_id INTEGER,
    pertemuan_ke INTEGER,
    tanggal TEXT,
    status_hadir TEXT,
    UNIQUE(tutorial_class_id, user_id, pertemuan_ke)
);

-- Absensi Kelas 10:
-- Pertemuan 1-6 hadir untuk Siti (H=6, memenuhi syarat >= 75%)
-- Pertemuan 1-3 hadir untuk Budi (H=3, I=2, S=1, A=2 => < 75% rawan)
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 1, '2026-09-08', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 2, '2026-09-15', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 3, '2026-09-22', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 4, '2026-09-29', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 5, '2026-10-06', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 2, 6, '2026-10-13', 'hadir');

INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 1, '2026-09-08', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 2, '2026-09-15', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 3, '2026-09-22', 'hadir');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 4, '2026-09-29', 'izin');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 5, '2026-10-06', 'sakit');
INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (10, 3, 6, '2026-10-13', 'absen');

CREATE TABLE tutorial_qr_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    tutorial_class_id INTEGER,
    pertemuan_ke INTEGER,
    token TEXT,
    expires_at TEXT,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO tutorial_qr_sessions (tutorial_class_id, pertemuan_ke, token, expires_at, created_at)
VALUES (10, 1, 'token1', '2026-09-08 09:00:00', '2026-09-08 08:00:00');
");

// Cleanup temporary directory
register_shutdown_function(function() use ($tempDir) {
    if (is_dir($tempDir)) {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tempDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            @$todo($fileinfo->getRealPath());
        }
        @rmdir($tempDir);
    }
});

$assertionsPassed = 0;

function assertCondition($cond, $msg) {
    global $assertionsPassed;
    if (!$cond) {
        throw new RuntimeException("Assertion failed: $msg");
    }
    $assertionsPassed++;
    echo "  [PASS] $msg\n";
}

function setFourHeldMeetings(PDO $pdo): void {
    $pdo->exec("
        DELETE FROM tutorial_attendance WHERE tutorial_class_id = 10 AND pertemuan_ke > 3;
        DELETE FROM tutorial_attendance WHERE tutorial_class_id = 10 AND user_id = 3 AND pertemuan_ke = 3;
        INSERT INTO tutorial_qr_sessions (tutorial_class_id, pertemuan_ke, token, expires_at, created_at)
            VALUES (10, 4, 'token4', '2026-09-29 09:00:00', '2026-09-29 08:00:00');
    ");
}

function renderAdminRekap(string $tempDir, array $query): string {
    $_GET = $query;
    ob_start();
    include $tempDir . '/admin/tutorial-rekap-absensi.php';
    return ob_get_clean();
}

function assertStudentRow(string $html, string $student, array $expected): void {
    preg_match_all('~<tr\b[^>]*>.*?</tr>~s', $html, $matches);
    foreach ($matches[0] as $row) {
        if (!str_contains(strip_tags($row), $student)) {
            continue;
        }
        $cells = preg_replace('/\s+/', ' ', strip_tags(str_replace('</td>', ' ', $row)));
        foreach ($expected as $value) {
            assertCondition(str_contains($cells, $value), "$student menampilkan $value pada baris rekap");
        }
        return;
    }
    assertCondition(false, "Baris rekap $student ditemukan");
}

// Muat fragmen modal tanpa merender ulang halaman rekap.
if (($argv[1] ?? '') === 'edit_panel') {
    $missing = ($argv[2] ?? '') === 'missing';
    $currentUserMock = ['id' => 99, 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin'];
    $_GET = ['class_id' => 10, 'edit_reg_id' => $missing ? 103 : 101, 'pertemuan' => 2, 'edit_panel' => '1'];
    register_shutdown_function(function () use ($missing) {
        $html = ob_get_clean();
        assertCondition(str_contains($html, '<div data-presensi-edit-panel>') && !str_contains($html, '<dialog'), 'Respons hanya berisi konten modal');
        assertCondition(!str_contains($html, 'Matriks Presensi Kumulatif Mahasiswa'), 'Fragmen tidak memuat tabel rekap');
        if ($missing) {
            assertCondition(!str_contains($html, '<form') && str_contains($html, 'tidak ditemukan'), 'Target di luar filter tidak mendapat formulir');
        } else {
            assertCondition(str_contains($html, 'Status pertemuan 2') && str_contains($html, 'value="2026-09-15"'), 'Fragmen memakai data pertemuan yang diminta');
            assertCondition(str_contains($html, 'name="csrf_token"') && str_contains($html, 'name="attendance_version"'), 'Formulir modal menyertakan perlindungan simpan');
        }
    });
    ob_start();
    include $tempDir . '/admin/tutorial-rekap-absensi.php';
    throw new RuntimeException('Rute fragmen seharusnya selesai setelah mengirim konten modal.');
}

// Koreksi admin yang berhasil berakhir dengan redirect, jadi jalankan skenario dalam proses tersendiri.
if (($argv[1] ?? '') === 'edit_attendance') {
    $scenario = $argv[2] ?? 'update';
    $meeting = $scenario === 'insert' ? 7 : 1;
    $before = $meeting === 7 ? [null, null] : ['hadir', '2026-09-08'];
    $query = [
        'tab' => 'mahasiswa', 'class_id' => $scenario === 'out_of_filter' ? 20 : 10, 'q' => 'Siti',
        'edit_reg_id' => 101, 'pertemuan' => $scenario === 'bad_meeting' ? 9 : $meeting,
    ];
    $_GET = $query;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $currentUserMock = ['id' => 99, 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin'];
    $_POST = [
        'action' => 'edit_attendance', 'status_hadir' => $scenario === 'delete' ? 'belum' : 'izin',
        'tanggal' => $scenario === 'invalid_date' ? '2026-02-31' : '2026-09-09',
        'csrf_token' => $scenario === 'csrf' ? 'bad-token' : 'csrf_test_token',
        'attendance_version' => hash('sha256', json_encode([101, $meeting, ...$before])),
    ];
    if ($scenario === 'conflict') {
        $pdoFixture->exec("UPDATE tutorial_attendance SET status_hadir = 'sakit'
            WHERE tutorial_class_id = 10 AND user_id = 2 AND pertemuan_ke = 1");
    }
    if ($scenario === 'non_admin') {
        $currentUserMock = ['id' => 2, 'nama_lengkap' => 'Siti Aminah', 'role' => 'mahasiswa'];
    }

    register_shutdown_function(function () use ($pdoFixture, $scenario, $meeting, $before) {
        $output = ob_get_clean();
        $stmt = $pdoFixture->prepare('SELECT status_hadir, tanggal FROM tutorial_attendance
            WHERE tutorial_class_id = 10 AND user_id = 2 AND pertemuan_ke = ?');
        $stmt->execute([$meeting]);
        $record = $stmt->fetch(PDO::FETCH_NUM) ?: [null, null];
        $expectedCode = match ($scenario) {
            'update', 'insert', 'delete' => 303,
            'csrf', 'non_admin' => 403,
            'conflict' => 409,
            default => 422,
        };
        assertCondition(http_response_code() === $expectedCode, 'Respons koreksi sesuai skenario ' . $scenario);
        $expectedRecord = match ($scenario) {
            'update', 'insert' => ['izin', '2026-09-09'],
            'delete' => [null, null],
            'conflict' => ['sakit', '2026-09-08'],
            default => $before,
        };
        assertCondition($record === $expectedRecord, 'Hanya catatan presensi yang dipilih berubah jika simpan berhasil');
        assertCondition($pdoFixture->query('SELECT status_hadir FROM tutorial_attendance WHERE tutorial_class_id = 10 AND user_id = 3 AND pertemuan_ke = 1')->fetchColumn() === 'hadir', 'Catatan mahasiswa lain tetap sama');
        if ($expectedCode === 303) {
            assertCondition($_SESSION['tutorial_rekap_attendance_saved'] === [101, $meeting], 'Konfirmasi simpan dikaitkan dengan mahasiswa dan pertemuan yang dikoreksi');
        } elseif ($scenario === 'conflict') {
            assertCondition(str_contains($output, 'Presensi ini sudah diperbarui'), 'Penyuntingan lama tidak menimpa perubahan terbaru');
        }
    });

    ob_start();
    include $tempDir . '/admin/tutorial-rekap-absensi.php';
    return;
}

// Rute simpan nilai memanggil exit, jadi setiap skenario dijalankan sebagai proses tersendiri.
if (($argv[1] ?? '') === 'grade_attendance') {
    $scenario = $argv[2] ?? 'saved';
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    $start = $today->getTimestamp();
    $pdoFixture->prepare('INSERT INTO tutorial_qr_sessions (tutorial_class_id, pertemuan_ke, token, expires_at, created_at)
        VALUES (10, 6, ?, ?, ?), (20, 8, ?, ?, ?)')
        ->execute(['yesterday', gmdate('Y-m-d H:i:s', $start + 299), gmdate('Y-m-d H:i:s', $start - 1),
            'other-class', gmdate('Y-m-d H:i:s', $start + 300), gmdate('Y-m-d H:i:s', $start)]);

    if ($scenario !== 'no_qr') {
        $insertQr = $pdoFixture->prepare('INSERT INTO tutorial_qr_sessions (tutorial_class_id, pertemuan_ke, token, expires_at, created_at)
            VALUES (10, ?, ?, ?, ?)');
        foreach ([7, 8] as $meeting) {
            $insertQr->execute([$meeting, 'today-' . $meeting, gmdate('Y-m-d H:i:s', $start + 300), gmdate('Y-m-d H:i:s', $start)]);
        }
        // Status yang sudah terisi harus diganti pada pertemuan yang tepat tanpa membuat baris ganda.
        $pdoFixture->exec("INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir)
            VALUES (10, 2, 8, '2026-09-01', 'absen')");
    }
    if ($scenario === 'attendance_error') {
        $pdoFixture->exec("CREATE TRIGGER reject_attendance BEFORE INSERT ON tutorial_attendance
            BEGIN SELECT RAISE(ABORT, 'failure fixture'); END");
    }

    $editedValue = match ($scenario) { 'zero' => '0', 'empty' => '', default => '85' };
    $regId = $scenario === 'other_registration' ? 103 : 101;
    $currentUserMock = ['id' => 1, 'nama_lengkap' => 'Dr. Ahmad Fauzi, M.Pd.', 'role' => 'dosen'];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = ['id' => 10, 'tab' => 'nilai'];
    $_POST = [
        'action' => 'save_nilai_detail', 'ajax' => '1', 'csrf_token' => 'csrf_test_token',
        'reg_id' => $regId, 'detail' => ['t1' => $editedValue, 't2' => '90'], 'edited_grade_keys' => ['t1'],
    ];
    register_shutdown_function(function () use ($pdoFixture, $scenario, $today, $editedValue, $regId) {
        $reply = json_decode(ob_get_clean(), true, 512, JSON_THROW_ON_ERROR);
        $stored = $pdoFixture->query('SELECT nilai_detail FROM tutorial_registrations WHERE id = ' . $regId)->fetchColumn();
        if ($scenario === 'other_registration') {
            assertCondition(http_response_code() === 404 && $reply['success'] === false && $stored === null, 'Pendaftaran di luar kelas tidak bisa disimpan');
            return;
        }

        $stored = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        assertCondition($reply['success'] === true && ($stored['t1'] ?? '') === $editedValue, 'Nilai tersimpan secara independen');
        $rows = $pdoFixture->query('SELECT pertemuan_ke, tanggal, status_hadir FROM tutorial_attendance
            WHERE tutorial_class_id = 10 AND user_id = 2 AND pertemuan_ke >= 7 ORDER BY pertemuan_ke')->fetchAll();
        if ($scenario === 'saved') {
            assertCondition($reply['attendance'] === ['saved' => true, 'message' => 'berhasil menyimpan kehadiran mahasiswa'], 'Respons kehadiran berhasil');
            assertCondition(count($rows) === 1 && (int)$rows[0]['pertemuan_ke'] === 8 && $rows[0]['status_hadir'] === 'hadir'
                && $rows[0]['tanggal'] === $today->format('Y-m-d'), 'Kehadiran masuk satu kali pada QR kelas terakhir dengan tanggal WIB');
        } elseif ($scenario === 'no_qr') {
            assertCondition($reply['attendance'] === ['saved' => false, 'message' => 'tidak berhasil menyimpan kehadiran karena dosen belum mengaktifkan qr code'], 'QR kemarin dan QR kelas lain tidak digunakan');
            assertCondition($rows === [], 'Tidak membuat catatan presensi baru saat belum ada QR hari ini');
        } else {
            if ($scenario === 'attendance_error') {
                assertCondition($reply['attendance']['saved'] === false, 'Galat presensi dilaporkan secara terpisah');
            } else {
                assertCondition($reply['attendance'] === null, 'Nilai nol atau kosong tidak memicu presensi meski kolom lain positif');
            }
            assertCondition(count($rows) === 1 && $rows[0]['status_hadir'] === 'absen', 'Status presensi sebelumnya tetap sama saat tidak ada simpan presensi yang berhasil');
        }
    });
    ob_start();
    include $tempDir . '/dosen/detail-kelas.php';
    throw new RuntimeException('Rute simpan nilai seharusnya mengirim JSON dan selesai.');
}

// Jalankan dengan export_csv_mahasiswa atau export_pdf untuk rute yang memanggil exit.
$exportAction = $argv[1] ?? '';
if (in_array($exportAction, ['export_csv_mahasiswa', 'export_pdf', 'export_pdf_nol'], true)) {
    $currentUserMock = ['id' => 99, 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin'];
    setFourHeldMeetings($pdoFixture);
    if ($exportAction === 'export_pdf_nol') {
        // Budi tidak pernah hadir pada pertemuan terlaksana kelas 10 (H = 0).
        $pdoFixture->exec("UPDATE tutorial_attendance SET status_hadir = 'absen' WHERE tutorial_class_id = 10 AND user_id = 3");
        // Dewi (Hukum Keluarga Islam) juga H = 0 di kelas 20, agar urutan jurusan teruji.
        $pdoFixture->exec("INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (20, 4, 1, '2026-09-09', 'absen')");
        // Eko di kelas 30 tanpa pertemuan terlaksana: tidak boleh masuk daftar.
        $pdoFixture->exec("
            INSERT INTO users VALUES (5, 'Eko Prasetyo', '240104', 'mahasiswa', 'Ekonomi Syariah', 'Reguler');
            INSERT INTO tutorial_classes VALUES (30, 'Kelas PAI C', 'Dr. Ahmad Fauzi, M.Pd.', '2026/2027-Ganjil', 'gel1', 'Rabu', '08:00 - 09:30', 'R.103', 30, '2026-09-02 08:00:00');
            INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, gelombang) VALUES (104, 5, 30, 'terdaftar', '2026/2027', 'gel1');
        ");
    }
    register_shutdown_function(function () use ($exportAction) {
        $output = ob_get_clean();
        if ($exportAction === 'export_pdf_nol') {
            assertCondition(str_contains($output, 'DAFTAR MAHASISWA TUTORIAL DENGAN KEHADIRAN NOL'), 'Judul PDF kehadiran nol tampil');
            assertStudentRow($output, 'Budi Santoso', ['Kelas: Kelas PAI A (Senin)', 'Tutor: Dr. Ahmad Fauzi, M.Pd.', 'Pendidikan Agama Islam RPL', '0%', 'Perlu Perhatian']);
            assertStudentRow($output, 'Dewi Lestari', ['Kelas: Kelas PAI B (Selasa)', 'Hukum Keluarga Islam Reguler', '0%']);
            assertCondition(str_contains($output, '<th width="130">Jurusan</th>'), 'PDF kehadiran nol memiliki kolom Jurusan tersendiri');
            assertCondition(strpos($output, 'Dewi Lestari') < strpos($output, 'Budi Santoso'), 'PDF kehadiran nol diurutkan per jurusan (Hukum Keluarga Islam sebelum Pendidikan Agama Islam)');
            assertCondition(!str_contains($output, 'Siti Aminah'), 'Mahasiswa yang pernah hadir tidak masuk PDF kehadiran nol');
            assertCondition(!str_contains($output, 'Eko Prasetyo'), 'Mahasiswa tanpa pertemuan terlaksana tidak masuk PDF kehadiran nol');
            assertCondition(str_contains($output, 'Mahasiswa kehadiran nol: <strong>2</strong>'), 'Ringkasan menghitung dua mahasiswa kehadiran nol');
            return;
        }
        if ($exportAction === 'export_pdf') {
            assertStudentRow($output, 'Siti Aminah', ['75% 3/4', 'Memenuhi Syarat']);
            assertStudentRow($output, 'Budi Santoso', ['50% 2/4', 'Perlu Perhatian']);
            assertStudentRow($output, 'Dewi Lestari', ['- Belum ada pertemuan']);
            assertCondition(str_contains($output, 'Rata-rata Kehadiran: <strong>62.5%</strong>'), 'Ringkasan cetak menghitung rata-rata dari mahasiswa yang memiliki pertemuan');
            return;
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $output);
        rewind($stream);
        $header = fgetcsv($stream, 0, ',', '"', '');
        assertCondition($header !== false && array_slice($header, -2) === ['Persentase Hadir (%)', 'Status Kehadiran'], 'Header CSV memiliki kolom persentase dan status kehadiran');
        $result = [];
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $result[$row[2]] = array_slice($row, -2);
        }
        fclose($stream);
        assertCondition($result === [
            'Budi Santoso' => ['50%', 'Perlu Perhatian'],
            'Siti Aminah' => ['75%', 'Memenuhi Syarat'],
            'Dewi Lestari' => ['-', 'Belum ada pertemuan'],
        ], 'Persentase dan status di CSV cocok dengan rekap mahasiswa');
    });
    renderAdminRekap($tempDir, ['action' => $exportAction]);
    throw new RuntimeException('Rute ekspor seharusnya selesai setelah mengirim keluaran.');
}

echo "=== TEST 1: Dosen Detail Kelas Tab Rekap Kehadiran ===\n";
$currentUserMock = ['id' => 1, 'nama_lengkap' => 'Dr. Ahmad Fauzi, M.Pd.', 'role' => 'dosen'];
$_GET = ['id' => 10, 'tab' => 'rekap_absensi'];

ob_start();
include $tempDir . '/dosen/detail-kelas.php';
$outputDetail = ob_get_clean();

assertCondition(strpos($outputDetail, 'Status Kehadiran Mengajar Dosen') !== false, 'Card Kehadiran Mengajar Dosen tampil');
assertCondition(strpos($outputDetail, 'Matriks Rekapitulasi Presensi Mahasiswa') !== false, 'Card Matriks Presensi Mahasiswa tampil');
assertCondition(strpos($outputDetail, 'Progres Perkuliahan Tutorial:') !== false, 'Progres perkuliahan dosen tertera');
assertCondition(strpos($outputDetail, '6 dari 8 Pertemuan') !== false, 'Pertemuan terlaksana dosen terhitung 6 dari 8');
assertCondition(strpos($outputDetail, 'Siti Aminah') !== false, 'Mahasiswa Siti Aminah tampil');
assertCondition(strpos($outputDetail, 'Budi Santoso') !== false, 'Mahasiswa Budi Santoso tampil');
assertCondition(strpos($outputDetail, '75%') !== false, 'Siti Aminah memiliki persentase kehadiran 75%');
assertCondition(strpos($outputDetail, 'Memenuhi') !== false, 'Status memenuhi syarat teridentifikasi');
assertCondition(strpos($outputDetail, 'Perlu Perhatian') !== false, 'Status perlu perhatian teridentifikasi');
assertCondition(strpos($outputDetail, 'window.print()') !== false, 'Tombol cetak rekapitulasi tersedia');
assertCondition(strpos($outputDetail, 'rekapSearchInput') !== false, 'Input pencarian realtime rekap mahasiswa tersedia');

echo "\n=== TEST 2: Dosen Kelas & Dashboard Quick Access ===\n";
$_GET = [];
ob_start();
include $tempDir . '/dosen/kelas.php';
$outputKelas = ob_get_clean();
assertCondition(strpos($outputKelas, 'tab=rekap_absensi') !== false, 'Tombol shortcut Rekap Absensi ada di dosen/kelas.php');

echo "\n=== TEST 3: Admin Rekap Kehadiran Tutorial (Tab Mahasiswa) ===\n";
$currentUserMock = ['id' => 99, 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin'];
$_GET = ['tab' => 'mahasiswa', 'gelombang_id' => 'active'];

ob_start();
include $tempDir . '/admin/tutorial-rekap-absensi.php';
$outputAdminMhs = ob_get_clean();

assertCondition(strpos($outputAdminMhs, 'Rekapitulasi Kehadiran Tutorial') !== false, 'Judul halaman admin rekap kehadiran tampil');
assertCondition(strpos($outputAdminMhs, 'Matriks Presensi Kumulatif Mahasiswa') !== false, 'Tabel matriks presensi mahasiswa tampil');
assertCondition(strpos($outputAdminMhs, 'Siti Aminah') !== false, 'Mahasiswa terdaftar muncul di tab mahasiswa admin');
assertCondition(strpos($outputAdminMhs, 'Budi Santoso') !== false, 'Mahasiswa terdaftar kedua muncul di tab mahasiswa admin');
assertCondition(strpos($outputAdminMhs, 'export_csv_mahasiswa') !== false, 'Link export CSV mahasiswa tersedia');
assertCondition(strpos($outputAdminMhs, 'Eksport Kehadiran Nol') !== false && strpos($outputAdminMhs, 'action=export_pdf_nol') !== false, 'Tombol Eksport Kehadiran Nol tersedia di tab mahasiswa');
assertCondition(strpos($outputAdminMhs, 'Unduh CSV / Excel') < strpos($outputAdminMhs, 'Eksport Kehadiran Nol'), 'Tombol Eksport Kehadiran Nol berada setelah Unduh CSV');

echo "\n=== TEST 4: Admin Rekap Kehadiran Tutorial (Tab Dosen) ===\n";
$_GET = ['tab' => 'dosen', 'gelombang_id' => 'active'];

ob_start();
include $tempDir . '/admin/tutorial-rekap-absensi.php';
$outputAdminDosen = ob_get_clean();

assertCondition(strpos($outputAdminDosen, 'Matriks Keterlaksanaan Mengajar Dosen per Kelas') !== false, 'Tabel rekap mengajar dosen tampil');
assertCondition(strpos($outputAdminDosen, 'Dr. Ahmad Fauzi, M.Pd.') !== false, 'Dosen pengampu muncul di laporan dosen');
assertCondition(strpos($outputAdminDosen, 'Kelas PAI A') !== false, 'Kelas PAI A muncul di laporan dosen');
assertCondition(strpos($outputAdminDosen, 'Kelas PAI B') !== false, 'Kelas PAI B muncul di laporan dosen');
assertCondition(strpos($outputAdminDosen, '6/8') !== false, 'Progres 6/8 pertemuan tercatat di Kelas PAI A');
assertCondition(strpos($outputAdminDosen, 'Eksport Kehadiran Nol') === false, 'Tombol Eksport Kehadiran Nol tidak tampil di tab dosen');
assertCondition(preg_match('~<td[^>]*data-order="6">\s*<div[^>]*>\s*<span>6/8</span>~', $outputAdminDosen) === 1, 'Progres mengajar diurutkan menurut jumlah pertemuan');
assertCondition(preg_match('~<td[^>]*data-order="2">\s*<span[^>]*>2</span>\s*<small[^>]*>mhs</small>~', $outputAdminDosen) === 1, 'Jumlah peserta diurutkan secara numerik');
assertCondition(strpos($outputAdminDosen, 'export_csv_dosen') !== false, 'Link export CSV dosen tersedia');
assertCondition(!str_contains($outputAdminMhs, 'id="teaching-title"'), 'Grafik dosen hanya muncul pada tab dosen');
assertCondition(substr_count($outputAdminDosen, 'class="teacher-row"') === 1
    && str_contains($outputAdminDosen, 'class="percent-value">75%</strong>')
    && str_contains($outputAdminDosen, 'class="count-value">9</strong>'), 'Grafik menghitung 9 H dari 12 kesempatan tanpa izin, sakit, atau absen');
assertCondition(substr_count($outputAdminDosen, 'class="meeting-bar"') === 8
    && preg_match('~--percent:100%;--count:100%;--pct-color:#047857;--num-color:#047857">\s*P1\s*<strong class="percent-value">100%</strong>\s*<strong class="count-value">2</strong>~', $outputAdminDosen)
    && preg_match('~--percent:50%;--count:50%;--pct-color:#b45309;--num-color:#b45309">\s*P4~', $outputAdminDosen),
    'Batang P1–P8 memakai warna sesuai persentase dan jumlah H');
$pdoFixture->beginTransaction();
$pdoFixture->exec("INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, status_hadir) VALUES (20, 4, 1, 'hadir')");
$combined = renderAdminRekap($tempDir, ['tab' => 'dosen']);
assertCondition(preg_match('~--percent:100%;--count:100%;[^"]+">\s*P1\s*<strong class="percent-value">100%</strong>\s*<strong class="count-value">3</strong>~', $combined),
    'P1 menjumlahkan H kedua kelas pada dosen yang sama');
assertCondition(str_contains($combined, 'class="percent-value">76,9%</strong>')
    && str_contains($combined, 'class="count-value">10</strong>'), 'Grafik menggabungkan 10 H dari 13 kesempatan dua kelas berbeda ukuran');
$pdoFixture->exec("UPDATE tutorial_classes SET dosen_pengampu = 'Dosen B' WHERE id = 20");
$comparison = renderAdminRekap($tempDir, ['tab' => 'dosen']);
$pdoFixture->rollBack();
assertCondition(preg_match('~--percent:100%;--count:50%;--pct-color:#047857;--num-color:#b45309">\s*P1~', $comparison),
    'P1 dengan 1 dari 1 hadir berwarna hijau untuk persentase dan jingga untuk jumlah relatif terhadap 2 H');
assertCondition(substr_count($comparison, 'class="teacher-row"') === 2
    && str_contains($comparison, '--percent:75%;--count:100%')
    && str_contains($comparison, '--percent:100%;--count:11.11%'), 'Grafik membandingkan 9 H dan 1 H dengan persentase masing-masing dosen');
assertCondition(str_contains(renderAdminRekap($tempDir, ['tab' => 'dosen', 'class_id' => 999]), 'Tidak ada mahasiswa dengan dosen'), 'Grafik menangani filter kosong');

echo "\n=== TEST 5: Sidebar Navigation Integration ===\n";
$_SERVER['PHP_SELF'] = '/admin/tutorial-rekap-absensi.php';
$currentUser = ['id' => 99, 'nama_lengkap' => 'Admin LPPAI', 'role' => 'admin'];
$isAdmin = true;
ob_start();
include $tempDir . '/includes/sidebar.php';
$outputSidebar = ob_get_clean();

assertCondition(strpos($outputSidebar, 'tutorial-rekap-absensi.php') !== false, 'Menu tutorial-rekap-absensi.php ada di sidebar');
assertCondition(strpos($outputSidebar, 'Rekap Kehadiran') !== false, 'Label Rekap Kehadiran ada di sidebar');
assertCondition(strpos($outputSidebar, 'page-nav active') !== false, 'Menu aktif saat membuka tutorial-rekap-absensi.php');

echo "\n=== TEST 6: Rekap Mahasiswa Berdasarkan Pertemuan Terlaksana ===\n";
setFourHeldMeetings($pdoFixture);
$outputAdminMhs = renderAdminRekap($tempDir, []);
assertStudentRow($outputAdminMhs, 'Siti Aminah', ['75% 3/4', 'Memenuhi Syarat']);
assertStudentRow($outputAdminMhs, 'Budi Santoso', ['50% 2/4', 'Perlu Perhatian']);
assertStudentRow($outputAdminMhs, 'Dewi Lestari', ['- Belum ada pertemuan']);
assertCondition(preg_match('~<td[^>]*data-order="75">\s*<strong[^>]*>75%</strong>~', $outputAdminMhs) === 1, 'Persentase hadir diurutkan secara numerik');
assertCondition(preg_match('~<td[^>]*data-order="">\s*<strong[^>]*>-</strong>~', $outputAdminMhs) === 1, 'Persentase sebelum ada pertemuan memiliki nilai sortir kosong');
assertCondition(str_contains($outputAdminMhs, '<h3>62.5%</h3>'), 'Rata-rata mengabaikan kelas yang belum memiliki pertemuan');
assertCondition(str_contains(renderAdminRekap($tempDir, ['tab' => 'dosen']), '4/8'), 'Tab dosen juga menghitung pertemuan yang hanya memiliki sesi QR');

foreach (['memenuhi' => 'Siti Aminah', 'rawan' => 'Budi Santoso', 'belum' => 'Dewi Lestari'] as $status => $student) {
    $filtered = renderAdminRekap($tempDir, ['status_kehadiran' => $status]);
    foreach (['Siti Aminah', 'Budi Santoso', 'Dewi Lestari'] as $name) {
        assertCondition(str_contains($filtered, $name) === ($name === $student), "Filter $status memeriksa $name");
    }
}
assertCondition(str_contains(renderAdminRekap($tempDir, ['class_id' => 20]), '<h3>-</h3>'), 'Rata-rata ditampilkan sebagai tanda hubung jika belum ada pertemuan');

$pdoFixture->exec("
    INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, status_hadir)
        VALUES (10, 2, 5, 'hadir'), (10, 2, 6, 'hadir'), (10, 2, 7, 'hadir'), (10, 3, 8, 'absen');
");
assertStudentRow(renderAdminRekap($tempDir, []), 'Siti Aminah', ['75% 6/8', 'Memenuhi Syarat']);

echo "\n=== TEST 7: Jumlah Hadir per Pertemuan di Tab Dosen ===\n";
$dosenClassAttendance = renderAdminRekap($tempDir, ['tab' => 'dosen', 'class_id' => 10]);
assertCondition(str_contains($dosenClassAttendance, '<strong>Hadir / total peserta</strong>'), 'Legenda menjelaskan angka kehadiran');
assertCondition(
    preg_match('~<td[^>]*data-order="2">\s*<div[^>]*title="Pertemuan 1: 2 hadir dari 2 peserta">\s*<strong[^>]*>2/2</strong>\s*<span[^>]*>08/09</span>~', $dosenClassAttendance) === 1,
    'P1 diurutkan menurut jumlah mahasiswa hadir dan menampilkan 2/2 beserta tanggal'
);
assertCondition(
    preg_match('~title="Pertemuan 4: sesi QR tanpa catatan absensi">\s*<strong[^>]*>Belum diisi</strong>\s*<span[^>]*>29/09</span>~', $dosenClassAttendance) === 1,
    'P4 dengan QR saja menampilkan Belum diisi dan tanggal'
);
assertCondition(
    preg_match('~title="Pertemuan 8: 0 hadir dari 2 peserta">\s*<strong[^>]*>0/2</strong>\s*</div>~', $dosenClassAttendance) === 1,
    'P8 dengan absensi tanpa mahasiswa hadir menampilkan 0/2'
);
$dosenClassWithoutMeetings = renderAdminRekap($tempDir, ['tab' => 'dosen', 'class_id' => 20]);
assertCondition(preg_match('~--pct-color:#dc2626;--num-color:#dc2626">\s*P8\s*<strong class="percent-value">0%</strong>~', $dosenClassAttendance)
    && preg_match('~--pct-color:#64748b;--num-color:#64748b">\s*P8\s*<strong class="percent-value">—</strong>~', $dosenClassWithoutMeetings),
    'Grafik membedakan nol H dan pertemuan yang belum terlaksana');
assertCondition(str_contains($dosenClassWithoutMeetings, 'class="percent-value">—</strong>')
    && str_contains($dosenClassWithoutMeetings, 'class="count-value">0</strong>'), 'Grafik kelas tanpa pertemuan menampilkan tanda pisah dan nol H');
assertCondition(
    preg_match('~title="Pertemuan 1: belum terlaksana">\s*<strong[^>]*>—</strong>\s*</div>~', $dosenClassWithoutMeetings) === 1,
    'Pertemuan yang belum terlaksana menampilkan tanda pisah tanpa tanggal'
);

echo "\n=== TEST 8: Editor Presensi Admin ===\n";
assertCondition(preg_match('/<dialog[^>]+id="edit-presensi"[^>]*>/', renderAdminRekap($tempDir, []), $dialogTag) === 1
    && !str_contains($dialogTag[0], 'open'), 'Modal tertutup saat rekap dibuka');
$_SESSION['tutorial_rekap_attendance_saved'] = [101, 2];
$adminEditor = renderAdminRekap($tempDir, ['class_id' => 10, 'q' => 'Siti', 'edit_reg_id' => 101, 'pertemuan' => 2]);
assertCondition(str_contains($adminEditor, 'aria-label="Edit presensi Siti Aminah"'), 'Aksi edit tersedia pada baris mahasiswa');
assertCondition(preg_match('/<dialog[^>]+id="edit-presensi"[^>]*\bopen\b[^>]*>/', $adminEditor) === 1, 'URL editor dan redirect simpan membuka modal');
assertCondition(str_contains($adminEditor, 'Status pertemuan 2') && str_contains($adminEditor, 'value="hadir" selected'), 'Editor memuat status pertemuan terpilih');
assertCondition(str_contains($adminEditor, 'value="2026-09-15"') && str_contains($adminEditor, 'q=Siti'), 'Editor memuat tanggal presensi dan mempertahankan filter');
assertCondition(str_contains($adminEditor, 'Presensi pertemuan 2 berhasil disimpan.') && !isset($_SESSION['tutorial_rekap_attendance_saved']), 'Konfirmasi simpan ditampilkan sekali');
assertCondition(!str_contains(renderAdminRekap($tempDir, ['tab' => 'dosen']), 'id="edit-presensi"'), 'Editor tidak tampil pada tab Dosen');

echo "\n=== TEST 9: Filter Status Kehadiran Nol ===\n";
$pdoFixture->exec("
    INSERT INTO users VALUES (6, 'Farah Nabila', '240105', 'mahasiswa', 'Pendidikan Agama Islam', 'Reguler');
    INSERT INTO tutorial_registrations (id, user_id, tutorial_class_id, status, tahun_ajaran, gelombang) VALUES (105, 6, 10, 'terdaftar', '2026/2027', 'gel1');
");
$zeroFiltered = renderAdminRekap($tempDir, ['status_kehadiran' => 'nol']);
assertCondition(str_contains($zeroFiltered, '<option value="nol" selected>Kehadiran Nol</option>'), 'Opsi filter Kehadiran Nol tampil dan terpilih');
assertCondition(str_contains($zeroFiltered, 'Farah Nabila'), 'Filter Kehadiran Nol menampilkan mahasiswa dengan 0 kali hadir pada kelas terlaksana');
assertCondition(!str_contains($zeroFiltered, 'Siti Aminah') && !str_contains($zeroFiltered, 'Budi Santoso'), 'Filter Kehadiran Nol mengecualikan mahasiswa yang pernah hadir');
assertCondition(!str_contains($zeroFiltered, 'Dewi Lestari'), 'Filter Kehadiran Nol mengecualikan mahasiswa yang kelasnya belum ada pertemuan');
$rawanFiltered = renderAdminRekap($tempDir, ['status_kehadiran' => 'rawan']);
assertCondition(str_contains($rawanFiltered, 'Budi Santoso') && str_contains($rawanFiltered, 'Farah Nabila'), 'Filter Perlu Perhatian (< 75%) tetap mencakup mahasiswa kehadiran nol');

echo "\nSemua $assertionsPassed pengujian fungsi berhasil dengan sempurna!\n";
