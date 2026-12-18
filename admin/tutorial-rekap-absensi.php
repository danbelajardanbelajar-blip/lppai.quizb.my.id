<?php
/**
 * LPPAI Corner - Admin: Rekapitulasi Kehadiran Tutorial Terpadu
 * Rekap Kehadiran Mahasiswa (Matriks P1-P8, H/I/S/A, %, Status Kehadiran)
 * dan Rekap Kehadiran Mengajar Dosen (Progres P1-P8, Tanggal, Status Tuntas/Berjalan).
 */
if (!defined('PAGE_TITLE')) define('PAGE_TITLE', 'Rekap Kehadiran Tutorial');
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$user = getCurrentUser();
$pdo = getDBConnection();
require_once __DIR__ . '/../includes/admin-tutorial-registration.php';
require_once __DIR__ . '/../includes/user-helper.php';

// ── 1. Ambil Periode Gelombang (Default ke Periode Aktif) ──────────────────────
$allGelombang = $pdo->query("SELECT * FROM master_gelombang ORDER BY created_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);

$active_gel = null;
foreach ($allGelombang as $g) {
    if ($g['status'] === 'aktif') {
        $active_gel = $g;
        break;
    }
}
if (!$active_gel && !empty($allGelombang)) {
    $active_gel = $allGelombang[0];
}

$selected_gel_id = isset($_GET['gelombang_id']) ? trim($_GET['gelombang_id']) : 'active';
$current_gel = null;

if ($selected_gel_id === 'all') {
    $current_gel = null;
} elseif (is_numeric($selected_gel_id)) {
    foreach ($allGelombang as $g) {
        if ((int)$g['id'] === (int)$selected_gel_id) {
            $current_gel = $g;
            break;
        }
    }
    if (!$current_gel) {
        $current_gel = $active_gel;
        $selected_gel_id = 'active';
    }
} else {
    $selected_gel_id = 'active';
    $current_gel = $active_gel;
}

// ── 2. Filter & Parameter Tambahan ───────────────────────────────────────────
$activeTab = $_GET['tab'] ?? 'mahasiswa';
if (!in_array($activeTab, ['mahasiswa', 'dosen'], true)) {
    $activeTab = 'mahasiswa';
}

$selectedClassId = (int)($_GET['class_id'] ?? 0);
$selectedDosen = trim((string)($_GET['dosen'] ?? ''));
$selectedJurusan = trim((string)($_GET['jurusan'] ?? ''));
$selectedHari = trim((string)($_GET['hari'] ?? ''));
$studentStatusLabels = [
    'memenuhi' => 'Memenuhi Syarat',
    'rawan' => 'Perlu Perhatian',
    'belum' => 'Belum ada pertemuan',
];
$studentStatusFilters = [
    'all' => 'Semua Status',
    'memenuhi' => $studentStatusLabels['memenuhi'] . ' (≥ 75%)',
    'rawan' => $studentStatusLabels['rawan'] . ' (< 75%)',
    'nol' => 'Kehadiran Nol',
    'belum' => $studentStatusLabels['belum'],
];
$selectedStatus = trim((string)($_GET['status_kehadiran'] ?? 'all'));
if (!isset($studentStatusFilters[$selectedStatus])) {
    $selectedStatus = 'all';
}
$searchQuery = trim((string)($_GET['q'] ?? ''));
$rekapFilters = [
    'tab' => $activeTab,
    'gelombang_id' => $selected_gel_id,
    'class_id' => $selectedClassId,
    'dosen' => $selectedDosen,
    'hari' => $selectedHari,
    'jurusan' => $selectedJurusan,
    'status_kehadiran' => $selectedStatus,
    'q' => $searchQuery,
];
$baseFilterQuery = http_build_query($rekapFilters);
$max_pertemuan = 8;
$editRegId = filter_var($_GET['edit_reg_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editMeeting = filter_var($_GET['pertemuan'] ?? 1, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => $max_pertemuan],
]);
$attendanceEditUrl = static fn(int $regId, int $meeting): string =>
    '?' . http_build_query($rekapFilters + ['edit_reg_id' => $regId, 'pertemuan' => $meeting]) . '#edit-presensi';

// ── 3. Ambil Daftar Kelas Berdasarkan Periode ──────────────────────────────────
$classes = [];
if ($current_gel) {
    $targetYear = str_replace('/', '-', trim($current_gel['tahun_ajaran']));
    $targetSemester = trim($current_gel['semester']);
    $targetGelombang = trim($current_gel['gelombang']);
    $targetYearSem = $targetYear . '-' . $targetSemester;

    $stmtClasses = $pdo->prepare("
        SELECT * FROM tutorial_classes
        WHERE gelombang = ?
          AND (
              TRIM(semester) = ?
              OR REPLACE(TRIM(semester), '/', '-') = ?
              OR semester LIKE ?
          )
        ORDER BY gelombang, hari, nama_kelas
    ");
    $stmtClasses->execute([
        $targetGelombang,
        $targetSemester,
        $targetYearSem,
        '%' . $targetYear . '%'
    ]);
    $classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);
} else {
    $classes = $pdo->query("SELECT * FROM tutorial_classes ORDER BY gelombang, hari, nama_kelas")->fetchAll(PDO::FETCH_ASSOC);
}

$classIds = array_column($classes, 'id');
$classLookup = [];
$uniqueDosenList = [];
$uniqueHariMap = [];
foreach ($classes as $c) {
    $classLookup[$c['id']] = $c;
    if (!empty($c['dosen_pengampu']) && !in_array($c['dosen_pengampu'], $uniqueDosenList, true)) {
        $uniqueDosenList[] = $c['dosen_pengampu'];
    }
    $hariVal = trim((string)($c['hari'] ?? ''));
    if ($hariVal !== '') {
        $hariKey = mb_strtolower($hariVal, 'UTF-8');
        if (!isset($uniqueHariMap[$hariKey])) {
            $uniqueHariMap[$hariKey] = $hariVal;
        }
    }
}
sort($uniqueDosenList);
$hariOrder = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, 'sabtu' => 6, 'minggu' => 7];
$uniqueHariList = array_values($uniqueHariMap);
usort($uniqueHariList, function ($a, $b) use ($hariOrder) {
    $ka = mb_strtolower($a, 'UTF-8');
    $kb = mb_strtolower($b, 'UTF-8');
    $oa = $hariOrder[$ka] ?? 99;
    $ob = $hariOrder[$kb] ?? 99;
    if ($oa !== $ob) {
        return $oa <=> $ob;
    }
    return strcasecmp($a, $b);
});

// ── 4. Ambil Data Mahasiswa, Absensi, dan Sesi QR ──────────────────────────────
$students = [];
$uniqueJurusanList = [];
$attendanceMap = []; // [class_id => [user_id => [pertemuan_ke => status]]]
$classMeetingDates = []; // [class_id => [pertemuan_ke => tanggal]]
$classMeetingHadir = []; // [class_id => [pertemuan_ke => countHadir]]
$classMeetingFilled = []; // [class_id => [pertemuan_ke => countTotalFilled]]
$qrSessionsByClass = []; // [class_id => [pertemuan_ke => qrRow]]

if (!empty($classIds)) {
    $inClassPlaceholders = implode(',', array_fill(0, count($classIds), '?'));

    // Mahasiswa terdaftar
    $sqlStudents = "
        SELECT tr.id as reg_id, tr.user_id, tr.tutorial_class_id,
               u.nama_lengkap, u.nim, u.program_studi, u.jenis_program,
               tc.nama_kelas, tc.dosen_pengampu, tc.hari, tc.jam, tc.ruangan, tc.semester, tc.gelombang
        FROM tutorial_registrations tr
        JOIN users u ON tr.user_id = u.id
        JOIN tutorial_classes tc ON tr.tutorial_class_id = tc.id
        WHERE tr.tutorial_class_id IN ($inClassPlaceholders)
        ORDER BY tc.nama_kelas ASC, u.nama_lengkap ASC
    ";
    $stmtSt = $pdo->prepare($sqlStudents);
    $stmtSt->execute($classIds);
    $allStudents = $stmtSt->fetchAll(PDO::FETCH_ASSOC);

    $jurusanMap = [];
    foreach ($allStudents as $st) {
        $prodiVal = trim((string)($st['program_studi'] ?? ''));
        if ($prodiVal !== '') {
            $prodiKey = mb_strtolower($prodiVal, 'UTF-8');
            if (!isset($jurusanMap[$prodiKey])) {
                $jurusanMap[$prodiKey] = $prodiVal;
            }
        }
    }
    $uniqueJurusanList = array_values($jurusanMap);
    natcasesort($uniqueJurusanList);
    $uniqueJurusanList = array_values($uniqueJurusanList);

    // Filter mahasiswa jika ada filter kelas, dosen, hari, jurusan, status, search
    foreach ($allStudents as $st) {
        if ($selectedClassId > 0 && (int)$st['tutorial_class_id'] !== $selectedClassId) {
            continue;
        }
        if ($selectedDosen !== '' && $st['dosen_pengampu'] !== $selectedDosen) {
            continue;
        }
        if ($selectedHari !== '' && mb_strtolower(trim((string)($st['hari'] ?? '')), 'UTF-8') !== mb_strtolower($selectedHari, 'UTF-8')) {
            continue;
        }
        if ($selectedJurusan !== '' && mb_strtolower(trim((string)($st['program_studi'] ?? '')), 'UTF-8') !== mb_strtolower($selectedJurusan, 'UTF-8')) {
            continue;
        }
        if ($searchQuery !== '') {
            $sqLower = mb_strtolower($searchQuery, 'UTF-8');
            $nameMatch = mb_stripos($st['nama_lengkap'], $sqLower) !== false;
            $nimMatch = mb_stripos($st['nim'], $sqLower) !== false;
            if (!$nameMatch && !$nimMatch) {
                continue;
            }
        }
        $students[] = $st;
    }

    // Catatan absensi
    $sqlAtt = "
        SELECT tutorial_class_id, user_id, pertemuan_ke, status_hadir, tanggal
        FROM tutorial_attendance
        WHERE tutorial_class_id IN ($inClassPlaceholders)
        ORDER BY pertemuan_ke ASC
    ";
    $stmtAtt = $pdo->prepare($sqlAtt);
    $stmtAtt->execute($classIds);
    $allAttendanceRows = $stmtAtt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($allAttendanceRows as $row) {
        $cid = (int)$row['tutorial_class_id'];
        $uid = (int)$row['user_id'];
        $p = (int)$row['pertemuan_ke'];
        $st = strtolower(trim((string)$row['status_hadir']));

        $attendanceMap[$cid][$uid][$p] = $st;

        if (!empty($row['tanggal']) && empty($classMeetingDates[$cid][$p])) {
            $classMeetingDates[$cid][$p] = $row['tanggal'];
        }
        if (in_array($st, ['hadir', 'izin', 'sakit', 'absen'], true)) {
            $classMeetingFilled[$cid][$p] = ($classMeetingFilled[$cid][$p] ?? 0) + 1;
            if ($st === 'hadir') {
                $classMeetingHadir[$cid][$p] = ($classMeetingHadir[$cid][$p] ?? 0) + 1;
            }
        }
    }

    // Sesi QR
    $sqlQr = "
        SELECT tutorial_class_id, pertemuan_ke, created_at, expires_at
        FROM tutorial_qr_sessions
        WHERE tutorial_class_id IN ($inClassPlaceholders)
        ORDER BY pertemuan_ke ASC
    ";
    $stmtQr = $pdo->prepare($sqlQr);
    $stmtQr->execute($classIds);
    $allQrRows = $stmtQr->fetchAll(PDO::FETCH_ASSOC);

    foreach ($allQrRows as $qr) {
        $cid = (int)$qr['tutorial_class_id'];
        $p = (int)$qr['pertemuan_ke'];
        if (!isset($qrSessionsByClass[$cid][$p])) {
            $qrSessionsByClass[$cid][$p] = $qr;
        }
        if (empty($classMeetingDates[$cid][$p]) && !empty($qr['created_at'])) {
            $classMeetingDates[$cid][$p] = substr($qr['created_at'], 0, 10);
        }
    }
}

// Koreksi satu catatan presensi menggunakan pendaftaran mahasiswa di rekap yang aktif.
$editStudent = null;
$editError = '';
$editSaved = false;
$editRecord = null;
$isAttendanceEditPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'edit_attendance';
$editableStatuses = ['belum' => 'Belum diisi', 'hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'absen' => 'Alpa'];
if ($activeTab === 'mahasiswa' && $editRegId !== false && $editMeeting !== false) {
    foreach ($students as $st) {
        if ((int)$st['reg_id'] === $editRegId) {
            $editStudent = $st;
            break;
        }
    }
}

if ($editStudent) {
    $editKey = [(int)$editStudent['tutorial_class_id'], (int)$editStudent['user_id'], $editMeeting];
    $selectRecord = 'SELECT status_hadir, tanggal FROM tutorial_attendance
        WHERE tutorial_class_id = ? AND user_id = ? AND pertemuan_ke = ?';
    $recordVersion = static fn(?array $record): string =>
        hash('sha256', json_encode([$editRegId, $editMeeting, $record['status_hadir'] ?? null, $record['tanggal'] ?? null]));
}

if ($isAttendanceEditPost) {
    $token = $_POST['csrf_token'] ?? null;
    $status = $_POST['status_hadir'] ?? null;
    $date = $_POST['tanggal'] ?? '';
    $parsedDate = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if (!is_string($token) || !verifyCsrf($token)) {
        http_response_code(403);
        $editError = 'Sesi tidak valid. Muat ulang halaman sebelum menyimpan.';
    } elseif (!$editStudent || !isset($_GET['pertemuan']) || !is_string($status) || !isset($editableStatuses[$status])) {
        http_response_code(422);
        $editError = 'Mahasiswa, pertemuan, atau status presensi tidak valid.';
    } elseif ($status !== 'belum' && (!$parsedDate || $parsedDate->format('Y-m-d') !== $date)) {
        http_response_code(422);
        $editError = 'Isi tanggal pertemuan yang valid untuk status ini.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $registration = $pdo->prepare('SELECT id FROM tutorial_registrations
                WHERE id = ? AND tutorial_class_id = ? AND user_id = ?' . $lock);
            $registration->execute([$editRegId, $editKey[0], $editKey[1]]);
            if (!$registration->fetchColumn()) {
                throw new DomainException('Pendaftaran mahasiswa sudah berubah. Buka ulang rekap.');
            }

            $record = $pdo->prepare($selectRecord . $lock);
            $record->execute($editKey);
            $current = $record->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($recordVersion($current) !== ($_POST['attendance_version'] ?? null)) {
                throw new DomainException('Presensi ini sudah diperbarui. Periksa catatan terbaru sebelum menyimpan.');
            }

            if ($status === 'belum') {
                $pdo->prepare('DELETE FROM tutorial_attendance
                    WHERE tutorial_class_id = ? AND user_id = ? AND pertemuan_ke = ?')->execute($editKey);
            } elseif ($current) {
                $pdo->prepare('UPDATE tutorial_attendance SET status_hadir = ?, tanggal = ?
                    WHERE tutorial_class_id = ? AND user_id = ? AND pertemuan_ke = ?')
                    ->execute(array_merge([$status, $date], $editKey));
            } else {
                $pdo->prepare('INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, status_hadir, tanggal)
                    VALUES (?, ?, ?, ?, ?)')->execute(array_merge($editKey, [$status, $date]));
            }
            $pdo->commit();
            $_SESSION['tutorial_rekap_attendance_saved'] = [$editRegId, $editMeeting];
            header('Location: ' . $attendanceEditUrl($editRegId, $editMeeting), true, 303);
            exit;
        } catch (DomainException | PDOException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof DomainException) {
                http_response_code(409);
                $editError = $error->getMessage();
            } else {
                error_log('Koreksi presensi tutorial oleh admin gagal: ' . $error->getMessage());
                http_response_code(500);
                $editError = 'Presensi gagal disimpan. Silakan coba lagi.';
            }
        }
    }
} elseif ($editStudent && ($_SESSION['tutorial_rekap_attendance_saved'] ?? null) === [$editRegId, $editMeeting]) {
    unset($_SESSION['tutorial_rekap_attendance_saved']);
    $editSaved = true;
}

if ($editStudent) {
    $record = $pdo->prepare($selectRecord);
    $record->execute($editKey);
    $editRecord = $record->fetch(PDO::FETCH_ASSOC) ?: null;
    $editStatus = strtolower(trim((string)($editRecord['status_hadir'] ?? 'belum')));
    $editDate = $editRecord['tanggal'] ?? $classMeetingDates[$editKey[0]][$editMeeting] ?? '';
}

$isEditPanelRequest = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($_GET['edit_panel'] ?? '') === '1';
$showEditModal = $activeTab === 'mahasiswa' && ($editStudent || $editError !== '' || isset($_GET['edit_reg_id']));
$editPanel = '';
if ($showEditModal || $isEditPanelRequest) {
    ob_start();
    ?>
    <div data-presensi-edit-panel>
        <?php if ($editError !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= sanitize($editError) ?></div>
        <?php elseif ($editSaved): ?>
            <div class="alert alert-success" role="status">✓ Presensi pertemuan <?= $editMeeting ?> berhasil disimpan.</div>
        <?php endif; ?>
        <?php if ($editStudent): ?>
            <p style="margin-bottom:12px;">
                <strong><?= sanitize($editStudent['nama_lengkap']) ?></strong>
                · <?= sanitize($editStudent['nim']) ?> · <?= sanitize($editStudent['nama_kelas']) ?>
            </p>
            <nav aria-label="Pilih pertemuan untuk diedit" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:16px;">
                <?php for ($meeting = 1; $meeting <= $max_pertemuan; $meeting++): ?>
                    <a href="<?= sanitize($attendanceEditUrl($editRegId, $meeting)) ?>" data-no-spa data-presensi-edit-link
                       class="btn btn-sm <?= $meeting === $editMeeting ? 'btn-primary' : 'btn-outline' ?>"
                       <?= $meeting === $editMeeting ? 'aria-current="page"' : '' ?>>P<?= $meeting ?></a>
                <?php endfor; ?>
            </nav>
            <form method="POST" action="<?= sanitize($attendanceEditUrl($editRegId, $editMeeting)) ?>" data-no-spa>
                <input type="hidden" name="action" value="edit_attendance">
                <input type="hidden" name="csrf_token" value="<?= sanitize(csrfToken()) ?>">
                <input type="hidden" name="attendance_version" value="<?= $recordVersion($editRecord) ?>">
                <div style="display:flex;flex-wrap:wrap;gap:16px;margin-bottom:8px;">
                    <div>
                        <label for="edit-attendance-status" style="display:block;font-weight:600;">Status pertemuan <?= $editMeeting ?></label>
                        <select id="edit-attendance-status" name="status_hadir" class="form-control" required>
                            <?php foreach ($editableStatuses as $code => $label): ?>
                                <option value="<?= $code ?>" <?= $editStatus === $code ? 'selected' : '' ?>><?= sanitize($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="edit-attendance-date" style="display:block;font-weight:600;">Tanggal pertemuan</label>
                        <input id="edit-attendance-date" type="date" name="tanggal" class="form-control" value="<?= sanitize($editDate) ?>" aria-describedby="edit-attendance-date-help">
                    </div>
                </div>
                <p id="edit-attendance-date-help" style="color:#475569;margin-bottom:12px;">
                    Tanggal wajib diisi untuk Hadir, Izin, Sakit, atau Alpa. Pilih Belum diisi untuk mengosongkan catatan pertemuan ini.
                </p>
                <button type="submit" class="btn btn-primary">Simpan Presensi</button>
                <a href="?<?= sanitize($baseFilterQuery) ?>" class="btn btn-outline" data-no-spa data-presensi-edit-close>Tutup Edit</a>
            </form>
        <?php else: ?>
            <?php if ($editError === ''): ?>
                <p>Mahasiswa atau pertemuan tidak ditemukan untuk filter yang dipilih.</p>
            <?php endif; ?>
            <a href="?<?= sanitize($baseFilterQuery) ?>" class="btn btn-outline" data-no-spa data-presensi-edit-close>Kembali ke Rekap</a>
        <?php endif; ?>
    </div>
    <?php
    $editPanel = ob_get_clean();
}
if ($isEditPanelRequest) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store');
    echo $editPanel;
    exit;
}

$heldMeetingsByClass = [];
$nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$todayWib = $nowWib->format('Y-m-d');
$isAfter16Wib = ((int)$nowWib->format('H') >= 16);
$autoAbsenMeetingsByClass = [];

foreach ($classIds as $cid) {
    for ($p = 1; $p <= $max_pertemuan; $p++) {
        if (isset($classMeetingFilled[$cid][$p]) || isset($qrSessionsByClass[$cid][$p])) {
            $heldMeetingsByClass[$cid][] = $p;
            $mDate = substr((string)($classMeetingDates[$cid][$p] ?? ''), 0, 10);
            if ($mDate !== '' && ($mDate < $todayWib || ($mDate === $todayWib && $isAfter16Wib))) {
                $autoAbsenMeetingsByClass[$cid][$p] = true;
            }
        }
    }
}

// Pertemuan terlaksana yang melewati pukul 16:00 WIB otomatis menganggap status 'belum' menjadi 'absen' (A).
foreach ($students as $st) {
    $cid = (int)$st['tutorial_class_id'];
    $uid = (int)$st['user_id'];
    if (empty($autoAbsenMeetingsByClass[$cid])) continue;
    foreach ($autoAbsenMeetingsByClass[$cid] as $p => $_unused) {
        $rawSt = $attendanceMap[$cid][$uid][$p] ?? 'belum';
        if ($rawSt === '' || $rawSt === 'belum') {
            $attendanceMap[$cid][$uid][$p] = 'absen';
        }
    }
}

// ── 5. Komputasi Rekapitulasi Mahasiswa ────────────────────────────────────────
$studentSummaries = [];
$filteredStudents = [];
$studentStatusCounts = ['memenuhi' => 0, 'rawan' => 0, 'belum' => 0];
$sumPercentages = 0;

foreach ($students as $st) {
    $cid = (int)$st['tutorial_class_id'];
    $uid = (int)$st['user_id'];

    $heldMeetings = $heldMeetingsByClass[$cid] ?? [];
    $heldCount = count($heldMeetings);
    $h = 0; $iz = 0; $sk = 0; $ab = 0;
    foreach ($heldMeetings as $p) {
        $status = $attendanceMap[$cid][$uid][$p] ?? 'belum';
        if ($status === 'hadir') $h++;
        elseif ($status === 'izin') $iz++;
        elseif ($status === 'sakit') $sk++;
        elseif ($status === 'absen') $ab++;
    }

    $pct = $heldCount > 0 ? ($h / $heldCount) * 100 : null;
    $studentStatus = $pct === null ? 'belum' : ($pct >= 75 ? 'memenuhi' : 'rawan');
    $isZeroAttendance = ($heldCount > 0 && $h === 0);
    if ($selectedStatus === 'nol') {
        if (!$isZeroAttendance) {
            continue;
        }
    } elseif ($selectedStatus !== 'all' && $selectedStatus !== $studentStatus) {
        continue;
    }

    $studentStatusCounts[$studentStatus]++;
    if ($pct !== null) {
        $sumPercentages += $pct;
    }

    $studentSummaries[$st['reg_id']] = [
        'hadir' => $h,
        'izin' => $iz,
        'sakit' => $sk,
        'absen' => $ab,
        'held_count' => $heldCount,
        'persen' => $pct,
        'persen_label' => $pct === null ? '-' : round($pct, 1) . '%',
        'status' => $studentStatus,
    ];
    $filteredStudents[] = $st;
}

$totalWithMeetings = $studentStatusCounts['memenuhi'] + $studentStatusCounts['rawan'];
$avgStudentAttendance = $totalWithMeetings > 0
    ? round($sumPercentages / $totalWithMeetings, 1) . '%'
    : '-';

// Data tren kehadiran mahasiswa per pertemuan (P1..P8) sesuai filter aktif.
$meetingTrend = [];
for ($p = 1; $p <= $max_pertemuan; $p++) {
    $meetingTrend[$p] = ['hadir' => 0, 'total' => 0, 'pct' => null];
}
foreach ($filteredStudents as $st) {
    $cid = (int)$st['tutorial_class_id'];
    $uid = (int)$st['user_id'];
    $heldMeetings = $heldMeetingsByClass[$cid] ?? [];
    foreach ($heldMeetings as $p) {
        $meetingTrend[$p]['total']++;
        if (($attendanceMap[$cid][$uid][$p] ?? 'belum') === 'hadir') {
            $meetingTrend[$p]['hadir']++;
        }
    }
}
$meetingTrendLabels = [];
$meetingTrendPcts = [];
$meetingTrendHadir = [];
$meetingTrendTotals = [];
for ($p = 1; $p <= $max_pertemuan; $p++) {
    $tot = $meetingTrend[$p]['total'];
    $hdr = $meetingTrend[$p]['hadir'];
    $meetingTrendLabels[] = 'P' . $p;
    $meetingTrendHadir[] = $hdr;
    $meetingTrendTotals[] = $tot;
    $meetingTrendPcts[] = $tot > 0 ? round(($hdr / $tot) * 100, 1) : null;
}

// ── 6. Komputasi Rekapitulasi Mengajar Dosen ──────────────────────────────────
$dosenClassReports = [];
$totalDosenCompletedClasses = 0;
$totalConductedAllClasses = 0;

foreach ($classes as $c) {
    if ($selectedClassId > 0 && (int)$c['id'] !== $selectedClassId) {
        continue;
    }
    if ($selectedDosen !== '' && $c['dosen_pengampu'] !== $selectedDosen) {
        continue;
    }
    if ($selectedHari !== '' && mb_strtolower(trim((string)($c['hari'] ?? '')), 'UTF-8') !== mb_strtolower($selectedHari, 'UTF-8')) {
        continue;
    }

    $cid = (int)$c['id'];
    $heldMeetings = $heldMeetingsByClass[$cid] ?? [];
    $meetingsConducted = count($heldMeetings);
    $meetingsDetail = [];

    for ($p = 1; $p <= $max_pertemuan; $p++) {
        $filledCount = $classMeetingFilled[$cid][$p] ?? 0;
        $hadirCount = $classMeetingHadir[$cid][$p] ?? 0;
        $isHeld = in_array($p, $heldMeetings, true);

        $meetingsDetail[$p] = [
            'pertemuan_ke' => $p,
            'is_held' => $isHeld,
            'tanggal' => $classMeetingDates[$cid][$p] ?? null,
            'hadir' => $hadirCount,
            'total_diisi' => $filledCount
        ];
    }

    $conductedPct = round(($meetingsConducted / $max_pertemuan) * 100);
    $isCompleted = ($meetingsConducted >= $max_pertemuan);
    if ($isCompleted) {
        $totalDosenCompletedClasses++;
    }
    $totalConductedAllClasses += $meetingsConducted;

    // Hitung jumlah mahasiswa di kelas ini
    $classStudentCount = 0;
    foreach ($allStudents ?? [] as $st) {
        if ((int)$st['tutorial_class_id'] === $cid) {
            $classStudentCount++;
        }
    }

    $dosenClassReports[] = [
        'class' => $c,
        'student_count' => $classStudentCount,
        'conducted_count' => $meetingsConducted,
        'conducted_pct' => $conductedPct,
        'is_completed' => $isCompleted,
        'meetings_detail' => $meetingsDetail
    ];
}

$avgConductedMeetings = count($dosenClassReports) > 0 ? round($totalConductedAllClasses / count($dosenClassReports), 1) : 0;

// ── 7. Handle Export CSV: Mahasiswa atau Dosen ────────────────────────────────
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'export_csv_mahasiswa') {
        $filename = 'rekap-kehadiran-mahasiswa-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // UTF-8 BOM agar Excel membuka dengan rapi
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($out, [
            'No', 'NIM', 'Nama Mahasiswa', 'Program Studi', 'Jenis Program',
            'Kelas Tutorial', 'Dosen Pengampu', 'Jadwal', 'Ruangan',
            'P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7', 'P8',
            'Total Hadir (H)', 'Total Izin (I)', 'Total Sakit (S)', 'Total Alpa (A)',
            'Persentase Hadir (%)', 'Status Kehadiran'
        ], ',', '"', '');

        $no = 1;
        foreach ($filteredStudents as $st) {
            $cid = (int)$st['tutorial_class_id'];
            $uid = (int)$st['user_id'];
            $sum = $studentSummaries[$st['reg_id']];

            $row = [
                $no++,
                "'" . $st['nim'],
                $st['nama_lengkap'],
                $st['program_studi'],
                $st['jenis_program'] ?? 'Reguler',
                $st['nama_kelas'],
                $st['dosen_pengampu'],
                $st['hari'] . ', ' . $st['jam'],
                $st['ruangan']
            ];

            for ($p = 1; $p <= 8; $p++) {
                $statusVal = $attendanceMap[$cid][$uid][$p] ?? 'belum';
                $label = '-';
                if ($statusVal === 'hadir') $label = 'H';
                elseif ($statusVal === 'izin') $label = 'I';
                elseif ($statusVal === 'sakit') $label = 'S';
                elseif ($statusVal === 'absen') $label = 'A';
                $row[] = $label;
            }

            $row[] = $sum['hadir'];
            $row[] = $sum['izin'];
            $row[] = $sum['sakit'];
            $row[] = $sum['absen'];
            $row[] = $sum['persen_label'];
            $row[] = $studentStatusLabels[$sum['status']];

            fputcsv($out, $row, ',', '"', '');
        }
        fclose($out);
        exit;
    }

    if ($_GET['action'] === 'export_csv_dosen') {
        $filename = 'rekap-kehadiran-dosen-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

        fputcsv($out, [
            'No', 'Dosen Pengampu', 'Kelas Tutorial', 'Jadwal', 'Ruangan',
            'Semester', 'Gelombang', 'Total Mahasiswa',
            'P1', 'P2', 'P3', 'P4', 'P5', 'P6', 'P7', 'P8',
            'Pertemuan Terlaksana', 'Persentase (%)', 'Status Perkuliahan'
        ]);

        $no = 1;
        foreach ($dosenClassReports as $rep) {
            $c = $rep['class'];
            $row = [
                $no++,
                $c['dosen_pengampu'],
                $c['nama_kelas'],
                $c['hari'] . ', ' . $c['jam'],
                $c['ruangan'],
                $c['semester'],
                $c['gelombang'],
                $rep['student_count']
            ];

            for ($p = 1; $p <= 8; $p++) {
                $det = $rep['meetings_detail'][$p];
                $row[] = $det['is_held'] ? ('✓ (' . ($det['tanggal'] ? date('d/m/y', strtotime($det['tanggal'])) : 'Ada') . ')') : '-';
            }

            $row[] = $rep['conducted_count'] . '/8';
            $row[] = $rep['conducted_pct'] . '%';
            $row[] = $rep['is_completed'] ? 'Tuntas' : ($rep['conducted_count'] > 0 ? 'Sedang Berjalan' : 'Belum Mulai');

            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    if ($_GET['action'] === 'export_pdf' || $_GET['action'] === 'export_pdf_nol') {
        // Mode "Kehadiran Nol": hanya mahasiswa dengan 0 kali hadir dari pertemuan yang sudah terlaksana.
        $isZeroAttendanceExport = $_GET['action'] === 'export_pdf_nol';
        if ($isZeroAttendanceExport) {
            $activeTab = 'mahasiswa';
            $filteredStudents = array_values(array_filter(
                $filteredStudents,
                static fn(array $st): bool => ($studentSummaries[$st['reg_id']]['held_count'] ?? 0) > 0
                    && ($studentSummaries[$st['reg_id']]['hadir'] ?? 0) === 0
            ));
            // Urutkan per jurusan (prodi kosong di akhir), lalu nama mahasiswa.
            usort($filteredStudents, static function (array $a, array $b): int {
                $jurA = mb_strtolower(trim((string)($a['program_studi'] ?? '')), 'UTF-8');
                $jurB = mb_strtolower(trim((string)($b['program_studi'] ?? '')), 'UTF-8');
                if ($jurA !== $jurB) {
                    if ($jurA === '') return 1;
                    if ($jurB === '') return -1;
                    return strcmp($jurA, $jurB);
                }
                return strcmp(
                    mb_strtolower((string)($a['nama_lengkap'] ?? ''), 'UTF-8'),
                    mb_strtolower((string)($b['nama_lengkap'] ?? ''), 'UTF-8')
                );
            });
            $zeroAbsenTotal = 0;
            $zeroIzinSakitTotal = 0;
            foreach ($filteredStudents as $zeroSt) {
                $zeroSum = $studentSummaries[$zeroSt['reg_id']];
                $zeroAbsenTotal += $zeroSum['absen'];
                $zeroIzinSakitTotal += $zeroSum['izin'] + $zeroSum['sakit'];
            }
        }
        $dtNow = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
        $indonesianMonths = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
        ];
        $printDateFormatted = $dtNow->format('j') . ' ' . $indonesianMonths[(int)$dtNow->format('n')] . ' ' . $dtNow->format('Y') . ', ' . $dtNow->format('H:i') . ' WIB';
        $signatureDate = $dtNow->format('j') . ' ' . $indonesianMonths[(int)$dtNow->format('n')] . ' ' . $dtNow->format('Y');

        $backUrl = '?' . $baseFilterQuery;
        $periodeLabel = $current_gel
            ? ($current_gel['tahun_ajaran'] . ' (' . $current_gel['gelombang'] . ' - ' . $current_gel['semester'] . ')')
            : 'Semua Periode';
        $kelasLabel = ($selectedClassId > 0 && isset($classLookup[$selectedClassId]))
            ? ($classLookup[$selectedClassId]['nama_kelas'] . ' (' . $classLookup[$selectedClassId]['hari'] . ', ' . $classLookup[$selectedClassId]['jam'] . ')')
            : 'Semua Kelas';
        $statusLabel = $studentStatusFilters[$selectedStatus];
        $docTitle = $isZeroAttendanceExport
            ? 'DAFTAR MAHASISWA TUTORIAL DENGAN KEHADIRAN NOL'
            : ($activeTab === 'dosen'
                ? 'REKAPITULASI KEHADIRAN MENGAJAR DOSEN TUTORIAL'
                : 'REKAPITULASI KEHADIRAN MAHASISWA TUTORIAL');
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?= htmlspecialchars($docTitle, ENT_QUOTES, 'UTF-8') ?></title>
            <link rel="icon" href="<?= BASE_URL ?>/assets/logo.svg" type="image/svg+xml">
            <style>
                @page { size: A4 landscape; margin: 10mm; }
                * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
                body { margin: 0; padding: 0; background: #e2e8f0; color: #0f172a; font-family: Arial, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; font-size: 9pt; line-height: 1.35; }
                .toolbar-screen { background: #ffffff; border-bottom: 1.5px solid #cbd5e1; padding: 12px 24px; position: sticky; top: 0; z-index: 1000; box-shadow: 0 2px 8px rgba(0,0,0,0.06); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
                .toolbar-screen .actions-left, .toolbar-screen .actions-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
                .btn-toolbar { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: none; }
                .btn-back { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
                .btn-print { background: #dc2626; color: #ffffff; }
                .badge-info-stat { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; }
                .page-sheet { width: 297mm; min-height: 210mm; padding: 12mm; margin: 16px auto; background: #ffffff; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
                .kop-surat { display: flex; align-items: center; gap: 14px; padding-bottom: 10px; border-bottom: 3px double #0f172a; margin-bottom: 12px; }
                .kop-logo { width: 62px; height: 62px; object-fit: contain; flex-shrink: 0; }
                .kop-text { flex: 1; text-align: center; }
                .kop-text h1 { margin: 0; font-size: 13pt; font-weight: 800; text-transform: uppercase; color: #0f172a; }
                .kop-text h2 { margin: 2px 0 0; font-size: 11pt; font-weight: 700; color: #1e293b; }
                .kop-text p { margin: 2px 0 0; font-size: 8.5pt; color: #475569; }
                .doc-heading { text-align: center; margin-bottom: 10px; }
                .doc-heading h3 { margin: 0; font-size: 11.5pt; font-weight: 800; text-transform: uppercase; text-decoration: underline; }
                .filter-summary { display: flex; flex-wrap: wrap; gap: 6px 18px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; font-size: 8.5pt; }
                .filter-summary span strong { color: #0f172a; }
                table.pdf-table { width: 100%; border-collapse: collapse; font-size: 8pt; }
                table.pdf-table th, table.pdf-table td { border: 1px solid #94a3b8; padding: 4px 5px; vertical-align: middle; }
                table.pdf-table th { background: #f1f5f9; color: #0f172a; font-weight: 700; text-align: center; }
                table.pdf-table tbody tr:nth-child(even) { background: #f8fafc; }
                .text-center { text-align: center; }
                .mono { font-family: monospace; }
                .st-h { color: #166534; font-weight: 700; background: #dcfce7; }
                .st-i { color: #0369a1; font-weight: 700; background: #e0f2fe; }
                .st-s { color: #92400e; font-weight: 700; background: #fef3c7; }
                .st-a { color: #ffffff; font-weight: 800; background: #dc2626; }
                .st-b { color: #94a3b8; }
                .doc-footer-area { display: flex; justify-content: space-between; align-items: flex-start; margin-top: 16px; gap: 20px; page-break-inside: avoid; }
                .rekap-box { border: 1px solid #cbd5e1; background: #f8fafc; border-radius: 6px; padding: 8px 12px; font-size: 8.5pt; line-height: 1.5; min-width: 280px; }
                .signature-box { text-align: center; min-width: 220px; font-size: 9pt; }
                .signature-space { height: 52px; }
                @media print {
                    body { background: #ffffff; }
                    .toolbar-screen { display: none !important; }
                    .page-sheet { width: 100%; min-height: auto; margin: 0; padding: 0; box-shadow: none; }
                }
            </style>
        </head>
        <body>
            <div class="toolbar-screen">
                <div class="actions-left">
                    <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-toolbar btn-back">← Kembali ke Rekap</a>
                    <span class="badge-info-stat">
                        <?= $activeTab === 'dosen' ? ('Total: ' . count($dosenClassReports) . ' Kelas') : ('Total: ' . count($filteredStudents) . ' Mahasiswa') ?>
                    </span>
                </div>
                <div class="actions-right">
                    <button type="button" class="btn-toolbar btn-print" onclick="window.print()">📄 Simpan / Cetak PDF</button>
                </div>
            </div>

            <main class="page-sheet">
                <header class="kop-surat">
                    <img src="<?= BASE_URL ?>/assets/logo.svg" alt="Logo LPPAI" class="kop-logo" onerror="this.style.display='none'">
                    <div class="kop-text">
                        <h1>Lembaga Pengembangan Pendidikan Agama Islam (LPPAI)</h1>
                        <h2>Universitas Islam Darul 'Ulum Lamongan</h2>
                        <p>Dicetak pada: <?= htmlspecialchars($printDateFormatted, ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </header>

                <div class="doc-heading">
                    <h3><?= htmlspecialchars($docTitle, ENT_QUOTES, 'UTF-8') ?></h3>
                </div>

                <div class="filter-summary">
                    <span>Periode: <strong><?= htmlspecialchars($periodeLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Kelas: <strong><?= htmlspecialchars($kelasLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Dosen: <strong><?= htmlspecialchars($selectedDosen !== '' ? $selectedDosen : 'Semua Dosen', ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <span>Hari: <strong><?= htmlspecialchars($selectedHari !== '' ? $selectedHari : 'Semua Hari', ENT_QUOTES, 'UTF-8') ?></strong></span>
                    <?php if ($activeTab === 'mahasiswa'): ?>
                        <span>Jurusan: <strong><?= htmlspecialchars($selectedJurusan !== '' ? $selectedJurusan : 'Semua Jurusan', ENT_QUOTES, 'UTF-8') ?></strong></span>
                        <span>Status: <strong><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></strong></span>
                        <?php if ($searchQuery !== ''): ?>
                            <span>Kata Kunci: <strong><?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?></strong></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <?php if ($activeTab === 'mahasiswa'): ?>
                    <table class="pdf-table">
                        <thead>
                            <tr>
                                <th width="26">No</th>
                                <th width="82">NIM</th>
                                <?php if ($isZeroAttendanceExport): ?>
                                <th>Nama Mahasiswa, Kelas &amp; Tutor</th>
                                <th width="130">Jurusan</th>
                                <?php else: ?>
                                <th>Nama Mahasiswa &amp; Prodi</th>
                                <th>Kelas &amp; Dosen</th>
                                <?php endif; ?>
                                <th width="24">P1</th><th width="24">P2</th><th width="24">P3</th><th width="24">P4</th>
                                <th width="24">P5</th><th width="24">P6</th><th width="24">P7</th><th width="24">P8</th>
                                <th width="24">H</th><th width="24">I</th><th width="24">S</th><th width="24">A</th>
                                <th width="42">%</th>
                                <th width="86">Status Kehadiran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($filteredStudents)): ?>
                                <tr><td colspan="18" class="text-center" style="padding:14px;"><?= $isZeroAttendanceExport ? 'Tidak ada mahasiswa dengan kehadiran nol pada filter aktif.' : 'Tidak ada data mahasiswa yang cocok dengan filter aktif.' ?></td></tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($filteredStudents as $st):
                                    $cid = (int)$st['tutorial_class_id'];
                                    $uid = (int)$st['user_id'];
                                    $sum = $studentSummaries[$st['reg_id']];
                                ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td class="mono"><?= htmlspecialchars($st['nim'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <?php if ($isZeroAttendanceExport): ?>
                                    <td>
                                        <strong><?= htmlspecialchars($st['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="color:#475569;">Kelas: <?= htmlspecialchars($st['nama_kelas'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($st['hari'], ENT_QUOTES, 'UTF-8') ?>)</span><br>
                                        <span style="color:#475569;">Tutor: <?= htmlspecialchars($st['dosen_pengampu'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars(trim((string)($st['program_studi'] ?? '')) !== '' ? $st['program_studi'] : '-', ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="color:#475569;"><?= htmlspecialchars($st['jenis_program'] ?? 'Reguler', ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <?php else: ?>
                                    <td>
                                        <strong><?= htmlspecialchars($st['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="color:#475569;"><?= htmlspecialchars($st['program_studi'] ?: '-', ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($st['jenis_program'] ?? 'Reguler', ENT_QUOTES, 'UTF-8') ?>)</span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($st['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($st['hari'], ENT_QUOTES, 'UTF-8') ?>)<br>
                                        <span style="color:#475569;"><?= htmlspecialchars($st['dosen_pengampu'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <?php endif; ?>
                                    <?php for ($p = 1; $p <= 8; $p++):
                                        $stVal = $attendanceMap[$cid][$uid][$p] ?? 'belum';
                                        $cls = 'st-b'; $lbl = '-';
                                        if ($stVal === 'hadir') { $cls = 'st-h'; $lbl = 'H'; }
                                        elseif ($stVal === 'izin') { $cls = 'st-i'; $lbl = 'I'; }
                                        elseif ($stVal === 'sakit') { $cls = 'st-s'; $lbl = 'S'; }
                                        elseif ($stVal === 'absen') { $cls = 'st-a'; $lbl = 'A'; }
                                    ?>
                                        <td class="text-center <?= $cls ?>"><?= $lbl ?></td>
                                    <?php endfor; ?>
                                    <td class="text-center"><strong><?= $sum['hadir'] ?></strong></td>
                                    <td class="text-center"><?= $sum['izin'] ?></td>
                                    <td class="text-center"><?= $sum['sakit'] ?></td>
                                    <td class="text-center"><?= $sum['absen'] ?></td>
                                    <td class="text-center">
                                        <strong><?= $sum['persen_label'] ?></strong>
                                        <?php if ($sum['held_count'] > 0): ?>
                                            <br><?= $sum['hadir'] ?>/<?= $sum['held_count'] ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center" style="font-weight:700;">
                                        <?= $studentStatusLabels[$sum['status']] ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <div class="doc-footer-area">
                        <?php if ($isZeroAttendanceExport): ?>
                        <div class="rekap-box">
                            <strong>Ringkasan Kehadiran Nol:</strong><br>
                            • Mahasiswa kehadiran nol: <strong><?= count($filteredStudents) ?></strong> mahasiswa<br>
                            • Kriteria: sudah ada pertemuan terlaksana, tetapi belum pernah hadir (H = 0)<br>
                            • Total Alpa (A): <strong><?= $zeroAbsenTotal ?></strong> pertemuan<br>
                            • Total Izin/Sakit: <strong><?= $zeroIzinSakitTotal ?></strong> pertemuan
                        </div>
                        <?php else: ?>
                        <div class="rekap-box">
                            <strong>Ringkasan Rekap Mahasiswa:</strong><br>
                            • Total Peserta: <strong><?= count($filteredStudents) ?></strong> mahasiswa<br>
                            • Memenuhi Syarat (&ge; 75%): <strong><?= $studentStatusCounts['memenuhi'] ?></strong> mahasiswa<br>
                            • Perlu Perhatian (&lt; 75%): <strong><?= $studentStatusCounts['rawan'] ?></strong> mahasiswa<br>
                            • Belum ada pertemuan: <strong><?= $studentStatusCounts['belum'] ?></strong> mahasiswa<br>
                            • Rata-rata Kehadiran: <strong><?= $avgStudentAttendance ?></strong>
                        </div>
                        <?php endif; ?>
                        <div class="signature-box">
                            Lamongan, <?= htmlspecialchars($signatureDate, ENT_QUOTES, 'UTF-8') ?><br>
                            <strong>Koordinator Tutorial LPPAI</strong>
                            <div class="signature-space"></div>
                            <strong>( _______________________ )</strong>
                        </div>
                    </div>
                <?php else: ?>
                    <table class="pdf-table">
                        <thead>
                            <tr>
                                <th width="26">No</th>
                                <th>Dosen Pengampu</th>
                                <th>Kelas &amp; Jadwal</th>
                                <th width="46">Peserta</th>
                                <th width="42">P1</th><th width="42">P2</th><th width="42">P3</th><th width="42">P4</th>
                                <th width="42">P5</th><th width="42">P6</th><th width="42">P7</th><th width="42">P8</th>
                                <th width="58">Progres</th>
                                <th width="76">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($dosenClassReports)): ?>
                                <tr><td colspan="14" class="text-center" style="padding:14px;">Tidak ada data kelas dosen yang cocok dengan filter aktif.</td></tr>
                            <?php else: ?>
                                <?php $no = 1; foreach ($dosenClassReports as $rep): $c = $rep['class']; ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($c['dosen_pengampu'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="color:#475569;">Ruangan: <?= htmlspecialchars($c['ruangan'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td>
                                        <strong><?= htmlspecialchars($c['nama_kelas'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <span style="color:#475569;"><?= htmlspecialchars($c['hari'] . ', ' . $c['jam'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="text-center"><?= $rep['student_count'] ?></td>
                                    <?php for ($p = 1; $p <= 8; $p++):
                                        $det = $rep['meetings_detail'][$p];
                                        $dateStr = $det['tanggal'] ? date('d/m', strtotime($det['tanggal'])) : 'Ada';
                                    ?>
                                        <td class="text-center <?= $det['is_held'] ? 'st-h' : 'st-b' ?>">
                                            <?= $det['is_held'] ? ('✓<br><small>' . htmlspecialchars($dateStr, ENT_QUOTES, 'UTF-8') . '</small>') : '-' ?>
                                        </td>
                                    <?php endfor; ?>
                                    <td class="text-center"><strong><?= $rep['conducted_count'] ?>/8</strong> (<?= $rep['conducted_pct'] ?>%)</td>
                                    <td class="text-center"><?= $rep['is_completed'] ? 'Tuntas' : ($rep['conducted_count'] > 0 ? 'Berjalan' : 'Belum Mulai') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <div class="doc-footer-area">
                        <div class="rekap-box">
                            <strong>Ringkasan Mengajar Dosen:</strong><br>
                            • Total Kelas: <strong><?= count($dosenClassReports) ?></strong> kelas<br>
                            • Rata-rata Terlaksana: <strong><?= $avgConductedMeetings ?> / 8</strong> pertemuan<br>
                            • Kelas Tuntas (8 Pertemuan): <strong><?= $totalDosenCompletedClasses ?></strong> kelas
                        </div>
                        <div class="signature-box">
                            Lamongan, <?= htmlspecialchars($signatureDate, ENT_QUOTES, 'UTF-8') ?><br>
                            <strong>Koordinator Tutorial LPPAI</strong>
                            <div class="signature-space"></div>
                            <strong>( _______________________ )</strong>
                        </div>
                    </div>
                <?php endif; ?>
            </main>

            <?php if (isset($_GET['print']) && $_GET['print'] === '1'): ?>
            <script>
                window.addEventListener('load', function() {
                    setTimeout(function() { window.print(); }, 300);
                });
            </script>
            <?php endif; ?>
        </body>
        </html>
        <?php
        exit;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<!-- Print & Custom Styling -->
<style>
@media print {
    .no-print, .topbar, .sidebar, .sidebar-overlay, .btn, .tabs, .user-menu-container, footer, .sidebar-header, .filter-card {
        display: none !important;
    }
    .main-content {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .card {
        box-shadow: none !important;
        border: 1px solid #94a3b8 !important;
        margin-bottom: 20px !important;
        page-break-inside: avoid;
    }
    .print-only {
        display: block !important;
    }
    .badge {
        border: 1px solid #334155 !important;
        color: #0f172a !important;
        background: transparent !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    table {
        font-size: 11px !important;
        width: 100% !important;
        border-collapse: collapse !important;
    }
    th, td {
        padding: 5px 4px !important;
        border: 1px solid #cbd5e1 !important;
    }
}
.print-only {
    display: none;
}

.presensi-edit-dialog {
    position: fixed;
    inset: 0;
    width: min(640px, calc(100% - 24px));
    height: fit-content;
    max-height: calc(100vh - 24px);
    max-height: calc(100dvh - 24px);
    margin: auto;
    padding: 0;
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    background: #fff;
    color: #0f172a;
    overflow: auto;
}
.presensi-edit-dialog:not([open]) { display: none; }
.presensi-edit-dialog::backdrop { background: rgb(15 23 42 / 60%); }
.presensi-edit-header {
    position: sticky;
    top: 0;
    z-index: 1;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 20px;
    border-bottom: 1px solid #e2e8f0;
    background: #fff;
}
.presensi-edit-content { padding: 20px; }

.rekap-meeting {
    min-width: 3.5rem;
    padding: 4px;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: #f8fafc;
    color: #475569;
    text-align: center;
    line-height: 1.25;
}
.rekap-meeting--recorded {
    border-color: #86efac;
    background: #ecfdf5;
    color: #166534;
}
.rekap-meeting--pending {
    border-color: #fcd34d;
    background: #fffbeb;
    color: #92400e;
}
.rekap-meeting-label {
    display: block;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}
.rekap-meeting-date {
    display: block;
    margin-top: 2px;
    font-size: 10px;
}
.rekap-badge-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 6px;
    font-weight: 700;
    font-size: 11px;
}
.rekap-badge-hadir { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
.rekap-badge-izin { background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc; }
.rekap-badge-sakit { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
.rekap-badge-absen { background: #dc2626; color: #ffffff; border: 1px solid #b91c1c; font-weight: 800; }
.rekap-badge-belum { background: #f1f5f9; color: #94a3b8; border: 1px solid #e2e8f0; }
</style>

<!-- Kop Cetak Resmi -->
<div class="print-only" style="margin-bottom: 24px; text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px;">
    <h2 style="margin: 0; font-size: 18px; text-transform: uppercase; color: #0f172a; font-weight: 800;">LEMBAGA PENGEMBANGAN PENDIDIKAN AGAMA ISLAM (LPPAI)</h2>
    <h3 style="margin: 4px 0 0 0; font-size: 14px; font-weight: 700; color: #334155;">
        <?= $activeTab === 'dosen' ? 'MONITORING & REKAPITULASI KEHADIRAN MENGAJAR DOSEN' : 'REKAPITULASI KEHADIRAN MAHASISWA TUTORIAL' ?>
    </h3>
    <div style="font-size: 12px; margin-top: 6px; color: #475569;">
        Periode: <strong><?= $current_gel ? sanitize($current_gel['tahun_ajaran']) . ' (' . sanitize($current_gel['gelombang']) . ' - ' . sanitize($current_gel['semester']) . ')' : 'Semua Periode' ?></strong>
        &nbsp;|&nbsp; Dicetak pada: <strong><?= date('d/m/Y H:i') ?> WIB</strong>
    </div>
</div>

<!-- Header Page Card -->
<div class="card welcome-card no-print" style="margin-bottom: 20px;">
    <div class="card-body" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
        <div class="welcome-avatar" style="background:linear-gradient(135deg, #0b3b22, #156138);color:#ffffff; font-size: 28px;">
            📊
        </div>
        <div style="flex:1;min-width:240px;">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px;">
                <h2 style="font-size:22px;margin:0;font-weight:800;color:var(--primary-dark);letter-spacing:-0.3px;">Rekapitulasi Kehadiran Tutorial</h2>
                <span class="badge badge-gold">Pusat Data Presensi</span>
            </div>
            <div class="welcome-chips">
                <span class="welcome-chip">📚 Periode: <strong><?= $current_gel ? sanitize($current_gel['tahun_ajaran']) . ' (' . sanitize($current_gel['gelombang']) . ')' : 'Semua Periode' ?></strong></span>
                <span class="welcome-chip">🏫 Total Kelas: <strong><?= count($classes) ?> Kelas</strong></span>
                <span class="welcome-chip">👥 Mahasiswa: <strong><?= count($students) ?> Peserta</strong></span>
            </div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn btn-outline" onclick="window.print()" style="font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                🖨️ Cetak Rekap
            </button>
            <?php
            $exportUrl = '?' . $baseFilterQuery . '&action=' . ($activeTab === 'dosen' ? 'export_csv_dosen' : 'export_csv_mahasiswa');
            $exportPdfUrl = '?' . $baseFilterQuery . '&action=export_pdf&print=1';
            $exportZeroPdfUrl = '?' . http_build_query(['tab' => 'mahasiswa'] + $rekapFilters) . '&action=export_pdf_nol&print=1';
            ?>
            <a href="<?= htmlspecialchars($exportPdfUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" data-no-spa class="btn" style="background:#dc2626; color:#ffffff; border:1px solid #b91c1c; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                📄 Export PDF
            </a>
            <a href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary" style="font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                📥 Unduh CSV / Excel
            </a>
            <?php if ($activeTab === 'mahasiswa'): ?>
            <a href="<?= htmlspecialchars($exportZeroPdfUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" data-no-spa class="btn" title="Export PDF mahasiswa yang belum pernah hadir (H = 0) pada pertemuan yang sudah terlaksana" style="background:#7f1d1d; color:#ffffff; border:1px solid #450a0a; font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                🚫 Eksport Kehadiran Nol
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Tabs Navigasi: Rekap Mahasiswa vs Rekap Dosen -->
<div class="tabs no-print" style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1px solid #e2e8f0; flex-wrap:wrap;">
    <a href="?tab=mahasiswa&gelombang_id=<?= urlencode($selected_gel_id) ?>&class_id=<?= $selectedClassId ?>&dosen=<?= urlencode($selectedDosen) ?>&hari=<?= urlencode($selectedHari) ?>&jurusan=<?= urlencode($selectedJurusan) ?>" style="padding:10px 22px; text-decoration:none; color:<?= $activeTab==='mahasiswa' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='mahasiswa' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='mahasiswa' ? 'bold' : 'normal' ?>; font-size:14px; display:inline-flex; align-items:center; gap:8px;">
        <span>👥 Rekap Kehadiran Mahasiswa</span>
        <span style="font-size:11px; background:<?= $activeTab==='mahasiswa' ? 'var(--primary)' : '#e2e8f0' ?>; color:<?= $activeTab==='mahasiswa' ? '#ffffff' : '#475569' ?>; padding:2px 8px; border-radius:9999px;">
            <?= count($filteredStudents) ?>
        </span>
    </a>
    <a href="?tab=dosen&gelombang_id=<?= urlencode($selected_gel_id) ?>&class_id=<?= $selectedClassId ?>&dosen=<?= urlencode($selectedDosen) ?>&hari=<?= urlencode($selectedHari) ?>&jurusan=<?= urlencode($selectedJurusan) ?>" style="padding:10px 22px; text-decoration:none; color:<?= $activeTab==='dosen' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='dosen' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='dosen' ? 'bold' : 'normal' ?>; font-size:14px; display:inline-flex; align-items:center; gap:8px;">
        <span>👨‍🏫 Rekap Kehadiran Mengajar Dosen</span>
        <span style="font-size:11px; background:<?= $activeTab==='dosen' ? 'var(--primary)' : '#e2e8f0' ?>; color:<?= $activeTab==='dosen' ? '#ffffff' : '#475569' ?>; padding:2px 8px; border-radius:9999px;">
            <?= count($dosenClassReports) ?> Kelas
        </span>
    </a>
</div>

<!-- Filter Toolbar Card -->
<div class="card filter-card no-print" style="margin-bottom: 24px; border: 1px solid #e2e8f0;">
    <div class="card-body" style="padding: 18px 20px;">
        <form method="GET" style="display:flex; flex-wrap:wrap; gap:14px; align-items:flex-end;">
            <input type="hidden" name="tab" value="<?= sanitize($activeTab) ?>">

            <!-- Filter Periode -->
            <div style="flex:1; min-width:200px;">
                <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                    Periode Tutorial
                </label>
                <select name="gelombang_id" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                    <?php if ($active_gel): ?>
                        <option value="active" <?= $selected_gel_id === 'active' ? 'selected' : '' ?>>
                            ★ Aktif: <?= sanitize($active_gel['tahun_ajaran']) ?> (<?= sanitize($active_gel['gelombang']) ?> - <?= sanitize($active_gel['semester']) ?>)
                        </option>
                    <?php endif; ?>
                    <option value="all" <?= $selected_gel_id === 'all' ? 'selected' : '' ?>>-- Semua Periode --</option>
                    <?php foreach ($allGelombang as $g): ?>
                        <option value="<?= $g['id'] ?>" <?= (string)$selected_gel_id === (string)$g['id'] ? 'selected' : '' ?>>
                            <?= sanitize($g['tahun_ajaran']) ?> (<?= sanitize($g['gelombang']) ?> - <?= sanitize($g['semester']) ?>) <?= $g['status'] === 'aktif' ? '[Aktif]' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Kelas -->
            <div style="flex:1; min-width:180px;">
                <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                    Kelas Tutorial
                </label>
                <select name="class_id" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                    <option value="0">-- Semua Kelas --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $selectedClassId === (int)$c['id'] ? 'selected' : '' ?>>
                            <?= sanitize($c['nama_kelas']) ?> (<?= sanitize($c['hari']) ?>, <?= sanitize($c['jam']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Dosen -->
            <div style="flex:1; min-width:180px;">
                <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                    Dosen Pengampu
                </label>
                <select name="dosen" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                    <option value="">-- Semua Dosen --</option>
                    <?php foreach ($uniqueDosenList as $dName): ?>
                        <option value="<?= htmlspecialchars($dName) ?>" <?= $selectedDosen === $dName ? 'selected' : '' ?>>
                            <?= sanitize($dName) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Filter Hari -->
            <div style="flex:1; min-width:150px;">
                <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                    Hari
                </label>
                <select name="hari" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                    <option value="">-- Semua Hari --</option>
                    <?php foreach ($uniqueHariList as $hariOpt): ?>
                        <option value="<?= htmlspecialchars($hariOpt, ENT_QUOTES, 'UTF-8') ?>" <?= mb_strtolower($selectedHari, 'UTF-8') === mb_strtolower($hariOpt, 'UTF-8') ? 'selected' : '' ?>>
                            <?= sanitize($hariOpt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($activeTab === 'mahasiswa'): ?>
                <!-- Filter Jurusan -->
                <div style="flex:1; min-width:180px;">
                    <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                        Jurusan / Prodi
                    </label>
                    <select name="jurusan" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                        <option value="">-- Semua Jurusan --</option>
                        <?php foreach ($uniqueJurusanList as $jurOpt): ?>
                            <option value="<?= htmlspecialchars($jurOpt, ENT_QUOTES, 'UTF-8') ?>" <?= mb_strtolower($selectedJurusan, 'UTF-8') === mb_strtolower($jurOpt, 'UTF-8') ? 'selected' : '' ?>>
                                <?= sanitize($jurOpt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Filter Status Syarat -->
                <div style="flex:1; min-width:160px;">
                    <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                        Status Kehadiran
                    </label>
                    <select name="status_kehadiran" style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;" onchange="this.form.submit()">
                        <?php foreach ($studentStatusFilters as $status => $label): ?>
                            <option value="<?= $status ?>" <?= $selectedStatus === $status ? 'selected' : '' ?>><?= sanitize($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Cari Mahasiswa -->
                <div style="flex:1.2; min-width:200px;">
                    <label style="display:block; margin-bottom:6px; font-weight:700; font-size:12px; color:#475569; text-transform:uppercase;">
                        Cari Nama / NIM
                    </label>
                    <input type="text" name="q" value="<?= sanitize($searchQuery) ?>" placeholder="Ketik nama atau NIM..." style="width:100%; padding:8px 12px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px;">
                </div>
            <?php elseif ($selectedJurusan !== ''): ?>
                <input type="hidden" name="jurusan" value="<?= sanitize($selectedJurusan) ?>">
            <?php endif; ?>

            <div style="display:flex; gap:6px;">
                <button type="submit" class="btn btn-primary" style="padding:8px 16px; font-weight:600;">
                    Terapkan
                </button>
                <a href="?tab=<?= sanitize($activeTab) ?>&gelombang_id=active" class="btn btn-outline" style="padding:8px 14px; font-weight:600;">
                    Reset
                </a>
            </div>
        </form>
    </div>
</div>

<?php if ($activeTab === 'mahasiswa'): ?>
    <dialog class="presensi-edit-dialog no-print" id="edit-presensi" aria-labelledby="judul-edit-presensi"
            <?= $showEditModal ? 'open' : '' ?>>
        <div class="presensi-edit-header">
            <h3 id="judul-edit-presensi" style="margin:0;">Edit Presensi</h3>
            <a href="?<?= sanitize($baseFilterQuery) ?>" class="btn btn-sm btn-outline" data-no-spa data-presensi-edit-close aria-label="Tutup Edit Presensi" autofocus>×</a>
        </div>
        <div class="presensi-edit-content" data-presensi-edit-content><?= $editPanel ?></div>
    </dialog>

    <!-- ============================================================== -->
    <!-- TAB 1: REKAP KEHADIRAN MAHASISWA                               -->
    <!-- ============================================================== -->

    <!-- Grafik Tren Kehadiran P1 - P8 -->
    <div class="card no-print" style="margin-bottom: 20px;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
            <div style="font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px;">
                <span>📈</span>
                <span>Grafik Kehadiran Mahasiswa (P1 – P8)</span>
            </div>
            <span style="font-size:12px; color:#64748b;">Persentase hadir per pertemuan terlaksana sesuai filter aktif</span>
        </div>
        <div class="card-body" style="padding:16px 20px;">
            <div style="position:relative; width:100%; height:240px;">
                <canvas id="rekapAttendanceTrendChart" aria-label="Grafik Kehadiran Mahasiswa P1 sampai P8"></canvas>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    (function () {
        var canvas = document.getElementById('rekapAttendanceTrendChart');
        if (!canvas || typeof Chart === 'undefined') return;
        if (window.rekapAttendanceTrendChartInstance) {
            window.rekapAttendanceTrendChartInstance.destroy();
        }
        var labels = <?= json_encode($meetingTrendLabels) ?>;
        var pcts = <?= json_encode($meetingTrendPcts) ?>;
        var hadirCounts = <?= json_encode($meetingTrendHadir) ?>;
        var totalCounts = <?= json_encode($meetingTrendTotals) ?>;
        var thresholdLine = labels.map(function () { return 75; });

        window.rekapAttendanceTrendChartInstance = new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Kehadiran (%)',
                        data: pcts,
                        borderColor: '#059669',
                        backgroundColor: 'rgba(16, 185, 129, 0.14)',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#059669',
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2,
                        pointRadius: 4.5,
                        pointHoverRadius: 6.5,
                        tension: 0.28,
                        fill: true,
                        spanGaps: false
                    },
                    {
                        label: 'Batas Syarat (75%)',
                        data: thresholdLine,
                        borderColor: '#f59e0b',
                        borderWidth: 1.5,
                        borderDash: [6, 5],
                        pointRadius: 0,
                        pointHoverRadius: 0,
                        fill: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        align: 'end',
                        labels: {
                            boxWidth: 14,
                            usePointStyle: true,
                            font: { size: 12 }
                        }
                    },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                if (ctx.datasetIndex === 1) {
                                    return 'Batas Syarat: 75%';
                                }
                                var idx = ctx.dataIndex;
                                var val = ctx.parsed.y;
                                if (val === null || val === undefined) {
                                    return 'Belum terlaksana';
                                }
                                return 'Hadir: ' + val + '% (' + hadirCounts[idx] + ' / ' + totalCounts[idx] + ' mhs)';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        min: 0,
                        max: 100,
                        ticks: {
                            stepSize: 25,
                            callback: function (value) { return value + '%'; },
                            font: { size: 11 },
                            color: '#64748b'
                        },
                        grid: {
                            color: 'rgba(148, 163, 184, 0.18)'
                        }
                    },
                    x: {
                        ticks: {
                            font: { size: 12, weight: '600' },
                            color: '#334155'
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    })();
    </script>

    <!-- KPI Grid Mahasiswa -->
    <div class="stat-grid" style="margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-icon green">👥</div>
            <div class="stat-info">
                <h3><?= number_format(count($filteredStudents)) ?></h3>
                <p>Total Mahasiswa</p>
                <span style="font-size:11px; color:#64748b;">Peserta Sesuai Filter</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue">📈</div>
            <div class="stat-info">
                <h3><?= $avgStudentAttendance ?></h3>
                <p>Rata-rata Kehadiran</p>
                <span style="font-size:11px; color:#64748b;">Berdasarkan pertemuan terlaksana</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green">✓</div>
            <div class="stat-info">
                <h3><?= number_format($studentStatusCounts['memenuhi']) ?></h3>
                <p>Memenuhi Syarat (≥ 75%)</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon orange">⚠</div>
            <div class="stat-info">
                <h3><?= number_format($studentStatusCounts['rawan']) ?></h3>
                <p>Perlu Perhatian (&lt; 75%)</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue">–</div>
            <div class="stat-info">
                <h3><?= number_format($studentStatusCounts['belum']) ?></h3>
                <p>Belum ada pertemuan</p>
            </div>
        </div>
    </div>

    <!-- Tabel Rekap Mahasiswa -->
    <div class="card" id="rekap-presensi-mahasiswa" tabindex="-1" style="margin-bottom: 24px;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div style="font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px;">
                <span>📋</span>
                <span>Matriks Presensi Kumulatif Mahasiswa</span>
            </div>
            <!-- Legend (No Print) -->
            <div class="no-print" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:12px;">
                <span style="font-weight:700; color:#475569;">Keterangan:</span>
                <span style="display:inline-flex; align-items:center; gap:4px;"><span class="rekap-badge-status rekap-badge-hadir" style="width:18px;height:18px;font-size:9px;">H</span> Hadir</span>
                <span style="display:inline-flex; align-items:center; gap:4px;"><span class="rekap-badge-status rekap-badge-izin" style="width:18px;height:18px;font-size:9px;">I</span> Izin</span>
                <span style="display:inline-flex; align-items:center; gap:4px;"><span class="rekap-badge-status rekap-badge-sakit" style="width:18px;height:18px;font-size:9px;">S</span> Sakit</span>
                <span style="display:inline-flex; align-items:center; gap:4px;"><span class="rekap-badge-status rekap-badge-absen" style="width:18px;height:18px;font-size:9px;">A</span> Alpa</span>
                <span style="display:inline-flex; align-items:center; gap:4px;"><span class="rekap-badge-status rekap-badge-belum" style="width:18px;height:18px;font-size:9px;">-</span> Belum</span>
            </div>
        </div>
        <div class="card-body">
            <?php if (empty($filteredStudents)): ?>
                <div class="empty-state" style="padding:40px 20px; text-align:center;">
                    <div style="font-size:40px; margin-bottom:10px;">👥</div>
                    <h3 style="margin-bottom:6px;">Tidak Ada Data Mahasiswa</h3>
                    <p style="color:#64748b;">Tidak ada data mahasiswa tutorial yang cocok dengan kriteria filter saat ini.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr style="background:#f8fafc;">
                                <th width="35" style="text-align:center;">No</th>
                                <th width="110">NIM</th>
                                <th>Mahasiswa</th>
                                <th>Kelas & Dosen</th>
                                <th width="32" style="text-align:center;">P1</th>
                                <th width="32" style="text-align:center;">P2</th>
                                <th width="32" style="text-align:center;">P3</th>
                                <th width="32" style="text-align:center;">P4</th>
                                <th width="32" style="text-align:center;">P5</th>
                                <th width="32" style="text-align:center;">P6</th>
                                <th width="32" style="text-align:center;">P7</th>
                                <th width="32" style="text-align:center;">P8</th>
                                <th width="40" style="text-align:center; color:#166534;" title="Total Hadir">H</th>
                                <th width="40" style="text-align:center; color:#0369a1;" title="Total Izin">I</th>
                                <th width="40" style="text-align:center; color:#92400e;" title="Total Sakit">S</th>
                                <th width="40" style="text-align:center; color:#991b1b;" title="Total Alpa">A</th>
                                <th width="65" style="text-align:center;">% Hadir</th>
                                <th width="125" style="text-align:center;">Status Kehadiran</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($filteredStudents as $st):
                                $cid = (int)$st['tutorial_class_id'];
                                $uid = (int)$st['user_id'];
                                $sum = $studentSummaries[$st['reg_id']];
                            ?>
                            <tr>
                                <td align="center" style="color:#64748b;"><?= $no++ ?></td>
                                <td>
                                    <span style="font-family:monospace; font-size:13px; font-weight:600; color:#334155;"><?= sanitize($st['nim']) ?></span>
                                </td>
                                <td>
                                    <strong><?= adminUserProfileLink($st['nama_lengkap'], $uid) ?></strong><br>
                                    <small style="color:#64748b;"><?= sanitize($st['program_studi']) ?> <?= renderJenisProgramBadge($st['jenis_program'] ?? 'Reguler', true) ?></small>
                                    <div class="no-print" style="margin-top:5px;">
                                        <a href="<?= sanitize($attendanceEditUrl((int)$st['reg_id'], 1)) ?>"
                                           class="btn btn-sm btn-outline" data-no-spa data-presensi-edit-link data-reg-id="<?= (int)$st['reg_id'] ?>"
                                           aria-haspopup="dialog" aria-controls="edit-presensi"
                                           aria-label="<?= sanitize('Edit presensi ' . $st['nama_lengkap']) ?>">Edit Presensi</a>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= sanitize($st['nama_kelas']) ?></strong><br>
                                    <small style="color:#64748b;"><?= sanitize($st['dosen_pengampu']) ?></small>
                                </td>
                                <?php for ($p = 1; $p <= 8; $p++):
                                    $stVal = $attendanceMap[$cid][$uid][$p] ?? 'belum';
                                    $badgeClass = 'rekap-badge-belum';
                                    $label = '-';
                                    if ($stVal === 'hadir') { $badgeClass = 'rekap-badge-hadir'; $label = 'H'; }
                                    elseif ($stVal === 'izin') { $badgeClass = 'rekap-badge-izin'; $label = 'I'; }
                                    elseif ($stVal === 'sakit') { $badgeClass = 'rekap-badge-sakit'; $label = 'S'; }
                                    elseif ($stVal === 'absen') { $badgeClass = 'rekap-badge-absen'; $label = 'A'; }
                                ?>
                                    <td align="center">
                                        <span class="rekap-badge-status <?= $badgeClass ?>" title="P<?= $p ?>: <?= strtoupper($stVal) ?>">
                                            <?= $label ?>
                                        </span>
                                    </td>
                                <?php endfor; ?>
                                <td align="center"><strong style="color:#166534;"><?= $sum['hadir'] ?></strong></td>
                                <td align="center" style="color:#0369a1;"><?= $sum['izin'] ?></td>
                                <td align="center" style="color:#92400e;"><?= $sum['sakit'] ?></td>
                                <td align="center" style="color:#991b1b;"><?= $sum['absen'] ?></td>
                                <td align="center" data-order="<?= $sum['persen'] ?? '' ?>">
                                    <strong style="font-size:13px;"><?= $sum['persen_label'] ?></strong>
                                    <?php if ($sum['held_count'] > 0): ?>
                                        <br><small style="color:#64748b;"><?= $sum['hadir'] ?>/<?= $sum['held_count'] ?></small>
                                    <?php endif; ?>
                                </td>
                                <td align="center">
                                    <?php if ($sum['status'] === 'memenuhi'): ?>
                                        <span class="badge" style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:700;font-size:11px;">
                                            ✓ <?= $studentStatusLabels[$sum['status']] ?>
                                        </span>
                                    <?php elseif ($sum['status'] === 'rawan'): ?>
                                        <span class="badge" style="background:#fff1f2;color:#be123c;border:1px solid #fecdd3;font-weight:700;font-size:11px;">
                                            ⚠ <?= $studentStatusLabels[$sum['status']] ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#f1f5f9;color:#475569;"><?= $studentStatusLabels[$sum['status']] ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    (function () {
        const dialog = document.getElementById('edit-presensi');
        const rekap = document.getElementById('rekap-presensi-mahasiswa');
        if (typeof dialog.showModal !== 'function') return;

        const content = dialog.querySelector('[data-presensi-edit-content]');
        const closeLink = dialog.querySelector('[data-presensi-edit-close]');
        const initialRegId = new URLSearchParams(window.location.search).get('edit_reg_id');
        let opener = Array.from(rekap.querySelectorAll('[data-presensi-edit-link]'))
            .find(link => link.dataset.regId === initialRegId);
        let pending = null;

        if (dialog.open) {
            dialog.removeAttribute('open');
            dialog.showModal();
        }

        async function loadPanel(link) {
            if (pending) pending.abort();
            const request = new AbortController();
            pending = request;
            const url = new URL(link.href);
            url.hash = '';
            url.searchParams.set('edit_panel', '1');

            const loading = document.createElement('p');
            loading.setAttribute('role', 'status');
            loading.textContent = 'Memuat presensi…';
            content.replaceChildren(loading);
            if (!dialog.open) dialog.showModal();
            closeLink.focus();

            try {
                const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
                if (!response.ok || response.redirected) throw new Error('Editor presensi tidak tersedia.');
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                const panel = html.querySelector('[data-presensi-edit-panel]');
                if (!panel) throw new Error('Respons editor presensi tidak valid.');
                if (pending !== request || !dialog.open) return;
                content.replaceChildren(panel);
                (panel.querySelector('[aria-current="page"]') || closeLink).focus();
            } catch (error) {
                if (pending !== request || !dialog.open) return;
                const notice = document.createElement('p');
                notice.setAttribute('role', 'alert');
                notice.textContent = 'Data presensi gagal dimuat.';
                const retry = document.createElement('a');
                retry.href = link.href;
                retry.textContent = 'Buka ulang editor';
                retry.className = 'btn btn-outline';
                retry.setAttribute('data-no-spa', '');
                content.replaceChildren(notice, retry);
            } finally {
                if (pending === request) pending = null;
            }
        }

        function handleEditLink(event) {
            const link = event.target.closest('[data-presensi-edit-link]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (rekap.contains(link)) opener = link;
            loadPanel(link);
        }

        rekap.addEventListener('click', handleEditLink);
        dialog.addEventListener('click', function (event) {
            if (event.target.closest('[data-presensi-edit-close]')) {
                event.preventDefault();
                dialog.close();
            } else {
                handleEditLink(event);
            }
        });
        dialog.addEventListener('close', function () {
            if (pending) {
                pending.abort();
                pending = null;
            }
            if (new URLSearchParams(window.location.search).has('edit_reg_id')) {
                const url = closeLink.href;
                history.replaceState({ ...history.state, url }, '', url);
            }
            (opener && opener.isConnected ? opener : rekap).focus();
        });
    })();
    </script>

<?php else: ?>
    <!-- ============================================================== -->
    <!-- TAB 2: REKAP KEHADIRAN MENGAJAR DOSEN                          -->
    <!-- ============================================================== -->

    <?php
    $attendanceByTeacher = [];
    $teacherMeetings = [];
    $peakHadir = 0;
    foreach ($filteredStudents as $student) {
        $teacher = trim((string)$student['dosen_pengampu']);
        if ($teacher === '') continue;
        $summary = $studentSummaries[$student['reg_id']];
        $attendanceByTeacher[$teacher] ??= ['hadir' => 0, 'opportunities' => 0];
        $attendanceByTeacher[$teacher]['hadir'] += $summary['hadir'];
        $attendanceByTeacher[$teacher]['opportunities'] += $summary['held_count'];
        $cid = (int)$student['tutorial_class_id'];
        $uid = (int)$student['user_id'];
        foreach ($heldMeetingsByClass[$cid] ?? [] as $p) {
            $teacherMeetings[$teacher][$p] ??= ['hadir' => 0, 'total' => 0];
            $teacherMeetings[$teacher][$p]['total']++;
            if (($attendanceMap[$cid][$uid][$p] ?? '') === 'hadir') {
                $teacherMeetings[$teacher][$p]['hadir']++;
                $peakHadir = max($peakHadir, $teacherMeetings[$teacher][$p]['hadir']);
            }
        }
    }
    ksort($attendanceByTeacher, SORT_NATURAL | SORT_FLAG_CASE);
    $countScale = max([1, ...array_column($attendanceByTeacher, 'hadir')]);
    $attendanceColor = static fn(float $value): string => match (true) {
        $value >= 90 => '#047857',
        $value >= 75 => '#2563eb',
        $value >= 50 => '#b45309',
        default => '#dc2626',
    };
    ?>
    <style>
        .teaching-chart { margin-bottom:24px; padding:20px; }
        .teaching-chart h3 { margin:0 auto 0 0; font-size:16px; color:#0f172a; }
        .teaching-chart .chart-controls { display:flex; flex-wrap:wrap; align-items:center; gap:12px; }
        .teaching-chart .chart-switch { display:flex; background:#f1f5f9; padding:4px; border-radius:10px; }
        .teaching-chart label { margin:0; padding:7px 14px; font-size:13px; font-weight:600; color:#475569; border-radius:7px; cursor:pointer; }
        .teaching-chart input { position:absolute; width:1px; height:1px; opacity:0; }
        #teach-percent:checked ~ div label[for="teach-percent"],
        #teach-count:checked ~ div label[for="teach-count"] { background:var(--primary); color:white; }
        #teach-percent:focus-visible ~ div label[for="teach-percent"],
        #teach-count:focus-visible ~ div label[for="teach-count"] { outline:2px solid #2563eb; outline-offset:2px; }
        .teaching-chart p { margin:8px 0 16px; font-size:13px; color:#475569; }
        .teaching-chart .teacher-row { display:grid; grid-template-columns:minmax(0, 26%) 1fr 65px; gap:12px; align-items:center; padding:7px 0; font-size:13px; color:#334155; overflow-wrap:anywhere; }
        .teaching-chart .teacher-row strong { text-align:right; font-variant-numeric:tabular-nums; }
        .teaching-chart .track { background:#edf2f7; height:16px; border-radius:5px; }
        .teaching-chart .track::before { content:""; display:block; height:100%; width:var(--percent); background:var(--pct-color); border-radius:inherit; }
        #teach-count:checked ~ div .track::before { width:var(--count); background:var(--num-color); }
        .teaching-chart .chart-key { display:flex; flex-wrap:wrap; gap:6px 16px; font-size:12px; color:#475569; margin-bottom:12px; }
        .teaching-chart .chart-key span::before { content:""; display:inline-block; width:10px; height:10px; border-radius:3px; margin-right:5px; background:var(--key); }
        .teaching-chart .meeting-bars { display:grid; grid-template-columns:repeat(8,minmax(0,1fr)); gap:10px; padding:4px 0 14px; border-bottom:1px solid #e2e8f0; margin-bottom:8px; }
        .teaching-chart .meeting-bar { font-size:12px; font-variant-numeric:tabular-nums; color:#64748b; }
        .teaching-chart .meeting-bar strong { float:right; color:var(--pct-color); }
        #teach-count:checked ~ .meeting-bars strong { color:var(--num-color); }
        .teaching-chart .meeting-bar .track { height:8px; margin-top:5px; }
        #teach-count:checked ~ .meeting-bars .percent-value,
        #teach-percent:checked ~ .meeting-bars .count-value,
        #teach-count:checked ~ .percent-value, #teach-count:checked ~ .teacher-row .percent-value,
        #teach-percent:checked ~ .count-value, #teach-percent:checked ~ .teacher-row .count-value { display:none; }
        @media (max-width:1000px) {
            .teaching-chart .meeting-bars { grid-template-columns:repeat(4,minmax(0,1fr)); }
        }
        @media (max-width:640px) {
            .teaching-chart .meeting-bar strong { float:none; display:block; }
            .teaching-chart .teacher-row { grid-template-columns:1fr 65px; gap:6px; }
            .teaching-chart .teacher-row span { grid-column:1 / -1; }
        }
    </style>
    <section class="card teaching-chart" aria-labelledby="teaching-title">
        <?php if ($attendanceByTeacher): ?>
            <input type="radio" name="teaching_metric" id="teach-percent" value="percent" checked>
            <input type="radio" name="teaching_metric" id="teach-count" value="count">
        <?php endif; ?>
        <div class="chart-controls">
            <h3 id="teaching-title">Perbandingan Kehadiran Mahasiswa (H) per Dosen</h3>
            <?php if ($attendanceByTeacher): ?>
                <div class="chart-switch">
                    <label for="teach-percent">Persentase</label>
                    <label for="teach-count">Jumlah</label>
                </div>
            <?php endif; ?>
        </div>
        <?php if (!$attendanceByTeacher): ?>
            <p>Tidak ada mahasiswa dengan dosen pengampu untuk filter yang dipilih.</p>
        <?php else: ?>
            <p class="percent-value">Setiap batang menunjukkan persentase mahasiswa hadir (H) pada pertemuan yang terlaksana. Batang utama merangkum seluruh pertemuan.</p>
            <p class="count-value">Jumlah H dibandingkan dengan nilai tertinggi pada grafik. Skala P1–P8 hingga <?= $peakHadir ?> H per pertemuan, skala total hingga <?= max(array_column($attendanceByTeacher, 'hadir')) ?> H per dosen.</p>
            <div class="chart-key">
                <?php foreach ([0 => '&lt;50%', 50 => '50–&lt;75%', 75 => '75–&lt;90%', 90 => '90–100%'] as $threshold => $label): ?>
                    <span style="--key:<?= $attendanceColor($threshold) ?>"><?= $label ?></span>
                <?php endforeach; ?>
                <span style="--key:#94a3b8">— Belum terlaksana</span>
            </div>
            <?php foreach ($attendanceByTeacher as $teacher => $totals):
                $percent = $totals['opportunities'] > 0 ? round(100 * $totals['hadir'] / $totals['opportunities'], 1) : null;
                $countWidth = round(100 * $totals['hadir'] / $countScale, 2);
            ?>
                <div class="teacher-row">
                    <span><?= sanitize((string)$teacher) ?></span>
                    <div class="track" aria-hidden="true" style="--percent:<?= $percent ?? 0 ?>%;--count:<?= $countWidth ?>%;--pct-color:<?= $attendanceColor($percent ?? 0) ?>;--num-color:<?= $attendanceColor($countWidth) ?>"></div>
                    <strong class="percent-value"><?= $percent === null ? '—' : str_replace('.', ',', (string)$percent) . '%' ?></strong>
                    <strong class="count-value"><?= $totals['hadir'] ?></strong>
                </div>
                <div class="meeting-bars">
                    <?php for ($p = 1; $p <= $max_pertemuan; $p++):
                        $meeting = $teacherMeetings[$teacher][$p] ?? null;
                        $pctH = $meeting ? round(100 * $meeting['hadir'] / $meeting['total'], 1) : 0;
                        $relativeH = $meeting ? round(100 * $meeting['hadir'] / max(1, $peakHadir), 2) : 0;
                    ?>
                        <div class="meeting-bar" style="--percent:<?= $pctH ?>%;--count:<?= $relativeH ?>%;--pct-color:<?= $meeting ? $attendanceColor($pctH) : '#64748b' ?>;--num-color:<?= $meeting ? $attendanceColor($relativeH) : '#64748b' ?>">
                            P<?= $p ?>
                            <strong class="percent-value"><?= $meeting ? str_replace('.', ',', (string)$pctH) . '%' : '—' ?></strong>
                            <strong class="count-value"><?= $meeting['hadir'] ?? '—' ?></strong>
                            <div class="track" aria-hidden="true"></div>
                        </div>
                    <?php endfor; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <!-- KPI Grid Dosen -->
    <div class="stat-grid" style="margin-bottom: 24px;">
        <div class="stat-card">
            <div class="stat-icon green">👨‍🏫</div>
            <div class="stat-info">
                <h3><?= number_format(count($uniqueDosenList)) ?></h3>
                <p>Total Dosen Pengampu</p>
                <span style="font-size:11px; color:#64748b;">Pengajar Terjadwal</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue">🏫</div>
            <div class="stat-info">
                <h3><?= number_format(count($dosenClassReports)) ?></h3>
                <p>Total Kelas Tutorial</p>
                <span style="font-size:11px; color:#64748b;">Kelas di Periode Terpilih</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon orange">📊</div>
            <div class="stat-info">
                <h3><?= $avgConductedMeetings ?> / 8</h3>
                <p>Rata-rata Terlaksana</p>
                <span style="font-size:11px; color:#64748b;">Pertemuan per Kelas</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green">🏆</div>
            <div class="stat-info">
                <h3><?= number_format($totalDosenCompletedClasses) ?></h3>
                <p>Kelas Tuntas (8 Pertemuan)</p>
                <span style="font-size:11px; color:#059669;">100% Selesai Dilaksanakan</span>
            </div>
        </div>
    </div>

    <!-- Tabel Rekap Mengajar Dosen -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div style="font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px;">
                <span>👨‍🏫</span>
                <span>Matriks Keterlaksanaan Mengajar Dosen per Kelas</span>
            </div>
            <div style="font-size:12px; color:#64748b;">
                <strong>Hadir / total peserta</strong> · <strong>Belum diisi</strong> = sesi QR tanpa catatan absensi · <strong>—</strong> = belum terlaksana
            </div>
        </div>
        <div class="card-body">
            <?php if (empty($dosenClassReports)): ?>
                <div class="empty-state" style="padding:40px 20px; text-align:center;">
                    <div style="font-size:40px; margin-bottom:10px;">🏫</div>
                    <h3 style="margin-bottom:6px;">Tidak Ada Data Kelas Dosen</h3>
                    <p style="color:#64748b;">Tidak ada data kelas tutorial yang cocok dengan kriteria filter saat ini.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr style="background:#f8fafc;">
                                <th width="35" style="text-align:center;">No</th>
                                <th>Dosen Pengampu</th>
                                <th>Kelas & Jadwal</th>
                                <th width="70" style="text-align:center;">Peserta</th>
                                <th width="42" style="text-align:center;">P1</th>
                                <th width="42" style="text-align:center;">P2</th>
                                <th width="42" style="text-align:center;">P3</th>
                                <th width="42" style="text-align:center;">P4</th>
                                <th width="42" style="text-align:center;">P5</th>
                                <th width="42" style="text-align:center;">P6</th>
                                <th width="42" style="text-align:center;">P7</th>
                                <th width="42" style="text-align:center;">P8</th>
                                <th width="120" style="text-align:center;">Progres Mengajar</th>
                                <th width="125" style="text-align:center;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($dosenClassReports as $rep):
                                $c = $rep['class'];
                            ?>
                            <tr>
                                <td align="center" style="color:#64748b;"><?= $no++ ?></td>
                                <td>
                                    <strong style="color:#0f172a;"><?= sanitize($c['dosen_pengampu']) ?></strong><br>
                                    <small style="color:#64748b;">Ruangan: <?= sanitize($c['ruangan']) ?></small>
                                </td>
                                <td>
                                    <strong><?= sanitize($c['nama_kelas']) ?></strong><br>
                                    <span class="badge" style="background:#f1f5f9; color:#475569; font-size:11px;">
                                        <?= sanitize($c['hari']) ?>, <?= sanitize($c['jam']) ?>
                                    </span>
                                </td>
                                <td align="center" data-order="<?= $rep['student_count'] ?>">
                                    <span style="font-weight:700; color:#334155;"><?= $rep['student_count'] ?></span>
                                    <small style="display:block; color:#64748b; font-size:10px;">mhs</small>
                                </td>
                                <?php for ($p = 1; $p <= 8; $p++):
                                    $det = $rep['meetings_detail'][$p];
                                    $dateStr = $det['tanggal'] ? date('d/m', strtotime($det['tanggal'])) : '';
                                    $meetingClass = '';
                                    $meetingLabel = '—';
                                    $meetingDetail = 'belum terlaksana';
                                    if ($det['total_diisi'] > 0) {
                                        $meetingClass = 'rekap-meeting--recorded';
                                        $meetingLabel = $det['hadir'] . '/' . $rep['student_count'];
                                        $meetingDetail = $det['hadir'] . ' hadir dari ' . $rep['student_count'] . ' peserta';
                                    } elseif ($det['is_held']) {
                                        $meetingClass = 'rekap-meeting--pending';
                                        $meetingLabel = 'Belum diisi';
                                        $meetingDetail = 'sesi QR tanpa catatan absensi';
                                    }
                                ?>
                                    <td align="center" data-order="<?= $det['total_diisi'] > 0 ? $det['hadir'] : '' ?>">
                                        <div class="rekap-meeting <?= $meetingClass ?>" title="Pertemuan <?= $p ?>: <?= $meetingDetail ?>">
                                            <strong class="rekap-meeting-label"><?= $meetingLabel ?></strong>
                                            <?php if ($det['is_held'] && $dateStr !== ''): ?>
                                                <span class="rekap-meeting-date"><?= $dateStr ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endfor; ?>
                                <td align="center" data-order="<?= $rep['conducted_count'] ?>">
                                    <div style="display:flex; justify-content:space-between; font-size:11px; font-weight:700; margin-bottom:4px; color:#334155;">
                                        <span><?= $rep['conducted_count'] ?>/8</span>
                                        <span><?= $rep['conducted_pct'] ?>%</span>
                                    </div>
                                    <div style="background:#e2e8f0; border-radius:9999px; height:7px; overflow:hidden;">
                                        <div style="background:linear-gradient(90deg, #10b981, #059669); width:<?= $rep['conducted_pct'] ?>%; height:100%; border-radius:9999px;"></div>
                                    </div>
                                </td>
                                <td align="center">
                                    <?php if ($rep['is_completed']): ?>
                                        <span class="badge" style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:700;font-size:11px;">
                                            ✓ Tuntas
                                        </span>
                                    <?php elseif ($rep['conducted_count'] > 0): ?>
                                        <span class="badge" style="background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;font-weight:700;font-size:11px;">
                                            ● Berjalan (<?= $rep['conducted_count'] ?>/8)
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;font-weight:700;font-size:11px;">
                                            ○ Belum Mulai
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Tanda Tangan Khusus Cetak -->
<div class="print-only" style="margin-top: 36px; page-break-inside: avoid;">
    <div style="display: flex; justify-content: space-between; font-size: 12px;">
        <div style="text-align: center; width: 220px;">
            <p>Mengetahui,<br>Ketua LPPAI</p>
            <br><br><br><br>
            <p><strong>( _______________________ )</strong></p>
        </div>
        <div style="text-align: center; width: 220px;">
            <p><?= date('d F Y') ?><br>Koordinator Tutorial LPPAI</p>
            <br><br><br><br>
            <p><strong>( _______________________ )</strong></p>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
