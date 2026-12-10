<?php
/**
 * LPPAI Corner - Detail Kelas Dosen
 */
if (!defined('PAGE_TITLE')) define('PAGE_TITLE', 'Detail & Kelola Kelas');
require_once __DIR__ . '/../includes/auth.php';
requireDosen();

$user = getCurrentUser();
$pdo = getDBConnection();

$class_id = (int)($_GET['id'] ?? 0);
if ($class_id <= 0) {
    header('Location: ' . BASE_URL . '/dosen/kelas.php');
    exit;
}

// Get class info and verify ownership
$stmt = $pdo->prepare("SELECT * FROM tutorial_classes WHERE id = ? AND dosen_pengampu = ?");
$stmt->execute([$class_id, $user['nama_lengkap']]);
$kelas = $stmt->fetch();

if (!$kelas) {
    die("Akses ditolak atau kelas tidak ditemukan.");
}

$message = '';
$msgType = '';
$attendanceResult = null;

$materi_list = [
    'thaharah' => [
        't1' => 'Wudhu (Tes Lisan)', 't2' => 'Tayamum (Tes Lisan)', 't3' => 'Mandi Besar (Tes Lisan)',
        't4' => 'Tata Cara Wudhu (Praktek)', 't5' => "Do'a Setelah Wudhu (Tes Lisan)", 't6' => 'Tata Cara Tayamum (Praktek)',
        't7' => 'Niat Mandi Besar (Tes Lisan)'
    ],
    'shalat' => [
        's1' => 'Shalat Fardhu', 's2' => "Niat Shalat Jama' dan Qashar", 's3' => 'Tata Cara Shalat Subuh dan Qunut'
    ],
    'surat_pendek' => [
        'sp1' => 'Surat Ad-Dhuha', 'sp2' => 'Surat As-Syarh', 'sp3' => 'Surat At-Tiin', 'sp4' => "Surat Al-'Alaq", 'sp5' => 'Surat Al-Qadr',
        'sp6' => 'Surat Al-Bayyinah', 'sp7' => 'Surat Al-Zalzalah', 'sp8' => "Surat Al-'Adiyat", 'sp9' => "Surat Al-Qori'ah", 'sp10' => 'Surat At-Takaatsur',
        'sp11' => "Surat Al-'Ashr", 'sp12' => 'Surat Al-Humazah', 'sp13' => 'Surat Al-Fiil', 'sp14' => 'Surat Al-Quraisy', 'sp15' => "Surat Al-Maa'uun",
        'sp16' => 'Surat Al-Kautsar', 'sp17' => 'Surat Al-Kaafirun', 'sp18' => 'Surat An-Nashr', 'sp19' => 'Surat Al-Lahab', 'sp20' => 'Surat Al-Ikhlas',
        'sp21' => 'Surat Al-Falaq', 'sp22' => 'Surat An-Naas'
    ],
    'amaliyah' => [
        'a1' => 'Tahlil', 'a2' => 'Istighotsah'
    ],
    'jenazah' => [
        'j1' => 'Merawat Jenazah', 'j2' => 'Tata Cara Shalat Jenazah', 'j3' => 'Tata Cara Mengkafani Jenazah', 'j4' => 'Tata Cara Memandikan Jenazah'
    ],
    'ujian_tulis' => [
        'ut1' => 'Nilai Ujian Tulis'
    ]
];

function calcMateriAvg(array $detail, array $keys): ?float {
    $sum = 0.0;
    $has_val = false;
    foreach ($keys as $k) {
        if (isset($detail[$k]) && $detail[$k] !== '') {
            $sum += (float)$detail[$k];
            $has_val = true;
        }
    }
    return $has_val ? ($sum / count($keys)) : null;
}

function sendJsonResponse(array $payload, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload);
    exit;
}

function recordAttendanceFromGrade(PDO $pdo, int $classId, int $studentId): array {
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    $tomorrow = $today->modify('+1 day');
    $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    // QR memakai waktu basis data. Konversi batas hari WIB ke zona waktu sesi basis data.
    $bound = $sqlite ? "datetime(?, 'unixepoch')" : 'FROM_UNIXTIME(?)';
    $qr = $pdo->prepare("SELECT pertemuan_ke FROM tutorial_qr_sessions
        WHERE tutorial_class_id = ? AND pertemuan_ke BETWEEN 1 AND 8
            AND created_at >= $bound AND created_at < $bound
        ORDER BY created_at DESC, id DESC LIMIT 1");
    $qr->execute([$classId, $today->getTimestamp(), $tomorrow->getTimestamp()]);
    $meeting = $qr->fetchColumn();
    if ($meeting === false) {
        return ['saved' => false, 'message' => 'tidak berhasil menyimpan kehadiran karena dosen belum mengaktifkan qr code'];
    }

    // Sama seperti pemindaian QR, satu mahasiswa memiliki satu status per pertemuan.
    $upsert = $sqlite
        ? "ON CONFLICT(tutorial_class_id, user_id, pertemuan_ke) DO UPDATE SET status_hadir = 'hadir', tanggal = ?"
        : "ON DUPLICATE KEY UPDATE status_hadir = 'hadir', tanggal = ?";
    $date = $today->format('Y-m-d');
    $pdo->prepare("INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir)
        VALUES (?, ?, ?, ?, 'hadir') $upsert")->execute([$classId, $studentId, (int)$meeting, $date, $date]);
    return ['saved' => true, 'message' => 'berhasil menyimpan kehadiran mahasiswa'];
}

// Handle form submission (standard POST & AJAX auto-save)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $isAjax = isset($_POST['ajax']) && $_POST['ajax'] === '1';
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCsrf($token)) {
        if ($isAjax) {
            sendJsonResponse(['success' => false, 'message' => 'Sesi tidak valid. Silakan muat ulang halaman.'], 403);
        }
        $message = 'Sesi tidak valid.';
        $msgType = 'danger';
    } else {
        $action = $_POST['action'];

        // Simpan Nilai Detail
        if ($action === 'save_nilai_detail') {
            $reg_id = (int)($_POST['reg_id'] ?? 0);
            $rawDetail = $_POST['detail'] ?? [];
            $detail = [];
            if (is_array($rawDetail)) {
                foreach ($rawDetail as $k => $v) {
                    if (is_numeric($v)) {
                        $detail[$k] = (string)max(0, min(100, (float)$v));
                    }
                }
            }

            $knownGrades = array_merge(...array_values($materi_list));
            $rawNotes = $_POST['notes'] ?? [];
            $notes = [];
            if (is_array($rawNotes)) {
                foreach ($rawNotes as $k => $v) {
                    if (!is_string($k) || !isset($knownGrades[$k]) || !is_string($v)) continue;
                    $cleanNote = trim($v);
                    if ($cleanNote !== '') {
                        $notes[$k] = function_exists('mb_substr') ? mb_substr($cleanNote, 0, 500, 'UTF-8') : substr($cleanNote, 0, 500);
                    }
                }
            }
            if (!empty($notes)) {
                $detail['_notes'] = $notes;
            }

            $hasPositiveEdit = false;
            foreach ((array)($_POST['edited_grade_keys'] ?? []) as $key) {
                if (is_string($key) && isset($knownGrades[$key], $detail[$key]) && (float)$detail[$key] > 0) {
                    $hasPositiveEdit = true;
                    break;
                }
            }

            $avg_th = calcMateriAvg($detail, array_keys($materi_list['thaharah']));
            $avg_sh = calcMateriAvg($detail, array_keys($materi_list['shalat']));
            $avg_sp = calcMateriAvg($detail, array_keys($materi_list['surat_pendek']));
            $avg_am = calcMateriAvg($detail, array_keys($materi_list['amaliyah']));
            $avg_jz = calcMateriAvg($detail, array_keys($materi_list['jenazah']));
            $avg_ut = calcMateriAvg($detail, array_keys($materi_list['ujian_tulis']));

            if ($reg_id <= 0) {
                if ($isAjax) {
                    sendJsonResponse(['success' => false, 'message' => 'ID pendaftaran tidak valid.'], 400);
                }
                $message = 'ID pendaftaran tidak valid.';
                $msgType = 'danger';
            } else {
                try {
                    $pdo->beginTransaction();
                    $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                    $registration = $pdo->prepare("SELECT user_id FROM tutorial_registrations
                        WHERE id = ? AND tutorial_class_id = ?$lock");
                    $registration->execute([$reg_id, $class_id]);
                    $studentId = (int)$registration->fetchColumn();
                    if ($studentId <= 0) {
                        throw new DomainException('Mahasiswa tidak terdaftar di kelas ini.');
                    }

                    $json_detail = json_encode($detail);
                    $updateStmt = $pdo->prepare("UPDATE tutorial_registrations SET nilai_detail=?, nilai_thaharah=?, nilai_shalat=?, nilai_surat_pendek=?, nilai_amaliyah=?, nilai_jenazah=?, nilai_ujian_tulis=? WHERE id=? AND tutorial_class_id=?");
                    $updateStmt->execute([$json_detail, $avg_th, $avg_sh, $avg_sp, $avg_am, $avg_jz, $avg_ut, $reg_id, $class_id]);
                    $pdo->commit();

                    if ($hasPositiveEdit) {
                        try {
                            $attendanceResult = recordAttendanceFromGrade($pdo, $class_id, $studentId);
                        } catch (PDOException $e) {
                            error_log('Gagal menyimpan kehadiran dari nilai: ' . $e->getMessage());
                            $attendanceResult = ['saved' => false, 'message' => 'Tidak berhasil menyimpan kehadiran mahasiswa'];
                        }
                    }

                    if ($isAjax) {
                        $catAvgs = [$avg_th, $avg_sh, $avg_sp, $avg_am, $avg_jz, $avg_ut];
                        $sumAll = 0.0;
                        $cntAll = 0;
                        foreach ($catAvgs as $val) {
                            if ($val !== null) {
                                $sumAll += $val;
                                $cntAll++;
                            }
                        }
                        sendJsonResponse([
                            'success' => true,
                            'message' => 'Nilai berhasil disimpan.',
                            'reg_id' => $reg_id,
                            'detail' => $detail,
                            'attendance' => $attendanceResult,
                            'averages' => [
                                'thaharah' => $avg_th !== null ? number_format($avg_th, 1) : '-',
                                'shalat' => $avg_sh !== null ? number_format($avg_sh, 1) : '-',
                                'surat_pendek' => $avg_sp !== null ? number_format($avg_sp, 1) : '-',
                                'amaliyah' => $avg_am !== null ? number_format($avg_am, 1) : '-',
                                'jenazah' => $avg_jz !== null ? number_format($avg_jz, 1) : '-',
                                'ujian_tulis' => $avg_ut !== null ? number_format($avg_ut, 1) : '-',
                                'overall' => $cntAll > 0 ? number_format(round($sumAll / $cntAll, 2), 2) : '-'
                            ]
                        ]);
                    }

                    $message = 'Nilai rincian berhasil disimpan.';
                    $msgType = 'success';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if ($isAjax) {
                        $statusCode = $e instanceof DomainException ? 404 : 500;
                        sendJsonResponse(['success' => false, 'message' => 'Gagal menyimpan nilai: ' . $e->getMessage()], $statusCode);
                    }
                    $message = 'Gagal menyimpan nilai. Error: ' . $e->getMessage();
                    $msgType = 'danger';
                }
            }
        }

        // Simpan Nilai Kolektif (beberapa mahasiswa sekaligus)
        elseif ($action === 'save_nilai_bulk') {
            $knownGrades = array_merge(...array_values($materi_list));
            $rawItems = $_POST['items'] ?? [];
            if (is_string($rawItems)) {
                $decoded = json_decode($rawItems, true);
                $rawItems = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($rawItems) || empty($rawItems)) {
                sendJsonResponse(['success' => false, 'message' => 'Pilih minimal satu mahasiswa dan isi nilainya.'], 400);
            }

            $rawNote = trim((string)($_POST['bulk_note'] ?? ''));
            $cleanBulkNote = $rawNote !== ''
                ? (function_exists('mb_substr') ? mb_substr($rawNote, 0, 500, 'UTF-8') : substr($rawNote, 0, 500))
                : '';

            $normalizedItems = [];
            foreach ($rawItems as $regIdRaw => $gradesMap) {
                $regId = (int)$regIdRaw;
                if ($regId <= 0 || !is_array($gradesMap)) continue;
                $cleanMap = [];
                foreach ($gradesMap as $gKey => $gVal) {
                    if (is_string($gKey) && isset($knownGrades[$gKey]) && $gVal !== '' && is_numeric($gVal)) {
                        $cleanMap[$gKey] = (string)max(0, min(100, (float)$gVal));
                    }
                }
                if (!empty($cleanMap)) {
                    $normalizedItems[$regId] = $cleanMap;
                }
            }

            if (empty($normalizedItems)) {
                sendJsonResponse(['success' => false, 'message' => 'Tidak ada nilai valid yang dikirim.'], 400);
            }

            try {
                $pdo->beginTransaction();
                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                $selStmt = $pdo->prepare("SELECT user_id, nilai_detail FROM tutorial_registrations WHERE id = ? AND tutorial_class_id = ?$lock");
                $updStmt = $pdo->prepare("UPDATE tutorial_registrations SET nilai_detail=?, nilai_thaharah=?, nilai_shalat=?, nilai_surat_pendek=?, nilai_amaliyah=?, nilai_jenazah=?, nilai_ujian_tulis=? WHERE id=? AND tutorial_class_id=?");

                $updatedResults = [];
                $positiveStudentIds = [];
                $regToStudentId = [];

                foreach ($normalizedItems as $regId => $gradesMap) {
                    $selStmt->execute([$regId, $class_id]);
                    $row = $selStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$row) {
                        throw new DomainException("Mahasiswa (reg_id: {$regId}) tidak terdaftar di kelas ini.");
                    }
                    $studentId = (int)$row['user_id'];
                    $existingDetail = json_decode((string)($row['nilai_detail'] ?? '{}'), true);
                    if (!is_array($existingDetail)) $existingDetail = [];

                    $hasPositive = false;
                    foreach ($gradesMap as $gKey => $gVal) {
                        $existingDetail[$gKey] = $gVal;
                        if ((float)$gVal > 0) $hasPositive = true;
                        if ($cleanBulkNote !== '') {
                            if (!isset($existingDetail['_notes']) || !is_array($existingDetail['_notes'])) {
                                $existingDetail['_notes'] = [];
                            }
                            $existingDetail['_notes'][$gKey] = $cleanBulkNote;
                        }
                    }

                    $avg_th = calcMateriAvg($existingDetail, array_keys($materi_list['thaharah']));
                    $avg_sh = calcMateriAvg($existingDetail, array_keys($materi_list['shalat']));
                    $avg_sp = calcMateriAvg($existingDetail, array_keys($materi_list['surat_pendek']));
                    $avg_am = calcMateriAvg($existingDetail, array_keys($materi_list['amaliyah']));
                    $avg_jz = calcMateriAvg($existingDetail, array_keys($materi_list['jenazah']));
                    $avg_ut = calcMateriAvg($existingDetail, array_keys($materi_list['ujian_tulis']));

                    $updStmt->execute([json_encode($existingDetail), $avg_th, $avg_sh, $avg_sp, $avg_am, $avg_jz, $avg_ut, $regId, $class_id]);

                    if ($hasPositive && $studentId > 0) {
                        $positiveStudentIds[$studentId] = true;
                        $regToStudentId[$regId] = $studentId;
                    }

                    $catAvgs = [$avg_th, $avg_sh, $avg_sp, $avg_am, $avg_jz, $avg_ut];
                    $sumAll = 0.0;
                    $cntAll = 0;
                    foreach ($catAvgs as $val) {
                        if ($val !== null) {
                            $sumAll += $val;
                            $cntAll++;
                        }
                    }

                    $updatedResults[] = [
                        'reg_id' => $regId,
                        'detail' => $existingDetail,
                        'attendance' => null,
                        'averages' => [
                            'thaharah' => $avg_th !== null ? number_format($avg_th, 1) : '-',
                            'shalat' => $avg_sh !== null ? number_format($avg_sh, 1) : '-',
                            'surat_pendek' => $avg_sp !== null ? number_format($avg_sp, 1) : '-',
                            'amaliyah' => $avg_am !== null ? number_format($avg_am, 1) : '-',
                            'jenazah' => $avg_jz !== null ? number_format($avg_jz, 1) : '-',
                            'ujian_tulis' => $avg_ut !== null ? number_format($avg_ut, 1) : '-',
                            'overall' => $cntAll > 0 ? number_format(round($sumAll / $cntAll, 2), 2) : '-'
                        ]
                    ];
                }

                $pdo->commit();

                $attendanceBySid = [];
                foreach (array_keys($positiveStudentIds) as $sid) {
                    try {
                        $attendanceBySid[(int)$sid] = recordAttendanceFromGrade($pdo, $class_id, (int)$sid);
                    } catch (PDOException $e) {
                        error_log('Gagal menyimpan kehadiran dari nilai kolektif: ' . $e->getMessage());
                        $attendanceBySid[(int)$sid] = ['saved' => false, 'message' => 'Tidak berhasil menyimpan kehadiran mahasiswa'];
                    }
                }
                foreach ($updatedResults as &$resItem) {
                    $rId = (int)$resItem['reg_id'];
                    if (isset($regToStudentId[$rId], $attendanceBySid[$regToStudentId[$rId]])) {
                        $resItem['attendance'] = $attendanceBySid[$regToStudentId[$rId]];
                    }
                }
                unset($resItem);

                sendJsonResponse([
                    'success' => true,
                    'message' => 'Nilai kolektif berhasil disimpan untuk ' . count($updatedResults) . ' mahasiswa.',
                    'updated' => $updatedResults
                ]);
            } catch (Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $statusCode = $e instanceof DomainException ? 404 : 500;
                sendJsonResponse(['success' => false, 'message' => 'Gagal menyimpan nilai kolektif: ' . $e->getMessage()], $statusCode);
            }
        }

        // Simpan Absensi
        elseif ($action === 'save_absensi') {
            $pertemuan_ke = (int)($_POST['pertemuan_ke'] ?? 0);
            $tanggal = trim((string)($_POST['tanggal'] ?? ''));
            $status_data = $_POST['status_hadir'] ?? [];
            $allowedStatuses = ['belum', 'hadir', 'izin', 'sakit', 'absen'];

            if ($pertemuan_ke <= 0 || empty($tanggal)) {
                if ($isAjax) {
                    sendJsonResponse(['success' => false, 'message' => 'Pertemuan Ke dan Tanggal harus diisi.'], 400);
                }
                $message = 'Pertemuan Ke dan Tanggal harus diisi.';
                $msgType = 'danger';
            } else {
                try {
                    $pdo->beginTransaction();
                    $insertStmt = $pdo->prepare("INSERT INTO tutorial_attendance (tutorial_class_id, user_id, pertemuan_ke, tanggal, status_hadir) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status_hadir = ?, tanggal = ?");
                    $deleteStmt = $pdo->prepare("DELETE FROM tutorial_attendance WHERE tutorial_class_id = ? AND user_id = ? AND pertemuan_ke = ?");
                    foreach ($status_data as $user_id => $status) {
                        $uid = (int)$user_id;
                        $stVal = strtolower(trim((string)$status));
                        if ($uid <= 0 || !in_array($stVal, $allowedStatuses, true)) {
                            continue;
                        }
                        if ($stVal === 'belum') {
                            $deleteStmt->execute([$class_id, $uid, $pertemuan_ke]);
                        } else {
                            $insertStmt->execute([$class_id, $uid, $pertemuan_ke, $tanggal, $stVal, $stVal, $tanggal]);
                        }
                    }
                    $pdo->commit();
                    if ($isAjax) {
                        sendJsonResponse(['success' => true, 'message' => 'Absensi berhasil disimpan.']);
                    }
                    $message = 'Data absensi pertemuan ke-' . $pertemuan_ke . ' berhasil disimpan.';
                    $msgType = 'success';
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    if ($isAjax) {
                        sendJsonResponse(['success' => false, 'message' => 'Gagal menyimpan absensi: ' . $e->getMessage()], 500);
                    }
                    $message = 'Gagal menyimpan absensi. Error: ' . $e->getMessage();
                    $msgType = 'danger';
                }
            }
        } elseif ($action === 'reset_face_photo') {
            $studentUserId = (int)($_POST['student_user_id'] ?? 0);
            if ($studentUserId <= 0) {
                if ($isAjax) {
                    sendJsonResponse(['success' => false, 'message' => 'ID mahasiswa tidak valid.'], 400);
                }
                $message = 'ID mahasiswa tidak valid.';
                $msgType = 'danger';
            } else {
                $stmtOwn = $pdo->prepare("SELECT tr.user_id, u.nama_lengkap, u.nim FROM tutorial_registrations tr JOIN users u ON tr.user_id = u.id WHERE tr.user_id = ? AND tr.tutorial_class_id = ? LIMIT 1");
                $stmtOwn->execute([$studentUserId, $class_id]);
                $targetStudent = $stmtOwn->fetch(PDO::FETCH_ASSOC);

                if (!$targetStudent) {
                    if ($isAjax) {
                        sendJsonResponse(['success' => false, 'message' => 'Mahasiswa tidak terdaftar di kelas ini.'], 403);
                    }
                    $message = 'Mahasiswa tidak terdaftar di kelas ini.';
                    $msgType = 'danger';
                } else {
                    require_once __DIR__ . '/../includes/user-exam-photo.php';
                    try {
                        resetStudentExamPhoto($pdo, $studentUserId);
                        $msgText = 'Foto acuan ' . $targetStudent['nama_lengkap'] . ' (NIM: ' . $targetStudent['nim'] . ') berhasil direset. Mahasiswa wajib mengunggah foto wajah asli yang baru.';
                        if ($isAjax) {
                            sendJsonResponse(['success' => true, 'message' => $msgText]);
                        }
                        $message = $msgText;
                        $msgType = 'success';
                    } catch (Throwable $e) {
                        if ($isAjax) {
                            sendJsonResponse(['success' => false, 'message' => 'Gagal mereset foto acuan: ' . $e->getMessage()], 500);
                        }
                        $message = 'Gagal mereset foto acuan: ' . $e->getMessage();
                        $msgType = 'danger';
                    }
                }
            }
        } elseif ($action === 'reset_cbt_attempt') {
            $studentUserId = (int)($_POST['student_user_id'] ?? 0);
            if ($studentUserId <= 0) {
                if ($isAjax) {
                    sendJsonResponse(['success' => false, 'message' => 'ID mahasiswa tidak valid.'], 400);
                }
                $message = 'ID mahasiswa tidak valid.';
                $msgType = 'danger';
            } else {
                $stmtOwn = $pdo->prepare("SELECT tr.user_id, u.nama_lengkap, u.nim FROM tutorial_registrations tr JOIN users u ON tr.user_id = u.id WHERE tr.user_id = ? AND tr.tutorial_class_id = ? LIMIT 1");
                $stmtOwn->execute([$studentUserId, $class_id]);
                $targetStudent = $stmtOwn->fetch(PDO::FETCH_ASSOC);

                if (!$targetStudent) {
                    if ($isAjax) {
                        sendJsonResponse(['success' => false, 'message' => 'Mahasiswa tidak terdaftar di kelas ini.'], 403);
                    }
                    $message = 'Mahasiswa tidak terdaftar di kelas ini.';
                    $msgType = 'danger';
                } else {
                    require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';
                    try {
                        $resetOk = tutorialRplCbtResetAttempt($pdo, $studentUserId, $class_id);
                        if ($resetOk) {
                            $msgText = 'Ujian CBT Tutorial untuk ' . $targetStudent['nama_lengkap'] . ' (NIM: ' . $targetStudent['nim'] . ') berhasil di-reset. Mahasiswa dapat mengerjakan ujian ulang.';
                            if ($isAjax) {
                                sendJsonResponse(['success' => true, 'message' => $msgText]);
                            }
                            $message = $msgText;
                            $msgType = 'success';
                        } else {
                            if ($isAjax) {
                                sendJsonResponse(['success' => false, 'message' => 'Gagal me-reset ujian CBT mahasiswa.'], 500);
                            }
                            $message = 'Gagal me-reset ujian CBT mahasiswa.';
                            $msgType = 'danger';
                        }
                    } catch (Throwable $e) {
                        if ($isAjax) {
                            sendJsonResponse(['success' => false, 'message' => 'Gagal me-reset ujian CBT: ' . $e->getMessage()], 500);
                        }
                        $message = 'Gagal me-reset ujian CBT: ' . $e->getMessage();
                        $msgType = 'danger';
                    }
                }
            }
        }
    }
}

// Get registered students
$stmt = $pdo->prepare("
    SELECT tr.id as reg_id, tr.user_id, tr.status,
           tr.nilai_thaharah, tr.nilai_shalat, tr.nilai_surat_pendek, tr.nilai_amaliyah, tr.nilai_jenazah, tr.nilai_ujian_tulis, tr.nilai_detail,
           u.nama_lengkap, u.nim, u.program_studi, u.jenis_program
    FROM tutorial_registrations tr
    JOIN users u ON tr.user_id = u.id
    WHERE tr.tutorial_class_id = ?
    ORDER BY u.nama_lengkap ASC
");
$stmt->execute([$class_id]);
$students = $stmt->fetchAll();

// Active tab
$activeTab = $_GET['tab'] ?? 'nilai';

// Absensi logic
$pertemuanSelected = 1;
$tanggalSelected = date('Y-m-d');
$attendanceData = [];
$meetings = [];

if ($activeTab === 'absensi') {
    $pertemuanSelected = (int)($_GET['pertemuan'] ?? 1);
    $stmt = $pdo->prepare("SELECT DISTINCT pertemuan_ke, tanggal FROM tutorial_attendance WHERE tutorial_class_id = ? ORDER BY pertemuan_ke ASC");
    $stmt->execute([$class_id]);
    $meetings = $stmt->fetchAll();

    $existingDate = '';
    $stmt = $pdo->prepare("SELECT user_id, status_hadir FROM tutorial_attendance WHERE tutorial_class_id = ? AND pertemuan_ke = ?");
    $stmt->execute([$class_id, $pertemuanSelected]);
    while ($row = $stmt->fetch()) {
        $attendanceData[$row['user_id']] = $row['status_hadir'];
    }

    foreach ($meetings as $m) {
        if ($m['pertemuan_ke'] == $pertemuanSelected) {
            $tanggalSelected = $m['tanggal'];
            break;
        }
    }
} elseif ($activeTab === 'rekap_absensi') {
    $max_pertemuan = 8;
    // 1. Ambil seluruh catatan absensi kelas ini
    $stmtAtt = $pdo->prepare("SELECT user_id, pertemuan_ke, status_hadir, tanggal FROM tutorial_attendance WHERE tutorial_class_id = ? ORDER BY pertemuan_ke ASC");
    $stmtAtt->execute([$class_id]);
    $attendanceRows = $stmtAtt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Ambil sesi QR yang pernah dibuat
    $stmtQr = $pdo->prepare("SELECT pertemuan_ke, created_at, expires_at FROM tutorial_qr_sessions WHERE tutorial_class_id = ? ORDER BY pertemuan_ke ASC");
    $stmtQr->execute([$class_id]);
    $qrRows = $stmtQr->fetchAll(PDO::FETCH_ASSOC);

    $qrByMeeting = [];
    foreach ($qrRows as $qr) {
        $p = (int)$qr['pertemuan_ke'];
        if (!isset($qrByMeeting[$p])) {
            $qrByMeeting[$p] = $qr;
        }
    }

    // 3. Susun matriks kehadiran mahasiswa dan statistik pertemuan
    $matrixAbsensi = [];
    $meetingDates = array_fill(1, $max_pertemuan, null);
    $meetingHadirStats = array_fill(1, $max_pertemuan, 0);
    $meetingTotalStats = array_fill(1, $max_pertemuan, 0);

    foreach ($attendanceRows as $row) {
        $uid = (int)$row['user_id'];
        $p = (int)$row['pertemuan_ke'];
        $st = strtolower(trim((string)$row['status_hadir']));
        $matrixAbsensi[$uid][$p] = $st;

        if (!empty($row['tanggal']) && empty($meetingDates[$p])) {
            $meetingDates[$p] = $row['tanggal'];
        }
        if (in_array($st, ['hadir', 'izin', 'sakit', 'absen'], true)) {
            $meetingTotalStats[$p]++;
            if ($st === 'hadir') {
                $meetingHadirStats[$p]++;
            }
        }
    }

    // Isi tanggal dari sesi QR jika belum tercatat di data absensi
    for ($i = 1; $i <= $max_pertemuan; $i++) {
        if (empty($meetingDates[$i]) && isset($qrByMeeting[$i]['created_at'])) {
            $meetingDates[$i] = substr($qrByMeeting[$i]['created_at'], 0, 10);
        }
    }

    // 4. Hitung kehadiran mengajar dosen
    $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $todayWib = $nowWib->format('Y-m-d');
    $isAfter16Wib = ((int)$nowWib->format('H') >= 16);
    $autoAbsenMeetings = [];

    $dosenMeetingsHeld = 0;
    $meetingProgressDetails = [];
    for ($i = 1; $i <= $max_pertemuan; $i++) {
        $isHeld = ($meetingTotalStats[$i] > 0 || isset($qrByMeeting[$i]));
        if ($isHeld) {
            $dosenMeetingsHeld++;
            $mDate = substr((string)($meetingDates[$i] ?? ''), 0, 10);
            if ($mDate !== '' && ($mDate < $todayWib || ($mDate === $todayWib && $isAfter16Wib))) {
                $autoAbsenMeetings[$i] = true;
            }
        }
        $meetingProgressDetails[$i] = [
            'pertemuan_ke' => $i,
            'is_held' => $isHeld,
            'tanggal' => $meetingDates[$i],
            'hadir' => $meetingHadirStats[$i],
            'total_diisi' => $meetingTotalStats[$i]
        ];
    }
    $dosenProgressPct = round(($dosenMeetingsHeld / $max_pertemuan) * 100);

    // Pertemuan terlaksana yang melewati pukul 16:00 WIB otomatis menganggap status 'belum' menjadi 'absen' (A).
    if (!empty($autoAbsenMeetings)) {
        foreach ($students as $st) {
            $uid = (int)$st['user_id'];
            foreach ($autoAbsenMeetings as $p => $_unused) {
                $rawSt = $matrixAbsensi[$uid][$p] ?? 'belum';
                if ($rawSt === '' || $rawSt === 'belum') {
                    $matrixAbsensi[$uid][$p] = 'absen';
                }
            }
        }
    }

    // 5. Hitung ringkasan kumulatif per mahasiswa
    $studentSummaries = [];
    $totalHadirAll = 0;
    $eligibleCount = 0;
    $warningCount = 0;

    foreach ($students as $st) {
        $uid = (int)$st['user_id'];
        $h = 0; $iz = 0; $sk = 0; $ab = 0;
        for ($p = 1; $p <= $max_pertemuan; $p++) {
            $status = $matrixAbsensi[$uid][$p] ?? 'belum';
            if ($status === 'hadir') $h++;
            elseif ($status === 'izin') $iz++;
            elseif ($status === 'sakit') $sk++;
            elseif ($status === 'absen') $ab++;
        }
        $pct = round(($h / $max_pertemuan) * 100, 1);
        $isEligible = ($h >= 6); // Syarat minimal 75% kehadiran (>= 6 dari 8 pertemuan)
        if ($isEligible) {
            $eligibleCount++;
        } else {
            $warningCount++;
        }
        $totalHadirAll += $pct;

        $studentSummaries[$uid] = [
            'hadir' => $h,
            'izin' => $iz,
            'sakit' => $sk,
            'absen' => $ab,
            'persen' => $pct,
            'is_eligible' => $isEligible
        ];
    }

    $avgStudentPct = count($students) > 0 ? round($totalHadirAll / count($students), 1) : 0;
} elseif ($activeTab === 'face_review') {
    require_once __DIR__ . '/../includes/user-exam-photo.php';
    $faceReviewRows = [];
    $faceStats = ['total' => count($students), 'has_photo' => 0, 'waiting_reset' => 0, 'empty' => 0];
    foreach ($students as $st) {
        $uid = (int)$st['user_id'];
        $refPhoto = getUserExamReferencePhoto($pdo, $uid);
        $resetToken = getUserExamPhotoResetToken($pdo, $uid);
        if ($refPhoto !== '') {
            $faceStatus = 'has_photo';
            $faceStats['has_photo']++;
        } elseif ($resetToken !== '') {
            $faceStatus = 'waiting_reset';
            $faceStats['waiting_reset']++;
        } else {
            $faceStatus = 'empty';
            $faceStats['empty']++;
        }
        $faceReviewRows[] = [
            'user_id' => $uid,
            'nim' => (string)($st['nim'] ?? ''),
            'nama_lengkap' => (string)($st['nama_lengkap'] ?? ''),
            'program_studi' => (string)($st['program_studi'] ?? ''),
            'jenis_program' => (string)($st['jenis_program'] ?? 'Reguler'),
            'ref_photo' => $refPhoto,
            'reset_token' => $resetToken,
            'face_status' => $faceStatus,
        ];
    }
} elseif ($activeTab === 'cbt_tutorial') {
    require_once __DIR__ . '/../includes/tutorial-rpl-helper.php';
    ensureTutorialRplCbtTables($pdo);

    if (!function_exists('formatCbtDurationIndo')) {
        function formatCbtDurationIndo(int $seconds): string {
            if ($seconds <= 0) return '0d';
            $h = intdiv($seconds, 3600);
            $m = intdiv($seconds % 3600, 60);
            $s = $seconds % 60;
            $parts = [];
            if ($h > 0) $parts[] = $h . 'j';
            if ($m > 0 || $h > 0) $parts[] = $m . 'm';
            $parts[] = $s . 'd';
            return implode(' ', $parts);
        }
    }

    $cbtSession = tutorialRplCbtGetSession($pdo, null, 'reguler');
    $cbtPassingGrade = (float)($cbtSession['passing_grade'] ?? 70.0);

    // Ambil attempt CBT terbaru per mahasiswa di kelas ini
    $stmtCbt = $pdo->prepare("
        SELECT a.*, s.title AS session_title
        FROM tutorial_rpl_cbt_attempts a
        LEFT JOIN tutorial_rpl_cbt_sessions s ON s.id = a.session_id
        WHERE a.class_id = ?
        ORDER BY a.id DESC
    ");
    $stmtCbt->execute([$class_id]);
    $attemptsByUser = [];
    $attemptIds = [];
    foreach ($stmtCbt->fetchAll(PDO::FETCH_ASSOC) as $att) {
        $uid = (int)$att['user_id'];
        if (!isset($attemptsByUser[$uid])) {
            $attemptsByUser[$uid] = $att;
            $attemptIds[] = (int)$att['id'];
        }
    }

    // Statistik jawaban live dari tutorial_rpl_cbt_items
    $cbtItemStats = [];
    if (!empty($attemptIds)) {
        $ph = implode(',', array_fill(0, count($attemptIds), '?'));
        $stmtItems = $pdo->prepare("
            SELECT
                attempt_id,
                COUNT(*) AS total_items,
                SUM(CASE WHEN answer IS NOT NULL AND answer != '' THEN 1 ELSE 0 END) AS answered_count,
                SUM(CASE WHEN answer IS NOT NULL AND answer != '' AND answer = correct_answer THEN 1 ELSE 0 END) AS live_correct_count
            FROM tutorial_rpl_cbt_items
            WHERE attempt_id IN ($ph)
            GROUP BY attempt_id
        ");
        $stmtItems->execute($attemptIds);
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $ir) {
            $cbtItemStats[(int)$ir['attempt_id']] = $ir;
        }
    }

    // Ambil arsip percobaan CBT sebelumnya per mahasiswa di kelas ini
    $archivedByUser = [];
    try {
        $stmtArc = $pdo->prepare("
            SELECT *
            FROM tutorial_rpl_cbt_attempt_archive
            WHERE class_id = ?
            ORDER BY attempt_no ASC, id ASC
        ");
        $stmtArc->execute([$class_id]);
        foreach ($stmtArc->fetchAll(PDO::FETCH_ASSOC) as $arc) {
            $archivedByUser[(int)$arc['user_id']][] = $arc;
        }
    } catch (Throwable $e) {}

    $tzWib = new DateTimeZone('Asia/Jakarta');
    $nowTs = time();
    $cbtRows = [];
    $cbtHistoryMap = [];
    $cbtStats = ['total' => count($students), 'ongoing' => 0, 'finished' => 0, 'not_started' => 0];

    foreach ($students as $st) {
        $uid = (int)$st['user_id'];
        $att = $attemptsByUser[$uid] ?? null;
        $userArchived = $archivedByUser[$uid] ?? [];

        if (!$att && empty($userArchived)) {
            $cbtStats['not_started']++;
            $cbtRows[] = [
                'user_id' => $uid,
                'nim' => (string)($st['nim'] ?? ''),
                'nama_lengkap' => (string)($st['nama_lengkap'] ?? ''),
                'program_studi' => (string)($st['program_studi'] ?? ''),
                'has_attempt' => false,
                'status' => 'not_started',
                'final_score' => null,
                'attempt_count' => 0,
                'live_score' => null,
                'live_correct' => 0,
                'answered_count' => 0,
                'total_items' => 0,
                'started_wib' => '-',
                'ended_wib' => '-',
                'ended_label' => '',
                'remaining_seconds' => 0,
                'duration_seconds' => 0,
            ];
            continue;
        }

        // Susun riwayat percobaan (arsip + attempt aktif) & hitung nilai tertinggi
        $historyList = [];
        $bestScore = null;

        foreach ($userArchived as $arcRow) {
            $arcScore = ($arcRow['score'] !== null && $arcRow['score'] !== '') ? (float)$arcRow['score'] : null;
            if ($arcScore !== null) {
                $bestScore = ($bestScore === null) ? $arcScore : max($bestScore, $arcScore);
            }
            $arcStart = (int)($arcRow['started_at'] ?? 0);
            $arcSub = ($arcRow['submitted_at'] !== null && (int)$arcRow['submitted_at'] > 0) ? (int)$arcRow['submitted_at'] : 0;
            $arcDead = (int)($arcRow['deadline_at'] ?? 0);
            $arcEnd = $arcSub > 0 ? $arcSub : $arcDead;
            $arcDur = ($arcStart > 0 && $arcEnd > 0) ? max(0, $arcEnd - $arcStart) : 0;

            $historyList[] = [
                'attempt_no' => max(1, (int)($arcRow['attempt_no'] ?? 1)),
                'status_label' => $arcSub > 0 ? 'Selesai (Arsip)' : 'Waktu Habis (Arsip)',
                'score' => $arcScore,
                'correct_count' => (int)($arcRow['correct_count'] ?? 0),
                'total_questions' => (int)($arcRow['total_questions'] ?? 0),
                'started_wib' => $arcStart > 0 ? (new DateTimeImmutable('@' . $arcStart))->setTimezone($tzWib)->format('d/m/Y H:i:s') . ' WIB' : '-',
                'ended_wib' => $arcEnd > 0 ? (new DateTimeImmutable('@' . $arcEnd))->setTimezone($tzWib)->format('d/m/Y H:i:s') . ' WIB' : '-',
                'duration_text' => formatCbtDurationIndo($arcDur),
                'is_best' => false,
            ];
        }

        $attId = $att ? (int)$att['id'] : 0;
        $stat = ($attId > 0) ? ($cbtItemStats[$attId] ?? null) : null;
        $totalItems = $stat ? (int)$stat['total_items'] : (int)($att['total_questions'] ?? 25);
        $answeredCount = $stat ? (int)$stat['answered_count'] : 0;
        $liveCorrect = $stat ? (int)$stat['live_correct_count'] : (int)($att['correct_count'] ?? 0);
        $liveScore = $totalItems > 0 ? round(($liveCorrect / $totalItems) * 100, 1) : 0.0;

        $isSubmitted = $att && ($att['submitted_at'] !== null && (int)$att['submitted_at'] > 0);
        $startedAt = $att ? (int)($att['started_at'] ?? 0) : 0;
        $deadlineAt = $att ? (int)($att['deadline_at'] ?? ($startedAt + 90 * 60)) : 0;
        $isExpired = ($att && !$isSubmitted && $deadlineAt > 0 && $nowTs >= $deadlineAt);
        $isOngoing = ($att && !$isSubmitted && !$isExpired);

        if ($isOngoing) {
            $cbtStats['ongoing']++;
            $statusKey = 'ongoing';
        } else {
            $cbtStats['finished']++;
            $statusKey = $isSubmitted ? 'submitted' : 'expired';
        }

        $activeOfficialScore = $isSubmitted ? tutorialCbtOfficialScore($att) : null;
        $activeRawScore = ($isSubmitted && $att['score'] !== null && $att['score'] !== '') ? (float)$att['score'] : null;
        if ($activeRawScore !== null) {
            $bestScore = ($bestScore === null) ? $activeRawScore : max($bestScore, $activeRawScore);
        }
        if ($activeOfficialScore !== null) {
            $bestScore = ($bestScore === null) ? $activeOfficialScore : max($bestScore, $activeOfficialScore);
        }

        $remainingSeconds = $isOngoing ? max(0, $deadlineAt - $nowTs) : 0;
        if ($isSubmitted) {
            $durationSeconds = max(0, (int)$att['submitted_at'] - $startedAt);
        } elseif ($isExpired) {
            $durationSeconds = max(0, $deadlineAt - $startedAt);
        } else {
            $durationSeconds = max(0, $nowTs - $startedAt);
        }

        $startedWib = $startedAt > 0
            ? (new DateTimeImmutable('@' . $startedAt))->setTimezone($tzWib)->format('d/m/Y H:i:s') . ' WIB'
            : '-';
        if ($isSubmitted) {
            $endedWib = (new DateTimeImmutable('@' . (int)$att['submitted_at']))->setTimezone($tzWib)->format('d/m/Y H:i:s') . ' WIB';
            $endedLabel = 'Selesai';
        } elseif ($deadlineAt > 0) {
            $endedWib = (new DateTimeImmutable('@' . $deadlineAt))->setTimezone($tzWib)->format('d/m/Y H:i:s') . ' WIB';
            $endedLabel = $isExpired ? 'Waktu Habis' : 'Batas';
        } else {
            $endedWib = '-';
            $endedLabel = '';
        }

        if ($att) {
            $historyList[] = [
                'attempt_no' => max(1, (int)($att['attempt_no'] ?? (count($historyList) + 1))),
                'status_label' => $isSubmitted ? 'Selesai (Terakhir)' : ($isOngoing ? 'Sedang Berlangsung' : 'Waktu Habis'),
                'score' => $isSubmitted ? $activeRawScore : $liveScore,
                'correct_count' => $liveCorrect,
                'total_questions' => $totalItems,
                'started_wib' => $startedWib,
                'ended_wib' => $endedWib,
                'duration_text' => formatCbtDurationIndo($durationSeconds),
                'is_ongoing' => $isOngoing,
                'is_best' => false,
            ];
        }

        if ($bestScore !== null) {
            foreach ($historyList as &$hl) {
                if (empty($hl['is_ongoing']) && $hl['score'] !== null && abs((float)$hl['score'] - $bestScore) < 0.001) {
                    $hl['is_best'] = true;
                }
            }
            unset($hl);
        }

        $cbtHistoryMap[$uid] = [
            'nama' => (string)($st['nama_lengkap'] ?? ''),
            'nim' => (string)($st['nim'] ?? ''),
            'best_score' => $bestScore,
            'history' => $historyList,
        ];

        $cbtRows[] = [
            'user_id' => $uid,
            'nim' => (string)($st['nim'] ?? ''),
            'nama_lengkap' => (string)($st['nama_lengkap'] ?? ''),
            'program_studi' => (string)($st['program_studi'] ?? ''),
            'has_attempt' => true,
            'status' => $statusKey,
            'final_score' => $bestScore,
            'attempt_count' => count($historyList),
            'live_score' => $liveScore,
            'live_correct' => $liveCorrect,
            'answered_count' => $answeredCount,
            'total_items' => $totalItems,
            'started_wib' => $startedWib,
            'ended_wib' => $endedWib,
            'ended_label' => $endedLabel,
            'remaining_seconds' => $remainingSeconds,
            'duration_seconds' => $durationSeconds,
        ];
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div style="margin-bottom:20px;">
    <a href="<?= BASE_URL ?>/dosen/kelas.php" class="btn btn-sm btn-outline">&larr; Kembali ke Daftar Kelas</a>
</div>

<div class="card" style="margin-bottom:20px; border-top:4px solid var(--primary);">
    <div class="card-body">
        <h2 style="margin-bottom:10px;"><?= sanitize($kelas['nama_kelas']) ?></h2>
        <div style="display:flex; flex-wrap:wrap; gap:20px; color:#475569; font-size:14px;">
            <div><strong>Jadwal:</strong> <?= sanitize($kelas['hari']) ?>, <?= sanitize($kelas['jam']) ?></div>
            <div><strong>Ruangan:</strong> <?= sanitize($kelas['ruangan']) ?></div>
            <div><strong>Semester:</strong> <?= sanitize($kelas['semester']) ?></div>
            <div><strong>Total Mahasiswa:</strong> <?= count($students) ?></div>
        </div>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $msgType ?>"><?= sanitize($message) ?></div>
<?php endif; ?>
<?php if ($attendanceResult !== null): ?>
    <div class="alert alert-<?= $attendanceResult['saved'] ? 'success' : 'danger' ?>">
        <?= $attendanceResult['saved'] ? '✓' : '✗' ?> <?= sanitize($attendanceResult['message']) ?>
    </div>
<?php endif; ?>

<!-- Tabs -->
<div class="tabs no-print dosen-kelas-tabs" style="display:flex; gap:10px; margin-bottom:20px; border-bottom:1px solid #e2e8f0; flex-wrap:wrap;">
    <a href="?id=<?= $class_id ?>&tab=nilai" style="padding:10px 20px; text-decoration:none; color:<?= $activeTab==='nilai' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='nilai' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='nilai' ? 'bold' : 'normal' ?>;">📝 Penilaian</a>
    <a href="?id=<?= $class_id ?>&tab=absensi" style="padding:10px 20px; text-decoration:none; color:<?= $activeTab==='absensi' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='absensi' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='absensi' ? 'bold' : 'normal' ?>;">📱 Input Absensi & QR</a>
    <a href="?id=<?= $class_id ?>&tab=rekap_absensi" style="padding:10px 20px; text-decoration:none; color:<?= $activeTab==='rekap_absensi' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='rekap_absensi' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='rekap_absensi' ? 'bold' : 'normal' ?>;">📊 Rekap Kehadiran</a>
    <a href="?id=<?= $class_id ?>&tab=face_review" style="padding:10px 20px; text-decoration:none; color:<?= $activeTab==='face_review' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='face_review' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='face_review' ? 'bold' : 'normal' ?>;">🪪 Face Review</a>
    <a href="?id=<?= $class_id ?>&tab=cbt_tutorial" style="padding:10px 20px; text-decoration:none; color:<?= $activeTab==='cbt_tutorial' ? 'var(--primary)' : '#64748b' ?>; border-bottom:2px solid <?= $activeTab==='cbt_tutorial' ? 'var(--primary)' : 'transparent' ?>; font-weight:<?= $activeTab==='cbt_tutorial' ? 'bold' : 'normal' ?>;">💻 CBT Ujian Tutorial</a>
</div>
<style>
@media (min-width: 768px) {
    .dosen-face-table td { padding: 12px 10px; }
    .dosen-cbt-table td { padding: 11px 8px; }
    .dosen-td-center { text-align: center; }
    .dosen-td-nowrap { white-space: nowrap; }
}
@media (max-width: 767.98px) {
    .dosen-face-table tbody td.dosen-td-center,
    .dosen-cbt-table tbody td.dosen-td-center {
        text-align: right;
    }
    .dosen-cbt-table tbody td.dosen-td-nowrap {
        white-space: normal;
        word-break: break-word;
    }
    .dosen-face-table tbody td.dosen-cell-actions form,
    .dosen-cbt-table tbody td.dosen-cell-actions form {
        display: block !important;
        width: 100%;
    }
    .dosen-face-table tbody td.dosen-cell-actions .btn,
    .dosen-cbt-table tbody td.dosen-cell-actions .btn {
        width: 100%;
        min-height: 44px;
    }
}
</style>

<?php if ($activeTab === 'nilai'):
    $categories = [
        'thaharah' => ['Thaharah', 'Ketuntasan Hafalan Thaharah'],
        'shalat' => ['Shalat', 'Ketuntasan Hafalan Bacaan Shalat'],
        'surat_pendek' => ['Surat Pendek', 'Ketuntasan Hafalan Surat Pendek'],
        'amaliyah' => ['Amaliyah', 'Ketuntasan Hafalan Amaliyah'],
        'jenazah' => ['Jenazah', 'Ketuntasan Praktek Merawat Jenazah'],
        'ujian_tulis' => ['Ujian Tulis', 'Nilai Ujian Tulis'],
    ];
?>
    <!-- TAB NILAI -->
    <div class="card">
        <div class="card-header">📝 Daftar Mahasiswa & Penilaian</div>
        <div class="card-body">
            <?php if (empty($students)): ?>
                <div class="empty-state">
                    <p>Belum ada mahasiswa yang terdaftar di kelas ini.</p>
                </div>
            <?php else: ?>
                <div class="bulk-nilai-toolbar" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px; padding:10px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px;">
                    <div style="font-size:13px; color:#334155;">
                        <strong id="bulkNilaiCount">0</strong> mahasiswa dipilih untuk penilaian kolektif
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <button type="button" id="btnClearBulkNilai" class="btn btn-sm btn-outline" onclick="clearBulkNilaiSelection()" disabled>Bersihkan Pilihan</button>
                        <button type="button" id="btnOpenBulkNilai" class="btn btn-sm btn-primary" onclick="openBulkNilaiModal()" disabled>⚡ Nilai Kolektif</button>
                    </div>
                </div>
                <div class="table-responsive dosen-table-wrap">
                    <table class="dosen-stack-table dosen-nilai-table">
                        <thead>
                            <tr>
                                <th width="36" style="text-align:center;" data-orderable="false">
                                    <input type="checkbox" id="bulkNilaiSelectAll" aria-label="Pilih semua mahasiswa" onchange="toggleAllBulkNilai(this.checked)">
                                </th>
                                <th width="40">No</th>
                                <th>Mahasiswa</th>
                                <?php foreach ($categories as [$label]): ?>
                                    <th scope="col"><?= sanitize($label) ?></th>
                                <?php endforeach; ?>
                                <th>Rata-Rata</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; foreach($students as $s):
                                $sDetailArr = json_decode((string)($s['nilai_detail'] ?? '{}'), true);
                                $sNotesMap = is_array($sDetailArr['_notes'] ?? null) ? $sDetailArr['_notes'] : [];
                            ?>
                            <tr data-reg-id="<?= $s['reg_id'] ?>">
                                <td align="center" class="dosen-cell-select" data-label="Pilih">
                                    <input type="checkbox" class="bulk-nilai-check" value="<?= (int)$s['reg_id'] ?>" aria-label="<?= sanitize('Pilih ' . $s['nama_lengkap']) ?>" onchange="updateBulkNilaiSelectionState()">
                                </td>
                                <td align="center" class="dosen-cell-no" data-label="No"><?= $no++ ?></td>
                                <td class="dosen-cell-title" data-label="Mahasiswa">
                                    <strong><?= adminUserProfileLink($s['nama_lengkap'], $s['user_id'] ?? null) ?></strong><br>
                                    <small style="color:#64748b;"><?= sanitize($s['nim']) ?> - <?= sanitize($s['program_studi']) ?> <?= renderJenisProgramBadge($s['jenis_program'] ?? 'Reguler', true) ?></small>
                                </td>
                                <?php
                                $sum = 0;
                                $count = 0;
                                foreach ($categories as $category => [$label]):
                                    $score = $s['nilai_' . $category];
                                    if ($score !== null) {
                                        $sum += (float)$score;
                                        $count++;
                                    }
                                    $displayScore = $score === null ? '-' : number_format($score, 1);
                                    $scoreId = 'nilai-' . (int)$s['reg_id'] . '-' . $category;
                                    $catNotes = [];
                                    foreach ($materi_list[$category] as $mKey => $mTitle) {
                                        $nVal = isset($sNotesMap[$mKey]) ? trim((string)$sNotesMap[$mKey]) : '';
                                        if ($nVal !== '') {
                                            $catNotes[] = count($materi_list[$category]) > 1
                                                ? 'Catatan (' . $mTitle . '): ' . $nVal
                                                : 'Catatan: ' . $nVal;
                                        }
                                    }
                                ?>
                                <td align="center" class="dosen-cell-score"
                                    data-order="<?= $score === null ? '' : $displayScore ?>" data-search="<?= $displayScore ?>">
                                    <button type="button" class="dosen-score-button" data-nilai-category="<?= $category ?>"
                                            aria-label="<?= sanitize('Input nilai ' . $label . ' untuk ' . $s['nama_lengkap']) ?>"
                                            aria-describedby="<?= $scoreId ?>" aria-haspopup="dialog" aria-controls="nilaiModal"
                                            onclick="openNilaiModalFromBtn(this)">
                                        <span class="dosen-score-label" aria-hidden="true"><?= sanitize($label) ?></span>
                                        <span id="<?= $scoreId ?>" data-score-col="<?= $category ?>"><?= $displayScore ?></span>
                                    </button>
                                    <div class="dosen-cell-notes" data-note-col="<?= $category ?>"<?= empty($catNotes) ? ' hidden' : '' ?> style="margin-top:4px; text-align:left; font-size:11px; line-height:1.35; color:#78350f; background:#fffbeb; border:1px solid #fde68a; border-radius:6px; padding:4px 6px; max-width:170px; white-space:pre-wrap; word-break:break-word;"><?php foreach ($catNotes as $cn): ?><div><?= sanitize($cn) ?></div><?php endforeach; ?></div>
                                </td>
                                <?php endforeach; ?>
                                <td align="center" class="dosen-cell-average" data-label="Rata-Rata">
                                    <strong data-score-col="overall"><?= $count > 0 ? number_format(round($sum / $count, 2), 2) : '-' ?></strong>
                                </td>
                                <td class="dosen-cell-actions" data-label="Aksi">
                                    <button type="button"
                                            class="btn btn-sm btn-primary btn-input-nilai"
                                            data-reg-id="<?= $s['reg_id'] ?>"
                                            data-student-name="<?= htmlspecialchars($s['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>"
                                            data-nilai-detail="<?= htmlspecialchars($s['nilai_detail'] ?? '{}', ENT_QUOTES, 'UTF-8') ?>"
                                            aria-haspopup="dialog" aria-controls="nilaiModal"
                                            onclick="openNilaiModalFromBtn(this)">✏️ Input Rinci</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Nilai Rinci -->
    <div id="nilaiModal" class="nilai-modal-overlay" role="dialog" aria-labelledby="nilaiModalHeading" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000; overflow-y:auto;">
        <div class="nilai-modal-dialog" style="background:#fff; width:90%; max-width:800px; margin:40px auto; border-radius:8px; box-shadow:0 10px 25px rgba(0,0,0,0.2);">
            <form method="POST" id="formNilaiRinci">
                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                <input type="hidden" name="action" value="save_nilai_detail">
                <input type="hidden" name="reg_id" id="modal_reg_id" value="">

                <div class="nilai-modal-head" style="padding:20px; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:12px; position:sticky; top:0; background:#fff; z-index:10; border-radius:8px 8px 0 0;">
                    <h3 id="nilaiModalHeading" style="margin:0;"><span id="modal_nilai_title">Input Nilai Rinci</span> · <span id="modal_student_name"></span></h3>
                    <button type="button" onclick="closeNilaiModal()" aria-label="Tutup" class="nilai-modal-close" style="background:none; border:none; font-size:24px; cursor:pointer;">&times;</button>
                </div>

                <div class="nilai-modal-body" style="padding:20px;">
                    <?php foreach ($categories as $cat_key => [$label, $heading]): ?>
                    <section data-nilai-category-panel="<?= $cat_key ?>" data-nilai-label="<?= sanitize($label) ?>" style="margin-bottom:30px;">
                        <h4 style="background:#f1f5f9; padding:10px; border-radius:4px; margin-bottom:10px;"><?= sanitize($heading) ?></h4>
                        <table class="nilai-rinci-table" style="width:100%; border-collapse:collapse;">
                            <tbody>
                                <?php foreach($materi_list[$cat_key] as $key => $materi): ?>
                                <tr style="border-bottom:1px solid #e2e8f0;">
                                    <td class="nilai-rinci-materi" style="padding:10px 5px; width:40%;"><?= sanitize($materi) ?></td>
                                    <td class="nilai-rinci-input" style="padding:10px 5px; width:15%;">
                                        <input type="number" step="0.01" min="0" max="100" name="detail[<?= $key ?>]" id="input_<?= $key ?>" inputmode="decimal" style="width:100%; padding:6px; border:1px solid #cbd5e1; border-radius:4px;" placeholder="0-100">
                                    </td>
                                    <td class="nilai-rinci-quick" style="padding:10px 5px;">
                                        <div class="nilai-quick-group" style="display:flex; gap:5px; flex-wrap:wrap; align-items:center;">
                                            <button type="button" class="btn btn-sm btn-outline" style="padding:4px 8px;" onclick="setVal('<?= $key ?>', 60, this)">60</button>
                                            <button type="button" class="btn btn-sm btn-outline" style="padding:4px 8px;" onclick="setVal('<?= $key ?>', 70, this)">70</button>
                                            <button type="button" class="btn btn-sm btn-outline" style="padding:4px 8px;" onclick="setVal('<?= $key ?>', 80, this)">80</button>
                                            <button type="button" class="btn btn-sm btn-outline" style="padding:4px 8px;" onclick="setVal('<?= $key ?>', 90, this)">90</button>
                                            <button type="button" class="btn btn-sm btn-outline" style="padding:4px 8px; background:#dcfce7; color:#166534; border-color:#86efac;" onclick="setVal('<?= $key ?>', 100, this)">100</button>
                                            <button type="button" class="btn btn-sm btn-outline btn-nilai-catatan" data-note-toggle="<?= $key ?>" aria-expanded="false" aria-controls="note_wrap_<?= $key ?>" onclick="toggleNilaiNote('<?= $key ?>', this)" style="padding:4px 8px; background:#f8fafc; color:#475569; border-color:#cbd5e1;" title="Tambah atau ubah catatan poin penilaian">📝 Catatan</button>
                                            <span class="nilai-save-status" role="status" data-grade-key="<?= $key ?>"></span>
                                        </div>
                                        <div id="note_preview_<?= $key ?>" class="nilai-note-preview" hidden style="margin-top:6px; padding:6px 8px; background:#fffbeb; border:1px solid #fde68a; border-radius:4px; font-size:12.5px; color:#78350f; line-height:1.4; display:none; align-items:flex-start; justify-content:space-between; gap:8px;">
                                            <span id="note_preview_text_<?= $key ?>" class="nilai-note-preview-text" style="flex:1; min-width:0; white-space:pre-wrap; word-break:break-word;"></span>
                                            <button type="button" class="btn-nilai-note-clear" onclick="clearNilaiNote('<?= $key ?>')" aria-label="Hapus catatan <?= sanitize($materi) ?>" title="Hapus catatan" style="flex-shrink:0; background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; border-radius:4px; width:22px; height:22px; line-height:1; font-size:14px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; padding:0;">&times;</button>
                                        </div>
                                        <div id="note_wrap_<?= $key ?>" class="nilai-note-wrap" hidden style="margin-top:6px;">
                                            <textarea name="notes[<?= $key ?>]" id="note_<?= $key ?>" class="nilai-note-input" data-note-key="<?= $key ?>" rows="2" maxlength="500" placeholder="Tulis catatan untuk <?= sanitize($materi) ?>..." style="width:100%; padding:6px 8px; border:1px solid #cbd5e1; border-radius:4px; font-size:12.5px; resize:vertical;"></textarea>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </section>
                    <?php endforeach; ?>
                </div>

                <div class="nilai-modal-foot" style="padding:16px 20px; border-top:1px solid #e2e8f0; display:flex; justify-content:flex-end; align-items:center; gap:12px; flex-wrap:wrap; position:sticky; bottom:0; background:#fff; border-radius:0 0 8px 8px;">
                    <button type="button" class="btn btn-outline" onclick="closeNilaiModal()">Tutup</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Nilai Kolektif (Dua Kolom Kanan-Kiri) -->
    <style>
        .bulk-nilai-grid {
            display: grid;
            grid-template-columns: minmax(280px, 1fr) minmax(320px, 1.35fr);
            gap: 18px;
            align-items: start;
        }
        @media (max-width: 768px) {
            .bulk-nilai-grid {
                grid-template-columns: 1fr;
            }
        }
        .bulk-nilai-col {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 14px;
        }
        .bulk-student-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 410px;
            overflow-y: auto;
            padding-right: 4px;
        }
        .bulk-student-item {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .bulk-student-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .bulk-quick-row {
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
        }
        .bulk-quick-btn {
            padding: 3px 8px;
            font-size: 12px;
            border: 1px solid #cbd5e1;
            background: #f1f5f9;
            color: #1e293b;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }
        .bulk-quick-btn:hover {
            background: #e2e8f0;
        }
        .bulk-student-save-status {
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .bulk-student-save-status[data-state="saving"] {
            color: #475569;
        }
        .bulk-student-save-status[data-state="saved"] {
            color: #15803d;
        }
        .bulk-student-save-status[data-state="error"] {
            color: #b91c1c;
        }
    </style>
    <div id="bulkNilaiModal" class="nilai-modal-overlay" role="dialog" aria-labelledby="bulkNilaiModalHeading" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.55); z-index:1010; overflow-y:auto;">
        <div class="nilai-modal-dialog" style="background:#fff; width:94%; max-width:1060px; margin:28px auto; border-radius:10px; box-shadow:0 12px 30px rgba(0,0,0,0.22);">
            <div class="nilai-modal-head" style="padding:18px 20px; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:12px; position:sticky; top:0; background:#fff; z-index:10; border-radius:10px 10px 0 0;">
                <div>
                    <h3 id="bulkNilaiModalHeading" style="margin:0; font-size:18px;">⚡ Penilaian Kolektif Mahasiswa</h3>
                    <small style="color:#64748b;">Menilai <strong id="bulkModalSelectedCount">0</strong> mahasiswa sekaligus (nilai sama maupun berbeda)</small>
                </div>
                <button type="button" onclick="closeBulkNilaiModal()" aria-label="Tutup" class="nilai-modal-close" style="background:none; border:none; font-size:24px; cursor:pointer;">&times;</button>
            </div>
            <div class="nilai-modal-body" style="padding:18px 20px;">
                <div class="bulk-nilai-grid">
                    <!-- Kolom Kiri: Pengaturan Komponen & Nilai Sama -->
                    <div class="bulk-nilai-col">
                        <h4 style="margin:0 0 12px; font-size:15px; color:#0f172a; border-bottom:1px solid #cbd5e1; padding-bottom:8px;">1. Komponen &amp; Pengisian Cepat</h4>
                        <div style="margin-bottom:12px;">
                            <label for="bulkNilaiCategory" style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">Kategori Penilaian</label>
                            <select id="bulkNilaiCategory" class="form-control" onchange="onBulkCategoryChange()">
                                <?php foreach ($categories as $cat_key => [$catLabel]): ?>
                                    <option value="<?= htmlspecialchars($cat_key, ENT_QUOTES, 'UTF-8') ?>"><?= sanitize($catLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div style="margin-bottom:14px;">
                            <label for="bulkNilaiMateri" style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">Komponen / Materi</label>
                            <select id="bulkNilaiMateri" class="form-control" onchange="renderBulkStudentRows()"></select>
                        </div>
                        <div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:12px; margin-bottom:12px;">
                            <label for="bulkSameScoreInput" style="display:block; font-size:12.5px; font-weight:700; color:#0f172a; margin-bottom:6px;">Samakan Nilai untuk Semua yang Dicentang</label>
                            <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:8px;">
                                <input type="number" id="bulkSameScoreInput" class="form-control" min="0" max="100" step="0.5" placeholder="0 - 100" style="width:110px; font-weight:700;">
                                <button type="button" class="btn btn-sm btn-primary" onclick="applyBulkSameScore()">Terapkan ke Semua</button>
                                <span id="bulkSameSaveStatus" class="bulk-student-save-status" role="status"></span>
                            </div>
                            <div class="bulk-quick-row">
                                <span style="font-size:11.5px; color:#64748b;">Cepat:</span>
                                <?php foreach ([70, 75, 80, 85, 90, 95, 100] as $qs): ?>
                                    <button type="button" class="bulk-quick-btn" onclick="applyBulkQuickScore(<?= $qs ?>)"><?= $qs ?></button>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div>
                            <label for="bulkNilaiNote" style="display:block; font-size:12.5px; font-weight:700; color:#334155; margin-bottom:4px;">Catatan Kolektif (Opsional)</label>
                            <textarea id="bulkNilaiNote" class="form-control" rows="2" maxlength="500" placeholder="Kosongkan jika tidak ingin mengubah catatan mahasiswa..." oninput="scheduleAutoSaveBulkNote()" onchange="autoSaveBulkAll()"></textarea>
                        </div>
                        <p style="margin:10px 0 0; font-size:12px; color:#475569; line-height:1.45;">
                            Tip: Setiap nilai yang Anda isi atau terapkan otomatis tersimpan ke server dan dapat langsung diubah per mahasiswa di kolom kanan.
                        </p>
                    </div>

                    <!-- Kolom Kanan: Daftar Mahasiswa Terpilih & Nilai Individu -->
                    <div class="bulk-nilai-col">
                        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #cbd5e1; padding-bottom:8px; margin-bottom:12px; gap:8px;">
                            <h4 style="margin:0; font-size:15px; color:#0f172a;">2. Daftar Mahasiswa (<span id="bulkRightCount">0</span>)</h4>
                            <button type="button" class="btn btn-sm btn-outline" onclick="clearAllBulkInputs()">Kosongkan Input</button>
                        </div>
                        <div id="bulkStudentList" class="bulk-student-list"></div>
                    </div>
                </div>
            </div>
            <div class="nilai-modal-foot" style="padding:14px 20px; border-top:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; position:sticky; bottom:0; background:#fff; border-radius:0 0 10px 10px;">
                <div id="bulkNilaiFeedback" role="status" style="font-size:13px; font-weight:600; color:#334155;">Perubahan nilai otomatis tersimpan.</div>
                <div style="display:flex; gap:10px; align-items:center;">
                    <button type="button" class="btn btn-outline" onclick="closeBulkNilaiModal()">Tutup</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    var nilaiSaveTimer = null;
    var nilaiUnsavedStatuses = new Set();
    var nilaiDirty = false;
    var nilaiFeedbackVersion = 0;
    var nilaiSaveQueue = Promise.resolve();
    var nilaiActiveSavePromise = null;
    var nilaiModalTrigger = null;

    function trackNilaiChange(control) {
        var status = control.closest('tr').querySelector('.nilai-save-status');
        status.dataset.version = String(++nilaiFeedbackVersion);
        if (!control.classList.contains('nilai-note-input') && control.nextElementSibling !== status) {
            control.after(status);
        }
        nilaiUnsavedStatuses.add(status);
        nilaiDirty = true;
        return status;
    }

    function updateNilaiNoteButtonState(key) {
        var btn = document.querySelector('.btn-nilai-catatan[data-note-toggle="' + key + '"]');
        var noteEl = document.getElementById('note_' + key);
        var previewEl = document.getElementById('note_preview_' + key);
        var previewTextEl = document.getElementById('note_preview_text_' + key);
        if (!btn || !noteEl) return;
        var cleanText = noteEl.value.trim();
        var hasNote = cleanText !== '';
        btn.dataset.hasNote = hasNote ? '1' : '0';
        btn.textContent = hasNote ? '📝 Catatan ✓' : '📝 Catatan';
        btn.style.background = hasNote ? '#fef3c7' : '#f8fafc';
        btn.style.color = hasNote ? '#92400e' : '#475569';
        btn.style.borderColor = hasNote ? '#fcd34d' : '#cbd5e1';
        if (previewEl) {
            if (hasNote) {
                if (previewTextEl) previewTextEl.textContent = 'Catatan: ' + cleanText;
                previewEl.hidden = false;
                previewEl.style.display = 'flex';
            } else {
                if (previewTextEl) previewTextEl.textContent = '';
                previewEl.hidden = true;
                previewEl.style.display = 'none';
            }
        }
    }

    function clearNilaiNote(key) {
        var noteEl = document.getElementById('note_' + key);
        if (!noteEl) return;
        noteEl.value = '';
        updateNilaiNoteButtonState(key);
        trackNilaiChange(noteEl);
        autoSaveNilaiNow();
    }

    function toggleNilaiNote(key, button) {
        var wrap = document.getElementById('note_wrap_' + key);
        if (!wrap) return;
        var willShow = wrap.hidden;
        wrap.hidden = !willShow;
        if (button) button.setAttribute('aria-expanded', willShow ? 'true' : 'false');
        if (willShow) {
            var noteEl = document.getElementById('note_' + key);
            if (noteEl) noteEl.focus();
        }
    }

    function setNilaiStatus(status, text, state, attendance) {
        status.dataset.state = state;
        status.textContent = text;
        if (attendance) {
            var result = document.createElement('span');
            result.className = 'nilai-attendance-result';
            result.dataset.state = attendance.saved ? 'saved' : 'error';
            result.textContent = (attendance.saved ? '✓ ' : '✗ ') + attendance.message;
            status.append(result);
        }
    }

    function openNilaiModalFromBtn(btn) {
        var studentButton = btn.closest('tr').querySelector('.btn-input-nilai');
        nilaiModalTrigger = btn;
        openNilaiModal(studentButton.dataset.regId, studentButton.dataset.studentName,
            studentButton.dataset.nilaiDetail || '{}', btn.dataset.nilaiCategory);
    }

    function openNilaiModal(regId, studentName, detailJson, category) {
        if (nilaiSaveTimer) {
            clearTimeout(nilaiSaveTimer);
            nilaiSaveTimer = null;
        }
        nilaiUnsavedStatuses.clear();
        nilaiDirty = false;
        document.querySelectorAll('#formNilaiRinci .nilai-save-status').forEach(function(status) {
            delete status.dataset.version;
            status.textContent = '';
        });

        document.getElementById('modal_reg_id').value = regId;
        document.getElementById('modal_student_name').textContent = studentName;

        var modal = document.getElementById('nilaiModal');
        var panels = Array.from(modal.querySelectorAll('[data-nilai-category-panel]'));
        var selectedPanel = panels.find(function(panel) {
            return panel.dataset.nilaiCategoryPanel === category;
        });
        panels.forEach(function(panel) {
            // Sembunyikan tampilan saja agar nilai komponen lain tetap ikut dalam FormData.
            panel.hidden = !!selectedPanel && panel !== selectedPanel;
        });
        document.getElementById('modal_nilai_title').textContent = selectedPanel
            ? 'Input Nilai ' + selectedPanel.dataset.nilaiLabel : 'Input Nilai Rinci';

        // Clear all inputs and notes first
        var inputs = document.querySelectorAll('#formNilaiRinci input[type="number"]');
        inputs.forEach(function(inp) { inp.value = ''; });
        document.querySelectorAll('#formNilaiRinci .nilai-note-input').forEach(function(inp) {
            inp.value = '';
            updateNilaiNoteButtonState(inp.dataset.noteKey);
        });
        document.querySelectorAll('#formNilaiRinci .nilai-note-wrap').forEach(function(wrap) { wrap.hidden = true; });
        document.querySelectorAll('#formNilaiRinci .btn-nilai-catatan').forEach(function(btn) { btn.setAttribute('aria-expanded', 'false'); });

        // Parse and fill existing data
        if (detailJson && detailJson.trim() !== '') {
            try {
                var detail = JSON.parse(detailJson);
                for (var key in detail) {
                    if (key === '_notes') continue;
                    var el = document.getElementById('input_' + key);
                    if (el) {
                        el.value = detail[key];
                    }
                }
                if (detail._notes && typeof detail._notes === 'object') {
                    for (var noteKey in detail._notes) {
                        var noteEl = document.getElementById('note_' + noteKey);
                        if (noteEl) {
                            noteEl.value = detail._notes[noteKey];
                            updateNilaiNoteButtonState(noteKey);
                        }
                    }
                }
            } catch (e) {
                console.error("Invalid JSON:", e);
            }
        }

        modal.style.display = 'block';
        modal.scrollTop = 0;
        modal.querySelector('.nilai-modal-close').focus();
    }

    function closeNilaiModal() {
        autoSaveNilaiNow().then(function(saved) {
            if (saved && !nilaiActiveSavePromise && !nilaiDirty) {
                document.getElementById('nilaiModal').style.display = 'none';
                if (nilaiModalTrigger) nilaiModalTrigger.focus();
                nilaiModalTrigger = null;
            }
        });
    }

    function setVal(key, val, button) {
        var inp = document.getElementById('input_' + key);
        if (!inp) return;
        inp.value = val;
        trackNilaiChange(button);
        autoSaveNilaiNow();
    }

    function scheduleAutoSaveNilai(event) {
        var status = trackNilaiChange(event.currentTarget);
        setNilaiStatus(status, 'Menunggu selesai mengetik…', 'saving');
        if (nilaiSaveTimer) {
            clearTimeout(nilaiSaveTimer);
        }
        nilaiSaveTimer = setTimeout(function() {
            nilaiSaveTimer = null;
            autoSaveNilaiNow();
        }, 550);
    }

    var nilaiMateriMap = <?= json_encode($materi_list, JSON_UNESCAPED_UNICODE) ?>;

    function updateRowCategoryNotes(row, detail) {
        if (!row) return;
        var notesObj = (detail && detail._notes && typeof detail._notes === 'object') ? detail._notes : {};
        Object.keys(nilaiMateriMap).forEach(function(cat) {
            var noteBox = row.querySelector('.dosen-cell-notes[data-note-col="' + cat + '"]');
            if (!noteBox) return;
            noteBox.innerHTML = '';
            var items = nilaiMateriMap[cat] || {};
            var itemKeys = Object.keys(items);
            var hasAny = false;
            itemKeys.forEach(function(k) {
                var val = typeof notesObj[k] === 'string' ? notesObj[k].trim() : '';
                if (!val) return;
                hasAny = true;
                var line = document.createElement('div');
                line.textContent = itemKeys.length > 1
                    ? 'Catatan (' + items[k] + '): ' + val
                    : 'Catatan: ' + val;
                noteBox.appendChild(line);
            });
            noteBox.hidden = !hasAny;
        });
    }

    function autoSaveNilaiNow() {
        var form = document.getElementById('formNilaiRinci');
        if (!form || !nilaiDirty) return nilaiActiveSavePromise || Promise.resolve(true);
        if (nilaiSaveTimer) {
            clearTimeout(nilaiSaveTimer);
            nilaiSaveTimer = null;
        }

        var regId = document.getElementById('modal_reg_id').value;
        if (!regId) return Promise.resolve(false);

        nilaiDirty = false;
        var formData = new FormData(form);
        formData.append('ajax', '1');
        var feedback = new Map();
        nilaiUnsavedStatuses.forEach(function(status) {
            var version = String(++nilaiFeedbackVersion);
            status.dataset.version = version;
            feedback.set(status, version);
            formData.append('edited_grade_keys[]', status.dataset.gradeKey);
        });
        function report(text, state, attendance) {
            feedback.forEach(function(version, status) {
                if (status.dataset.version !== version) return;
                var score = Number(formData.get('detail[' + status.dataset.gradeKey + ']'));
                setNilaiStatus(status, text, state, score > 0 ? attendance : null);
                if (state === 'saved') nilaiUnsavedStatuses.delete(status);
            });
        }
        report('⏳ Menyimpan nilai…', 'saving');

        var url = window.location.href;

        // Setiap permintaan membawa seluruh nilai, sehingga simpan sesuai urutan edit.
        var save = nilaiSaveQueue.then(async function() {
            try {
                var response = await fetch(url, { method: 'POST', body: formData, credentials: 'same-origin' });
                var data = await response.json();
                if (!response.ok || !data || !data.success) {
                    var message = data && data.message ? data.message : 'Gagal menyimpan nilai.';
                    report('⚠ ' + message, 'error');
                    return false;
                }

                var row = document.querySelector('tr[data-reg-id="' + data.reg_id + '"]');
                if (row && data.averages) {
                    Object.keys(data.averages).forEach(function(col) {
                        var cell = row.querySelector('[data-score-col="' + col + '"]');
                        if (!cell) return;
                        var score = data.averages[col];
                        cell.textContent = score;
                        var tableCell = cell.closest('td[data-order]');
                        if (tableCell) {
                            tableCell.dataset.order = score === '-' ? '' : score;
                            tableCell.dataset.search = score;
                        }
                    });
                    var btn = row.querySelector('.btn-input-nilai');
                    if (btn && data.detail !== undefined) {
                        btn.setAttribute('data-nilai-detail', JSON.stringify(data.detail));
                    }
                    if (data.detail !== undefined) {
                        updateRowCategoryNotes(row, data.detail);
                    }
                    var table = row.closest('table');
                    if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable(table)) {
                        jQuery(table).DataTable().row(row).invalidate('dom');
                    }
                }
                report('✓ Berhasil tersimpan', 'saved', data.attendance);
                return true;
            } catch (error) {
                report('⚠ Gagal terhubung ke server. Periksa koneksi.', 'error');
                return false;
            }
        });

        nilaiSaveQueue = save;
        nilaiActiveSavePromise = save;
        save.then(function() {
            if (nilaiActiveSavePromise === save) nilaiActiveSavePromise = null;
        });
        return save;
    }

    (function initNilaiAutoSave() {
        var form = document.getElementById('formNilaiRinci');
        if (!form) return;
        form.addEventListener('keydown', function(e) {
            if (e.key !== 'Escape') return;
            e.preventDefault();
            closeNilaiModal();
        });
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            autoSaveNilaiNow();
        });
        var inputs = form.querySelectorAll('input[type="number"]');
        inputs.forEach(function(inp) {
            inp.addEventListener('input', scheduleAutoSaveNilai);
            inp.addEventListener('change', autoSaveNilaiNow);
            inp.addEventListener('blur', autoSaveNilaiNow);
        });
        var noteInputs = form.querySelectorAll('.nilai-note-input');
        noteInputs.forEach(function(noteInp) {
            noteInp.addEventListener('input', function(e) {
                updateNilaiNoteButtonState(noteInp.dataset.noteKey);
                scheduleAutoSaveNilai(e);
            });
            noteInp.addEventListener('change', autoSaveNilaiNow);
            noteInp.addEventListener('blur', autoSaveNilaiNow);
        });
    })();

    // ── Penilaian Kolektif (Checkbox + Modal 2 Kolom) ──────────────────────────
    function getAllBulkNilaiCheckboxes() {
        var table = document.querySelector('.dosen-nilai-table');
        if (table && window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable(table)) {
            var nodes = jQuery(table).DataTable().rows().nodes().toArray();
            var list = [];
            nodes.forEach(function(tr) {
                var cb = tr.querySelector('.bulk-nilai-check');
                if (cb) list.push(cb);
            });
            return list;
        }
        return Array.from(document.querySelectorAll('.bulk-nilai-check'));
    }

    function getSelectedBulkStudents() {
        return getAllBulkNilaiCheckboxes()
            .filter(function(cb) { return cb.checked; })
            .map(function(cb) {
                var tr = cb.closest('tr');
                var btn = tr ? tr.querySelector('.btn-input-nilai') : null;
                var detailObj = {};
                if (btn && btn.dataset.nilaiDetail) {
                    try { detailObj = JSON.parse(btn.dataset.nilaiDetail) || {}; } catch (e) {}
                }
                var nimEl = tr ? tr.querySelector('.dosen-cell-title small') : null;
                var nimText = nimEl ? nimEl.textContent.split('-')[0].trim() : '';
                return {
                    regId: cb.value,
                    name: btn ? (btn.dataset.studentName || '-') : '-',
                    nim: nimText,
                    detail: detailObj,
                    row: tr
                };
            });
    }

    function updateBulkNilaiSelectionState() {
        var all = getAllBulkNilaiCheckboxes();
        var checked = all.filter(function(cb) { return cb.checked; });
        var countEl = document.getElementById('bulkNilaiCount');
        var btnOpen = document.getElementById('btnOpenBulkNilai');
        var btnClear = document.getElementById('btnClearBulkNilai');
        var selectAll = document.getElementById('bulkNilaiSelectAll');

        if (countEl) countEl.textContent = String(checked.length);
        if (btnOpen) btnOpen.disabled = checked.length === 0;
        if (btnClear) btnClear.disabled = checked.length === 0;
        if (selectAll) {
            selectAll.checked = all.length > 0 && checked.length === all.length;
            selectAll.indeterminate = checked.length > 0 && checked.length < all.length;
        }
    }

    function toggleAllBulkNilai(checked) {
        getAllBulkNilaiCheckboxes().forEach(function(cb) {
            cb.checked = !!checked;
        });
        updateBulkNilaiSelectionState();
    }

    function clearBulkNilaiSelection() {
        toggleAllBulkNilai(false);
    }

    function getBulkSelectedGradeKeys() {
        var catEl = document.getElementById('bulkNilaiCategory');
        var matEl = document.getElementById('bulkNilaiMateri');
        if (!catEl || !matEl) return [];
        var cat = catEl.value;
        var mat = matEl.value;
        var items = nilaiMateriMap[cat] || {};
        if (mat === '__ALL__') {
            return Object.keys(items);
        }
        return items[mat] ? [mat] : [];
    }

    function onBulkCategoryChange() {
        var catEl = document.getElementById('bulkNilaiCategory');
        var matEl = document.getElementById('bulkNilaiMateri');
        if (!catEl || !matEl) return;
        var items = nilaiMateriMap[catEl.value] || {};
        var keys = Object.keys(items);
        matEl.innerHTML = '';
        if (keys.length > 1) {
            var optAll = document.createElement('option');
            optAll.value = '__ALL__';
            optAll.textContent = 'Semua Komponen (' + keys.length + ' materi)';
            matEl.appendChild(optAll);
        }
        keys.forEach(function(k) {
            var opt = document.createElement('option');
            opt.value = k;
            opt.textContent = items[k];
            matEl.appendChild(opt);
        });
        renderBulkStudentRows();
    }

    function renderBulkStudentRows() {
        var listEl = document.getElementById('bulkStudentList');
        if (!listEl) return;
        var selected = getSelectedBulkStudents();
        var keys = getBulkSelectedGradeKeys();
        var rightCount = document.getElementById('bulkRightCount');
        var modalCount = document.getElementById('bulkModalSelectedCount');
        if (rightCount) rightCount.textContent = String(selected.length);
        if (modalCount) modalCount.textContent = String(selected.length);

        listEl.innerHTML = '';
        selected.forEach(function(st, idx) {
            var card = document.createElement('div');
            card.className = 'bulk-student-item';
            card.dataset.regId = st.regId;

            var top = document.createElement('div');
            top.className = 'bulk-student-top';

            var info = document.createElement('div');
            var nameStrong = document.createElement('strong');
            nameStrong.textContent = (idx + 1) + '. ' + st.name;
            var subSmall = document.createElement('small');
            subSmall.style.cssText = 'display:block; color:#64748b;';

            var existingVals = keys.map(function(k) {
                return st.detail[k] !== undefined && st.detail[k] !== '' ? st.detail[k] : '-';
            });
            subSmall.textContent = (st.nim ? st.nim + ' · ' : '') + 'Saat ini: ' + existingVals.join(', ');
            info.appendChild(nameStrong);
            info.appendChild(subSmall);

            var inputWrap = document.createElement('div');
            inputWrap.style.cssText = 'display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
            var inp = document.createElement('input');
            inp.type = 'number';
            inp.min = '0';
            inp.max = '100';
            inp.step = '0.5';
            inp.placeholder = '0-100';
            inp.className = 'form-control bulk-student-score-input';
            inp.dataset.regId = st.regId;
            inp.style.cssText = 'width:92px; font-weight:700; text-align:center;';
            if (keys.length === 1 && st.detail[keys[0]] !== undefined && st.detail[keys[0]] !== '') {
                inp.value = st.detail[keys[0]];
            }
            var rowStatus = document.createElement('span');
            rowStatus.className = 'bulk-student-save-status';
            rowStatus.setAttribute('role', 'status');
            rowStatus.dataset.regId = st.regId;

            inp.addEventListener('input', function() { scheduleAutoSaveBulkSingle(inp); });
            inp.addEventListener('change', function() { autoSaveBulkSingle(inp); });
            inp.addEventListener('blur', function() { autoSaveBulkSingle(inp); });

            inputWrap.appendChild(inp);
            inputWrap.appendChild(rowStatus);

            top.appendChild(info);
            top.appendChild(inputWrap);

            var quickRow = document.createElement('div');
            quickRow.className = 'bulk-quick-row';
            [75, 80, 85, 90, 95].forEach(function(qv) {
                var qBtn = document.createElement('button');
                qBtn.type = 'button';
                qBtn.className = 'bulk-quick-btn';
                qBtn.textContent = String(qv);
                qBtn.onclick = function() {
                    inp.value = String(qv);
                    autoSaveBulkSingle(inp);
                };
                quickRow.appendChild(qBtn);
            });

            card.appendChild(top);
            card.appendChild(quickRow);
            listEl.appendChild(card);
        });
    }

    var bulkSaveQueue = Promise.resolve();
    var bulkSingleTimers = {};
    var bulkNoteTimer = null;
    var bulkStatusVersions = {};
    var bulkVersionCounter = 0;

    function setBulkStatusEl(el, text, state, versionKey, attendance) {
        if (!el) return;
        if (versionKey && el.dataset.version !== versionKey) return;
        el.dataset.state = state;
        el.textContent = text;
        if (attendance && attendance.message) {
            var res = document.createElement('span');
            res.className = 'nilai-attendance-result';
            res.dataset.state = attendance.saved ? 'saved' : 'error';
            res.style.cssText = 'display:block; margin-top:2px; font-size:11px; white-space:normal;';
            res.textContent = (attendance.saved ? '✓ ' : '✗ ') + attendance.message;
            el.append(res);
        }
    }

    function openBulkNilaiModal() {
        var selected = getSelectedBulkStudents();
        if (selected.length === 0) return;
        var fb = document.getElementById('bulkNilaiFeedback');
        if (fb) { fb.textContent = 'Perubahan nilai otomatis tersimpan.'; fb.style.color = '#334155'; }
        var sameStatus = document.getElementById('bulkSameSaveStatus');
        if (sameStatus) { sameStatus.textContent = ''; delete sameStatus.dataset.state; }
        var sameInp = document.getElementById('bulkSameScoreInput');
        if (sameInp) sameInp.value = '';
        var noteInp = document.getElementById('bulkNilaiNote');
        if (noteInp) noteInp.value = '';
        onBulkCategoryChange();
        var modal = document.getElementById('bulkNilaiModal');
        if (modal) {
            modal.style.display = 'block';
            modal.scrollTop = 0;
        }
    }

    function closeBulkNilaiModal() {
        Object.keys(bulkSingleTimers).forEach(function(k) {
            clearTimeout(bulkSingleTimers[k]);
            delete bulkSingleTimers[k];
        });
        if (bulkNoteTimer) {
            clearTimeout(bulkNoteTimer);
            bulkNoteTimer = null;
        }
        bulkSaveQueue.finally(function() {
            var modal = document.getElementById('bulkNilaiModal');
            if (modal) modal.style.display = 'none';
        });
    }

    function applyBulkSameScore() {
        var sameInp = document.getElementById('bulkSameScoreInput');
        if (!sameInp) return;
        var raw = sameInp.value.trim();
        if (raw === '' || isNaN(Number(raw))) {
            sameInp.focus();
            return;
        }
        var clamped = Math.max(0, Math.min(100, Number(raw)));
        sameInp.value = String(clamped);
        var inputs = Array.from(document.querySelectorAll('#bulkStudentList .bulk-student-score-input'));
        inputs.forEach(function(inp) {
            inp.value = String(clamped);
        });
        autoSaveBulkInputs(inputs, document.getElementById('bulkSameSaveStatus'));
    }

    function applyBulkQuickScore(val) {
        var sameInp = document.getElementById('bulkSameScoreInput');
        if (sameInp) sameInp.value = String(val);
        applyBulkSameScore();
    }

    function clearAllBulkInputs() {
        document.querySelectorAll('#bulkStudentList .bulk-student-score-input').forEach(function(inp) {
            inp.value = '';
        });
        document.querySelectorAll('#bulkStudentList .bulk-student-save-status').forEach(function(st) {
            st.textContent = '';
            delete st.dataset.state;
        });
        var sameStatus = document.getElementById('bulkSameSaveStatus');
        if (sameStatus) { sameStatus.textContent = ''; delete sameStatus.dataset.state; }
    }

    function scheduleAutoSaveBulkSingle(inp) {
        var regId = inp.dataset.regId;
        if (!regId) return;
        var stEl = inp.closest('.bulk-student-item')?.querySelector('.bulk-student-save-status');
        var ver = String(++bulkVersionCounter);
        if (stEl) {
            stEl.dataset.version = ver;
            setBulkStatusEl(stEl, 'Menunggu…', 'saving', ver);
        }
        if (bulkSingleTimers[regId]) clearTimeout(bulkSingleTimers[regId]);
        bulkSingleTimers[regId] = setTimeout(function() {
            delete bulkSingleTimers[regId];
            autoSaveBulkSingle(inp);
        }, 550);
    }

    function autoSaveBulkSingle(inp) {
        var regId = inp.dataset.regId;
        if (regId && bulkSingleTimers[regId]) {
            clearTimeout(bulkSingleTimers[regId]);
            delete bulkSingleTimers[regId];
        }
        var raw = inp.value.trim();
        if (raw === '' || isNaN(Number(raw))) return;
        autoSaveBulkInputs([inp], null);
    }

    function scheduleAutoSaveBulkNote() {
        if (bulkNoteTimer) clearTimeout(bulkNoteTimer);
        bulkNoteTimer = setTimeout(function() {
            bulkNoteTimer = null;
            autoSaveBulkAll();
        }, 650);
    }

    function autoSaveBulkAll() {
        var inputs = Array.from(document.querySelectorAll('#bulkStudentList .bulk-student-score-input'));
        autoSaveBulkInputs(inputs, document.getElementById('bulkSameSaveStatus'));
    }

    function autoSaveBulkInputs(inputs, extraStatusEl) {
        var keys = getBulkSelectedGradeKeys();
        if (keys.length === 0) return Promise.resolve(false);

        var itemsPayload = {};
        var statusEntries = [];
        var filledCount = 0;

        inputs.forEach(function(inp) {
            var val = inp.value.trim();
            if (val === '' || isNaN(Number(val))) return;
            var regId = inp.dataset.regId;
            if (!regId) return;
            var clamped = Math.max(0, Math.min(100, Number(val)));
            inp.value = String(clamped);
            itemsPayload[regId] = {};
            keys.forEach(function(k) {
                itemsPayload[regId][k] = String(clamped);
            });
            var stEl = inp.closest('.bulk-student-item')?.querySelector('.bulk-student-save-status');
            if (stEl) {
                var ver = String(++bulkVersionCounter);
                stEl.dataset.version = ver;
                setBulkStatusEl(stEl, '⏳ Menyimpan…', 'saving', ver);
                statusEntries.push({ el: stEl, ver: ver, regId: String(regId) });
            }
            filledCount++;
        });

        if (filledCount === 0) return Promise.resolve(false);

        var extraVer = null;
        if (extraStatusEl) {
            extraVer = String(++bulkVersionCounter);
            extraStatusEl.dataset.version = extraVer;
            setBulkStatusEl(extraStatusEl, '⏳ Menyimpan…', 'saving', extraVer);
        }

        var fb = document.getElementById('bulkNilaiFeedback');
        if (fb) { fb.textContent = '⏳ Menyimpan otomatis…'; fb.style.color = '#334155'; }

        var form = document.getElementById('formNilaiRinci');
        var csrf = form ? form.querySelector('input[name="csrf_token"]').value : '';
        var noteVal = (document.getElementById('bulkNilaiNote')?.value || '').trim();

        var formData = new FormData();
        formData.append('csrf_token', csrf);
        formData.append('action', 'save_nilai_bulk');
        formData.append('ajax', '1');
        formData.append('items', JSON.stringify(itemsPayload));
        if (noteVal !== '') {
            formData.append('bulk_note', noteVal);
        }

        var job = bulkSaveQueue.then(async function() {
            try {
                var response = await fetch(window.location.href, { method: 'POST', body: formData, credentials: 'same-origin' });
                var data = await response.json();
                if (!response.ok || !data || !data.success) {
                    var errMsg = data && data.message ? data.message : 'Gagal menyimpan.';
                    statusEntries.forEach(function(item) { setBulkStatusEl(item.el, '⚠ ' + errMsg, 'error', item.ver); });
                    if (extraStatusEl) setBulkStatusEl(extraStatusEl, '⚠ ' + errMsg, 'error', extraVer);
                    if (fb) { fb.textContent = '⚠ ' + errMsg; fb.style.color = '#b91c1c'; }
                    return false;
                }

                var updatedMap = {};
                (data.updated || []).forEach(function(item) {
                    updatedMap[String(item.reg_id)] = item;
                    var row = document.querySelector('tr[data-reg-id="' + item.reg_id + '"]');
                    if (!row) return;
                    if (item.averages) {
                        Object.keys(item.averages).forEach(function(col) {
                            var cell = row.querySelector('[data-score-col="' + col + '"]');
                            if (!cell) return;
                            var sc = item.averages[col];
                            cell.textContent = sc;
                            var td = cell.closest('td[data-order]');
                            if (td) {
                                td.dataset.order = sc === '-' ? '' : sc;
                                td.dataset.search = sc;
                            }
                        });
                    }
                    var btn = row.querySelector('.btn-input-nilai');
                    if (btn && item.detail !== undefined) {
                        btn.setAttribute('data-nilai-detail', JSON.stringify(item.detail));
                    }
                    if (item.detail !== undefined) {
                        updateRowCategoryNotes(row, item.detail);
                    }
                    var table = row.closest('table');
                    if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable(table)) {
                        jQuery(table).DataTable().row(row).invalidate('dom');
                    }
                });

                var firstAttendance = null;
                statusEntries.forEach(function(item) {
                    var att = updatedMap[item.regId] ? updatedMap[item.regId].attendance : null;
                    if (!firstAttendance && att) firstAttendance = att;
                    setBulkStatusEl(item.el, '✓ Berhasil disimpan', 'saved', item.ver, att);
                });
                if (extraStatusEl) setBulkStatusEl(extraStatusEl, '✓ Berhasil disimpan', 'saved', extraVer, firstAttendance);
                if (fb) { fb.textContent = '✓ Berhasil disimpan (' + filledCount + ' mahasiswa)'; fb.style.color = '#15803d'; }
                return true;
            } catch (err) {
                statusEntries.forEach(function(item) { setBulkStatusEl(item.el, '⚠ Gagal koneksi', 'error', item.ver); });
                if (extraStatusEl) setBulkStatusEl(extraStatusEl, '⚠ Gagal koneksi', 'error', extraVer);
                if (fb) { fb.textContent = '⚠ Gagal terhubung ke server. Periksa koneksi.'; fb.style.color = '#b91c1c'; }
                return false;
            }
        });

        bulkSaveQueue = job;
        return job;
    }
    </script>

<?php elseif ($activeTab === 'absensi'): ?>
    <!-- TAB ABSENSI: PERTEMUAN SELECTOR (MODERN HORIZONTAL SCROLL) -->
    <div style="margin-bottom: 20px;">
        <div style="font-weight: 700; font-size: 13px; color: #475569; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.04em;">
            Pilih Pertemuan Tutorial
        </div>
        <div class="pertemuan-nav-scroll">
            <?php
            $max_pertemuan = 8;
            for ($i = 1; $i <= $max_pertemuan; $i++):
                $isFilled = false;
                foreach ($meetings as $m) {
                    if ((int)$m['pertemuan_ke'] === $i) {
                        $isFilled = true;
                        break;
                    }
                }
                $pillClass = $i === $pertemuanSelected ? 'active' : ($isFilled ? 'completed' : '');
            ?>
                <a href="?id=<?= $class_id ?>&tab=absensi&pertemuan=<?= $i ?>" class="pertemuan-pill-tab <?= $pillClass ?>">
                    <span>Pertemuan <?= $i ?></span>
                    <?php if ($i === $pertemuanSelected): ?>
                        <span style="font-size: 10px; background: rgba(255,255,255,0.25); padding: 1px 6px; border-radius: 9999px;">Aktif</span>
                    <?php elseif ($isFilled): ?>
                        <span style="font-size: 11px;">✓</span>
                    <?php endif; ?>
                </a>
            <?php endfor; ?>
        </div>
    </div>

    <!-- TAB ABSENSI: QR CODE CARD & PRESENTATION MODE -->
    <div class="card" style="margin-bottom: 24px; border: 1px solid #bfdbfe; background: linear-gradient(180deg, #f0fdf4 0%, #ffffff 100%);">
        <div class="card-header" style="background: #eff6ff; color: #1e40af; border-bottom: 1px solid #bfdbfe; font-weight: 700; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
            <span>📱 QR Code Presensi Mahasiswa</span>
            <span style="font-size: 12px; font-weight: 600; background: #dbeafe; color: #1e40af; padding: 2px 8px; border-radius: 9999px;">Pertemuan Ke-<?= $pertemuanSelected ?></span>
        </div>
        <div class="card-body" style="text-align: center; padding: 24px 20px;">
            <p style="color: #475569; font-size: 14px; max-width: 560px; margin: 0 auto 16px auto;">
                Tampilkan kode QR di proyektor kelas atau tunjukkan layar HP Anda. Mahasiswa melakukan pemindaian melalui menu <b>Absensi Tutorial</b> di akun mereka.
            </p>

            <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap; margin-bottom: 16px;">
                <button type="button" class="btn btn-primary" id="btnGenerateQR" onclick="generateQR(false)" style="font-weight: 600; padding: 9px 20px;">
                    ✨ Tampilkan QR Code (P-<?= $pertemuanSelected ?>)
                </button>
                <button type="button" class="btn btn-outline" id="btnOpenFullscreenQR" onclick="openFullscreenQR()" style="display: none; font-weight: 600; padding: 9px 18px; border-color: #3b82f6; color: #1d4ed8;">
                    🔍 Layar Penuh (Mode Presentasi / HP)
                </button>
            </div>

            <div id="qrContainer" style="display: none; margin-top: 20px;">
                <div id="qrcode" style="display: inline-block; padding: 16px; background: white; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); border: 1px solid #e2e8f0;"></div>
                <div style="margin-top: 14px;">
                    <div style="font-weight: 700; color: #10b981; font-size: 16px; margin-bottom: 4px;" id="qrStatus">● QR Code Aktif</div>
                    <div style="font-size: 13px; color: #64748b; margin-bottom: 12px;">Berlaku hingga: <strong id="qrExpiry" style="color: #0f172a;"></strong></div>
                    <button type="button" class="btn btn-sm btn-outline" onclick="generateQR(true)" style="font-size: 12px;">
                        ↺ Perbarui / Perpanjang Masa Aktif
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- FULLSCREEN MODAL FOR PRESENTATION / HP MODE -->
    <div id="qrFullscreenModal" class="qr-fullscreen-modal" style="display: none;">
        <div style="width: 100%; max-width: 500px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <div style="text-align: left;">
                <div style="font-size: 18px; font-weight: 700; color: #34d399;">Pertemuan Ke-<?= $pertemuanSelected ?> · <?= sanitize($kelas['nama_kelas']) ?></div>
                <div style="font-size: 13px; color: #cbd5e1;">Pindai via Menu Absensi Tutorial Mahasiswa</div>
            </div>
            <button type="button" onclick="closeFullscreenQR()" aria-label="Tutup Layar Penuh" style="background: rgba(255,255,255,0.15); border: none; color: #ffffff; font-size: 20px; width: 42px; height: 42px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center;">
                ✕
            </button>
        </div>

        <div class="qr-fullscreen-box">
            <div id="fullscreenQrcode" style="display: flex; justify-content: center;"></div>
        </div>

        <div style="margin-top: 8px; text-align: center;">
            <div style="font-size: 14px; color: #e2e8f0; margin-bottom: 4px;">Arahkan kamera ke layar ini</div>
            <div style="font-size: 13px; color: #94a3b8;">Berlaku hingga: <strong id="fullscreenQrExpiry" style="color: #fde047;"></strong></div>
        </div>

        <div style="margin-top: 24px;">
            <button type="button" class="btn btn-outline" onclick="closeFullscreenQR()" style="color: #ffffff; border-color: rgba(255,255,255,0.4); padding: 8px 24px; border-radius: 9999px; font-weight: 600;">
                Tutup Mode Layar Penuh (ESC)
            </button>
        </div>
    </div>

    <!-- FORM INPUT ABSENSI MAHASISWA -->
    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
            <span style="font-weight: 700;">📅 Form Presensi Manual - Pertemuan Ke-<?= $pertemuanSelected ?></span>
            <span style="font-size: 13px; color: #64748b; font-weight: 500;">Total: <?= count($students) ?> Mahasiswa</span>
        </div>
        <div class="card-body" style="padding: 20px;">
            <?php if (empty($students)): ?>
                <div class="empty-state" style="padding: 40px 20px; text-align: center;">
                    <div style="font-size: 40px; margin-bottom: 8px;">👥</div>
                    <h4 style="color: #1e293b; margin-bottom: 4px;">Belum Ada Mahasiswa</h4>
                    <p style="color: #64748b; font-size: 14px;">Belum ada mahasiswa yang terdaftar di kelas tutorial ini.</p>
                </div>
            <?php else: ?>
                <form method="POST" id="formAttendance">
                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                    <input type="hidden" name="action" value="save_absensi">
                    <input type="hidden" name="pertemuan_ke" value="<?= $pertemuanSelected ?>">

                    <!-- Baris Pengaturan Tanggal & Tombol Batch Aksi Cepat -->
                    <div class="attendance-toolbar" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid #e2e8f0;">
                        <div>
                            <label style="display: block; margin-bottom: 6px; font-weight: 700; font-size: 13px; color: #334155;">
                                Tanggal Pertemuan *
                            </label>
                            <div class="attendance-date-row" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                                <input type="date" name="tanggal" id="inputTanggalAbsensi" value="<?= sanitize($tanggalSelected) ?>" required onchange="autoSaveAbsensiBatch(this)" style="padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px;">
                                <button type="button" class="btn btn-sm btn-outline" onclick="setTodayAbsensi(this)" style="padding: 7px 12px; font-size: 12px; font-weight: 600;">
                                    Hari Ini
                                </button>
                                <span class="attendance-save-status" role="status"></span>
                            </div>
                        </div>

                        <div class="attendance-batch-actions" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <button type="button" class="btn btn-sm" onclick="markAllHadir(this)" style="background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; font-weight: 600; padding: 7px 14px;">
                                ✨ Hadir Semua
                            </button>
                            <button type="button" class="btn btn-sm btn-outline" onclick="resetAllBelum(this)" style="font-weight: 600; padding: 7px 12px; font-size: 12px;">
                                ↺ Reset Belum
                            </button>
                            <span class="attendance-save-status" role="status"></span>
                        </div>
                    </div>

                    <!-- Live Summary Badges -->
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; font-size: 12px; font-weight: 600;">
                        <span style="background: #ecfdf5; color: #065f46; padding: 4px 10px; border-radius: 9999px; border: 1px solid #a7f3d0;">
                            Hadir: <span id="countHadir">0</span>
                        </span>
                        <span style="background: #f0f9ff; color: #075985; padding: 4px 10px; border-radius: 9999px; border: 1px solid #bae6fd;">
                            Izin: <span id="countIzin">0</span>
                        </span>
                        <span style="background: #fffbeb; color: #92400e; padding: 4px 10px; border-radius: 9999px; border: 1px solid #fde68a;">
                            Sakit: <span id="countSakit">0</span>
                        </span>
                        <span style="background: #fef2f2; color: #991b1b; padding: 4px 10px; border-radius: 9999px; border: 1px solid #fecaca;">
                            Alpa: <span id="countAbsen">0</span>
                        </span>
                        <span style="background: #f1f5f9; color: #475569; padding: 4px 10px; border-radius: 9999px; border: 1px solid #cbd5e1;">
                            Belum: <span id="countBelum">0</span>
                        </span>
                    </div>

                    <!-- Desktop Table View (>= 768px) -->
                    <div class="desktop-attendance-table table-responsive dosen-table-wrap">
                        <table class="no-datatable dosen-attendance-table">
                            <thead>
                                <tr>
                                    <th width="40" style="text-align: center;">No</th>
                                    <th width="120">NIM</th>
                                    <th>Nama Mahasiswa</th>
                                    <th style="min-width: 320px;">Status Kehadiran</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; foreach ($students as $s):
                                    $userId = $s['user_id'];
                                    $status = $attendanceData[$userId] ?? 'belum';
                                ?>
                                <tr data-student-row="<?= $userId ?>">
                                    <td align="center" style="color: #64748b;"><?= $no++ ?></td>
                                    <td><span style="font-family: monospace; font-size: 13px; font-weight: 600; color: #334155;"><?= sanitize($s['nim']) ?></span></td>
                                    <td>
                                        <div style="font-weight: 600; color: #0f172a;"><?= adminUserProfileLink($s['nama_lengkap'], $userId) ?></div>
                                        <small style="color: #64748b;"><?= sanitize($s['program_studi']) ?> <?= renderJenisProgramBadge($s['jenis_program'] ?? 'Reguler', true) ?></small>
                                    </td>
                                    <td>
                                        <div class="status-pill-group">
                                            <label class="status-pill-btn <?= $status === 'belum' ? 'active-belum' : '' ?>" style="margin: 0; display: inline-flex; align-items: center; justify-content: center;">
                                                <input type="radio" name="status_hadir[<?= $userId ?>]" value="belum" <?= $status === 'belum' ? 'checked' : '' ?> style="position: absolute; opacity: 0; pointer-events: none;" onchange="syncAttendanceStatus(<?= $userId ?>, 'belum', this)">
                                                Belum
                                            </label>
                                            <label class="status-pill-btn <?= $status === 'hadir' ? 'active-hadir' : '' ?>" style="margin: 0; display: inline-flex; align-items: center; justify-content: center;">
                                                <input type="radio" name="status_hadir[<?= $userId ?>]" value="hadir" <?= $status === 'hadir' ? 'checked' : '' ?> style="position: absolute; opacity: 0; pointer-events: none;" onchange="syncAttendanceStatus(<?= $userId ?>, 'hadir', this)">
                                                ✓ Hadir
                                            </label>
                                            <label class="status-pill-btn <?= $status === 'absen' ? 'active-absen' : '' ?>" style="margin: 0; display: inline-flex; align-items: center; justify-content: center;">
                                                <input type="radio" name="status_hadir[<?= $userId ?>]" value="absen" <?= $status === 'absen' ? 'checked' : '' ?> style="position: absolute; opacity: 0; pointer-events: none;" onchange="syncAttendanceStatus(<?= $userId ?>, 'absen', this)">
                                                ✗ Alpa
                                            </label>
                                            <label class="status-pill-btn <?= $status === 'izin' ? 'active-izin' : '' ?>" style="margin: 0; display: inline-flex; align-items: center; justify-content: center;">
                                                <input type="radio" name="status_hadir[<?= $userId ?>]" value="izin" <?= $status === 'izin' ? 'checked' : '' ?> style="position: absolute; opacity: 0; pointer-events: none;" onchange="syncAttendanceStatus(<?= $userId ?>, 'izin', this)">
                                                ℹ Izin
                                            </label>
                                            <label class="status-pill-btn <?= $status === 'sakit' ? 'active-sakit' : '' ?>" style="margin: 0; display: inline-flex; align-items: center; justify-content: center;">
                                                <input type="radio" name="status_hadir[<?= $userId ?>]" value="sakit" <?= $status === 'sakit' ? 'checked' : '' ?> style="position: absolute; opacity: 0; pointer-events: none;" onchange="syncAttendanceStatus(<?= $userId ?>, 'sakit', this)">
                                                ✚ Sakit
                                            </label>
                                            <span class="attendance-save-status" role="status"></span>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Cards View (< 768px) -->
                    <div class="mobile-attendance-card-list">
                        <?php foreach ($students as $s):
                            $userId = $s['user_id'];
                            $status = $attendanceData[$userId] ?? 'belum';
                            $initial = strtoupper(mb_substr($s['nama_lengkap'], 0, 1, 'UTF-8'));
                        ?>
                        <div class="student-attendance-card" id="student-card-<?= $userId ?>">
                            <div class="student-card-header">
                                <div class="student-avatar-initial"><?= $initial ?></div>
                                <div class="student-card-meta">
                                    <div class="student-card-name"><?= sanitize($s['nama_lengkap']) ?></div>
                                    <div class="student-card-sub">
                                        <span style="font-family: monospace; font-weight: 600;"><?= sanitize($s['nim']) ?></span>
                                        <span>•</span>
                                        <span><?= sanitize($s['program_studi']) ?></span>
                                        <?= renderJenisProgramBadge($s['jenis_program'] ?? 'Reguler', true) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="status-pill-group">
                                <button type="button" class="status-pill-btn btn-mob-belum <?= $status === 'belum' ? 'active-belum' : '' ?>" onclick="syncAttendanceStatus(<?= $userId ?>, 'belum', this)">Belum</button>
                                <button type="button" class="status-pill-btn btn-mob-hadir <?= $status === 'hadir' ? 'active-hadir' : '' ?>" onclick="syncAttendanceStatus(<?= $userId ?>, 'hadir', this)">✓ Hadir</button>
                                <button type="button" class="status-pill-btn btn-mob-absen <?= $status === 'absen' ? 'active-absen' : '' ?>" onclick="syncAttendanceStatus(<?= $userId ?>, 'absen', this)">✗ Alpa</button>
                                <button type="button" class="status-pill-btn btn-mob-izin <?= $status === 'izin' ? 'active-izin' : '' ?>" onclick="syncAttendanceStatus(<?= $userId ?>, 'izin', this)">ℹ Izin</button>
                                <button type="button" class="status-pill-btn btn-mob-sakit <?= $status === 'sakit' ? 'active-sakit' : '' ?>" onclick="syncAttendanceStatus(<?= $userId ?>, 'sakit', this)">✚ Sakit</button>
                                <span class="attendance-save-status" role="status"></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Floating Sticky Bottom Bar (Mobile & Desktop) -->
                    <div class="floating-attendance-bar">
                        <div class="floating-stats-text">
                            Presensi (P-<?= $pertemuanSelected ?>): <strong id="floatingHadirCount">0</strong> dari <?= count($students) ?> Hadir
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($activeTab === 'rekap_absensi'): ?>
    <!-- TAB REKAP KEHADIRAN (DOSEN & MAHASISWA) -->
    <style>
    @media print {
        .no-print, .topbar, .sidebar, .sidebar-overlay, .btn, .tabs, .user-menu-container, footer, .app-logo, .sidebar-header {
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
            padding: 6px 4px !important;
            border: 1px solid #cbd5e1 !important;
        }
    }
    .print-only {
        display: none;
    }
    .rekap-badge-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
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

    <!-- KOP RESMI KHUSUS CETAK -->
    <div class="print-only" style="margin-bottom: 24px; text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px;">
        <h2 style="margin: 0; font-size: 18px; text-transform: uppercase; color: #0f172a; font-weight: 800;">LEMBAGA PENGEMBANGAN PENDIDIKAN AGAMA ISLAM (LPPAI)</h2>
        <h3 style="margin: 4px 0 0 0; font-size: 14px; font-weight: 700; color: #334155;">REKAPITULASI KEHADIRAN MAHASISWA & KEHADIRAN MENGAJAR DOSEN</h3>
        <div style="font-size: 12px; margin-top: 8px; color: #475569; display: flex; justify-content: center; gap: 16px; flex-wrap: wrap;">
            <span><strong>Kelas:</strong> <?= sanitize($kelas['nama_kelas']) ?></span>
            <span><strong>Dosen Pengampu:</strong> <?= sanitize($kelas['dosen_pengampu']) ?></span>
            <span><strong>Jadwal:</strong> <?= sanitize($kelas['hari']) ?>, <?= sanitize($kelas['jam']) ?> (Ruang: <?= sanitize($kelas['ruangan']) ?>)</span>
            <span><strong>Semester:</strong> <?= sanitize($kelas['semester']) ?> (<?= sanitize($kelas['gelombang']) ?>)</span>
        </div>
    </div>

    <!-- CARD 1: KEHADIRAN MENGAJAR DOSEN -->
    <div class="card" style="margin-bottom: 24px; border-top: 4px solid #10b981;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; background: #f8fafc;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 18px;">👨‍🏫</span>
                <span style="font-weight: 700; color: #0f172a;">Status Kehadiran Mengajar Dosen</span>
            </div>
            <div>
                <?php if ($dosenMeetingsHeld >= 8): ?>
                    <span class="badge" style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:700;padding:5px 12px;border-radius:9999px;">✓ Tuntas (8/8 Pertemuan)</span>
                <?php elseif ($dosenMeetingsHeld > 0): ?>
                    <span class="badge" style="background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;font-weight:700;padding:5px 12px;border-radius:9999px;">● Sedang Berjalan (<?= $dosenMeetingsHeld ?>/8 Pertemuan)</span>
                <?php else: ?>
                    <span class="badge" style="background:#f1f5f9;color:#64748b;border:1px solid #cbd5e1;font-weight:700;padding:5px 12px;border-radius:9999px;">○ Belum Dimulai (0/8)</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body">
            <!-- Progress Bar -->
            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #334155;">
                    <span>Progres Perkuliahan Tutorial: <strong><?= $dosenMeetingsHeld ?> dari 8 Pertemuan</strong></span>
                    <span><strong><?= $dosenProgressPct ?>%</strong></span>
                </div>
                <div style="background: #e2e8f0; border-radius: 9999px; height: 10px; overflow: hidden;">
                    <div style="background: linear-gradient(90deg, #10b981, #059669); width: <?= $dosenProgressPct ?>%; height: 100%; border-radius: 9999px; transition: width 0.3s ease;"></div>
                </div>
            </div>

            <!-- Mini Grid 8 Pertemuan -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                <?php for ($p = 1; $p <= 8; $p++):
                    $det = $meetingProgressDetails[$p];
                    $isHeld = $det['is_held'];
                    $tglFormatted = $det['tanggal'] ? date('d/m/Y', strtotime($det['tanggal'])) : '-';
                ?>
                    <div style="padding: 12px 10px; border-radius: 10px; border: 1px solid <?= $isHeld ? '#86efac' : '#e2e8f0' ?>; background: <?= $isHeld ? '#f0fdf4' : '#f8fafc' ?>; text-align: center;">
                        <div style="font-size: 11px; font-weight: 700; color: <?= $isHeld ? '#166534' : '#64748b' ?>; text-transform: uppercase;">Pertemuan <?= $p ?></div>
                        <div style="font-size: 18px; font-weight: 800; margin: 4px 0; color: <?= $isHeld ? '#047857' : '#94a3b8' ?>;">
                            <?= $isHeld ? '✓' : '—' ?>
                        </div>
                        <div style="font-size: 11px; font-weight: 600; color: #475569;"><?= $tglFormatted ?></div>
                        <div style="font-size: 11px; color: <?= $isHeld ? '#065f46' : '#94a3b8' ?>; margin-top: 2px;">
                            <?= $isHeld ? ($det['hadir'] . ' Hadir') : 'Belum Ada' ?>
                        </div>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    <!-- CARD 2: MATRIKS REKAPITULASI KEHADIRAN MAHASISWA -->
    <div class="card" style="margin-bottom: 24px;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 18px;">📋</span>
                <span style="font-weight: 700; color: #0f172a;">Matriks Rekapitulasi Presensi Mahasiswa</span>
            </div>
            <div class="no-print" style="display: flex; gap: 8px; align-items: center;">
                <button type="button" class="btn btn-sm btn-outline" onclick="window.print()" style="font-weight: 600; display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px;">
                    🖨️ Cetak Rekapitulasi
                </button>
            </div>
        </div>
        <div class="card-body">
            <!-- Stat KPI Grid -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px;">
                <div style="padding: 14px; border-radius: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
                    <div style="font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase;">Total Mahasiswa</div>
                    <div style="font-size: 24px; font-weight: 800; color: #0f172a; margin-top: 4px;"><?= count($students) ?> <span style="font-size: 13px; font-weight: 500; color: #64748b;">Orang</span></div>
                </div>
                <div style="padding: 14px; border-radius: 12px; background: #eff6ff; border: 1px solid #bfdbfe;">
                    <div style="font-size: 12px; color: #1e40af; font-weight: 600; text-transform: uppercase;">Rata-rata Kehadiran</div>
                    <div style="font-size: 24px; font-weight: 800; color: #1d4ed8; margin-top: 4px;"><?= $avgStudentPct ?>%</div>
                </div>
                <div style="padding: 14px; border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0;">
                    <div style="font-size: 12px; color: #065f46; font-weight: 600; text-transform: uppercase;">Memenuhi Syarat (≥ 75%)</div>
                    <div style="font-size: 24px; font-weight: 800; color: #047857; margin-top: 4px;"><?= $eligibleCount ?> <span style="font-size: 13px; font-weight: 500; color: #065f46;">Mahasiswa</span></div>
                </div>
                <div style="padding: 14px; border-radius: 12px; background: #fff1f2; border: 1px solid #fecdd3;">
                    <div style="font-size: 12px; color: #9f1239; font-weight: 600; text-transform: uppercase;">Perlu Perhatian (&lt; 75%)</div>
                    <div style="font-size: 24px; font-weight: 800; color: #be123c; margin-top: 4px;"><?= $warningCount ?> <span style="font-size: 13px; font-weight: 500; color: #9f1239;">Mahasiswa</span></div>
                </div>
            </div>

            <!-- Toolbar & Legend (No Print) -->
            <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; padding: 12px 14px; background: #f8fafc; border-radius: 10px; border: 1px solid #e2e8f0;">
                <div style="flex: 1; min-width: 220px; max-width: 360px;">
                    <input type="text" id="rekapSearchInput" placeholder="🔍 Cari nama atau NIM mahasiswa..." style="width: 100%; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px;" onkeyup="filterRekapTable()">
                </div>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12px;">
                    <span style="font-weight: 700; color: #475569;">Keterangan:</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px;"><span class="rekap-badge-status rekap-badge-hadir" style="width:20px;height:20px;font-size:10px;">H</span> Hadir</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px;"><span class="rekap-badge-status rekap-badge-izin" style="width:20px;height:20px;font-size:10px;">I</span> Izin</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px;"><span class="rekap-badge-status rekap-badge-sakit" style="width:20px;height:20px;font-size:10px;">S</span> Sakit</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px;"><span class="rekap-badge-status rekap-badge-absen" style="width:20px;height:20px;font-size:10px;">A</span> Alpa</span>
                    <span style="display: inline-flex; align-items: center; gap: 4px;"><span class="rekap-badge-status rekap-badge-belum" style="width:20px;height:20px;font-size:10px;">-</span> Belum</span>
                </div>
            </div>

            <?php if (empty($students)): ?>
                <div class="empty-state" style="padding:40px 20px; text-align:center;">
                    <p style="color:#64748b;">Belum ada mahasiswa yang terdaftar di kelas tutorial ini.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive dosen-table-wrap dosen-rekap-wrap">
                    <table id="rekapAttendanceTable" class="no-datatable dosen-rekap-table">
                        <thead>
                            <tr style="background: #f1f5f9;">
                                <th width="35" style="text-align: center;">No</th>
                                <th width="110">NIM</th>
                                <th class="dosen-sticky-name">Nama Mahasiswa</th>
                                <th width="35" style="text-align: center;">P1</th>
                                <th width="35" style="text-align: center;">P2</th>
                                <th width="35" style="text-align: center;">P3</th>
                                <th width="35" style="text-align: center;">P4</th>
                                <th width="35" style="text-align: center;">P5</th>
                                <th width="35" style="text-align: center;">P6</th>
                                <th width="35" style="text-align: center;">P7</th>
                                <th width="35" style="text-align: center;">P8</th>
                                <th width="45" style="text-align: center; color: #166534;" title="Total Hadir">H</th>
                                <th width="45" style="text-align: center; color: #0369a1;" title="Total Izin">I</th>
                                <th width="45" style="text-align: center; color: #92400e;" title="Total Sakit">S</th>
                                <th width="45" style="text-align: center; color: #991b1b;" title="Total Alpa">A</th>
                                <th width="65" style="text-align: center;">% Hadir</th>
                                <th width="130" style="text-align: center;">Status Kelayakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; foreach ($students as $st):
                                $uid = (int)$st['user_id'];
                                $sum = $studentSummaries[$uid];
                            ?>
                            <tr class="rekap-student-row" data-name="<?= htmlspecialchars(strtolower($st['nama_lengkap'])) ?>" data-nim="<?= htmlspecialchars(strtolower($st['nim'])) ?>">
                                <td align="center" style="color: #64748b;"><?= $no++ ?></td>
                                <td><span style="font-family: monospace; font-size: 13px; font-weight: 600; color: #334155;"><?= sanitize($st['nim']) ?></span></td>
                                <td class="dosen-sticky-name">
                                    <strong><?= adminUserProfileLink($st['nama_lengkap'], $uid) ?></strong><br>
                                    <small style="color: #64748b;"><?= sanitize($st['program_studi']) ?> <?= renderJenisProgramBadge($st['jenis_program'] ?? 'Reguler', true) ?></small>
                                </td>
                                <?php for ($p = 1; $p <= 8; $p++):
                                    $stVal = $matrixAbsensi[$uid][$p] ?? 'belum';
                                    $badgeClass = 'rekap-badge-belum';
                                    $label = '-';
                                    if ($stVal === 'hadir') { $badgeClass = 'rekap-badge-hadir'; $label = 'H'; }
                                    elseif ($stVal === 'izin') { $badgeClass = 'rekap-badge-izin'; $label = 'I'; }
                                    elseif ($stVal === 'sakit') { $badgeClass = 'rekap-badge-sakit'; $label = 'S'; }
                                    elseif ($stVal === 'absen') { $badgeClass = 'rekap-badge-absen'; $label = 'A'; }
                                ?>
                                    <td align="center">
                                        <span class="rekap-badge-status <?= $badgeClass ?>" title="Pertemuan <?= $p ?>: <?= strtoupper($stVal) ?>">
                                            <?= $label ?>
                                        </span>
                                    </td>
                                <?php endfor; ?>
                                <td align="center"><strong style="color: #166534;"><?= $sum['hadir'] ?></strong></td>
                                <td align="center" style="color: #0369a1;"><?= $sum['izin'] ?></td>
                                <td align="center" style="color: #92400e;"><?= $sum['sakit'] ?></td>
                                <td align="center" style="color: #991b1b;"><?= $sum['absen'] ?></td>
                                <td align="center">
                                    <strong style="color: <?= $sum['is_eligible'] ? '#059669' : '#e11d48' ?>; font-size: 13px;">
                                        <?= $sum['persen'] ?>%
                                    </strong>
                                </td>
                                <td align="center">
                                    <?php if ($sum['is_eligible']): ?>
                                        <span class="badge" style="background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;font-weight:700;font-size:11px;">
                                            ✓ Memenuhi
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background:#fff1f2;color:#be123c;border:1px solid #fecdd3;font-weight:700;font-size:11px;">
                                            ⚠ Perlu Perhatian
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

    <!-- TANDA TANGAN KHUSUS CETAK -->
    <div class="print-only" style="margin-top: 36px; page-break-inside: avoid;">
        <div style="display: flex; justify-content: space-between; font-size: 12px;">
            <div style="text-align: center; width: 220px;">
                <p>Mengetahui,<br>Koordinator Tutorial LPPAI</p>
                <br><br><br><br>
                <p><strong>( _______________________ )</strong></p>
            </div>
            <div style="text-align: center; width: 220px;">
                <p><?= date('d F Y') ?><br>Dosen Pengampu Tutorial</p>
                <br><br><br><br>
                <p><strong><?= sanitize($kelas['dosen_pengampu']) ?></strong></p>
            </div>
        </div>
    </div>

    <script>
    function filterRekapTable() {
        var input = document.getElementById('rekapSearchInput');
        var filter = input.value.toLowerCase().trim();
        var rows = document.querySelectorAll('.rekap-student-row');
        rows.forEach(function(r) {
            var name = r.getAttribute('data-name') || '';
            var nim = r.getAttribute('data-nim') || '';
            if (name.indexOf(filter) > -1 || nim.indexOf(filter) > -1) {
                r.style.display = '';
            } else {
                r.style.display = 'none';
            }
        });
    }
    </script>
<?php elseif ($activeTab === 'face_review'): ?>
    <!-- TAB FACE REVIEW -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h3 style="margin:0; font-size:16px;">🪪 Face Review — Verifikasi Foto Acuan Mahasiswa</h3>
                <p style="margin:4px 0 0; font-size:12.5px; color:#64748b;">
                    Periksa apakah foto acuan adalah wajah asli pemilik akun. Jika foto tidak sesuai/bukan wajah asli, klik <strong>Reset</strong> agar mahasiswa wajib mengunggah foto baru.
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    ✅ Ada Foto: <?= $faceStats['has_photo'] ?>
                </span>
                <span style="background:#fef3c7; color:#92400e; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    🔄 Direset: <?= $faceStats['waiting_reset'] ?>
                </span>
                <span style="background:#f1f5f9; color:#475569; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    ⚪ Belum Ada: <?= $faceStats['empty'] ?>
                </span>
            </div>
        </div>
        <div class="card-body">
            <div style="margin-bottom:14px; max-width:340px;">
                <input type="text" id="faceReviewSearchInput" class="form-control" placeholder="🔍 Cari NIM atau Nama Mahasiswa..." oninput="filterFaceReviewTable()">
            </div>

            <div class="table-responsive dosen-table-wrap">
                <table class="dosen-stack-table dosen-face-table no-datatable" style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f8fafc; border-bottom:2px solid #e2e8f0; text-align:left;">
                            <th style="padding:12px 10px; width:50px; text-align:center;">No</th>
                            <th style="padding:12px 10px; width:140px;">NIM</th>
                            <th style="padding:12px 10px;">Nama Mahasiswa</th>
                            <th style="padding:12px 10px; width:180px; text-align:center;">Foto Acuan</th>
                            <th style="padding:12px 10px; width:160px; text-align:center;">Reset</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($faceReviewRows)): ?>
                            <tr>
                                <td colspan="5" style="text-align:center; padding:24px; color:#64748b;">Belum ada mahasiswa terdaftar di kelas ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($faceReviewRows as $idx => $fr): ?>
                                <tr class="face-review-row"
                                    data-name="<?= htmlspecialchars(strtolower($fr['nama_lengkap']), ENT_QUOTES) ?>"
                                    data-nim="<?= htmlspecialchars(strtolower($fr['nim']), ENT_QUOTES) ?>"
                                    style="border-bottom:1px solid #e2e8f0;">
                                    <td data-label="No" class="dosen-td-center" style="color:#64748b; font-weight:600;"><?= $idx + 1 ?></td>
                                    <td data-label="NIM" style="font-family:monospace; font-weight:700; color:#0f172a;"><?= sanitize($fr['nim']) ?></td>
                                    <td data-label="Nama Mahasiswa">
                                        <div style="font-weight:700; color:#1e293b;"><?= sanitize($fr['nama_lengkap']) ?></div>
                                        <?php if ($fr['program_studi'] !== ''): ?>
                                            <div style="font-size:12px; color:#64748b;"><?= sanitize($fr['program_studi']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Foto Acuan" class="dosen-td-center">
                                        <?php if ($fr['ref_photo'] !== ''): ?>
                                            <?php $photoUrl = BASE_URL . '/' . ltrim($fr['ref_photo'], '/'); ?>
                                            <div>
                                                <img src="<?= htmlspecialchars($photoUrl) ?>"
                                                     alt="Foto acuan <?= sanitize($fr['nama_lengkap']) ?>"
                                                     onclick="openFacePreviewModal(<?= htmlspecialchars(json_encode($photoUrl), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($fr['nama_lengkap'] . ' (' . $fr['nim'] . ')'), ENT_QUOTES) ?>)"
                                                     style="width:76px; height:96px; object-fit:cover; border-radius:8px; border:1px solid #cbd5e1; cursor:zoom-in; box-shadow:0 2px 6px rgba(0,0,0,0.08);"
                                                     title="Klik untuk memperbesar foto">
                                                <div style="font-size:11px; color:#64748b; margin-top:4px;">Klik untuk perbesar</div>
                                            </div>
                                        <?php elseif ($fr['face_status'] === 'waiting_reset'): ?>
                                            <span style="display:inline-block; background:#fef3c7; color:#92400e; padding:5px 10px; border-radius:8px; font-size:12px; font-weight:700;">
                                                🔄 Menunggu Upload Ulang
                                            </span>
                                        <?php else: ?>
                                            <span style="display:inline-block; background:#f1f5f9; color:#64748b; padding:5px 10px; border-radius:8px; font-size:12px; font-weight:600;">
                                                Belum Ada Foto
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Reset" class="dosen-td-center dosen-cell-actions">
                                        <?php if ($fr['face_status'] === 'waiting_reset'): ?>
                                            <span style="font-size:12px; color:#92400e; font-weight:600;">Sudah Direset</span>
                                        <?php else: ?>
                                            <form method="POST" action="?id=<?= $class_id ?>&tab=face_review" style="display:inline;"
                                                  onsubmit="return confirm('Reset foto acuan untuk <?= htmlspecialchars($fr['nama_lengkap'], ENT_QUOTES) ?> (NIM: <?= htmlspecialchars($fr['nim'], ENT_QUOTES) ?>)? Mahasiswa wajib mengunggah foto wajah asli yang baru.');">
                                                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                <input type="hidden" name="action" value="reset_face_photo">
                                                <input type="hidden" name="student_user_id" value="<?= (int)$fr['user_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" style="padding:6px 14px; font-weight:700; border-radius:6px;">
                                                    🔄 Reset
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Perbesar Foto Acuan -->
    <div id="facePreviewModal" onclick="if(event.target===this) closeFacePreviewModal()" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.75); z-index:9999; align-items:center; justify-content:center; padding:20px;">
        <div style="background:#ffffff; border-radius:14px; max-width:440px; width:100%; padding:18px; text-align:center; box-shadow:0 20px 50px rgba(0,0,0,0.3);">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <strong id="facePreviewTitle" style="font-size:14px; color:#0f172a;"></strong>
                <button type="button" onclick="closeFacePreviewModal()" style="border:none; background:#f1f5f9; color:#334155; border-radius:6px; padding:4px 10px; cursor:pointer; font-weight:700;">✕</button>
            </div>
            <img id="facePreviewImg" src="" alt="Preview Foto Acuan" style="max-width:100%; max-height:70vh; border-radius:10px; border:1px solid #e2e8f0; object-fit:contain;">
        </div>
    </div>

    <script>
    function filterFaceReviewTable() {
        var input = document.getElementById('faceReviewSearchInput');
        if (!input) return;
        var filter = input.value.toLowerCase().trim();
        document.querySelectorAll('.face-review-row').forEach(function(r) {
            var name = r.getAttribute('data-name') || '';
            var nim = r.getAttribute('data-nim') || '';
            r.style.display = (name.indexOf(filter) > -1 || nim.indexOf(filter) > -1) ? '' : 'none';
        });
    }
    function openFacePreviewModal(url, title) {
        var modal = document.getElementById('facePreviewModal');
        document.getElementById('facePreviewImg').src = url;
        document.getElementById('facePreviewTitle').textContent = title;
        modal.style.display = 'flex';
    }
    function closeFacePreviewModal() {
        document.getElementById('facePreviewModal').style.display = 'none';
        document.getElementById('facePreviewImg').src = '';
    }
    </script>
<?php elseif ($activeTab === 'cbt_tutorial'): ?>
    <!-- TAB CBT UJIAN TUTORIAL -->
    <div class="card">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h3 style="margin:0; font-size:16px;">💻 CBT Ujian Tutorial — Monitoring &amp; Nilai Mahasiswa</h3>
                <p style="margin:4px 0 0; font-size:12.5px; color:#64748b;">
                    Pantau nilai akhir, nilai live saat ujian berlangsung, waktu pengerjaan, dan reset ujian mahasiswa kelas ini (KKM: <strong><?= number_format($cbtPassingGrade, 0) ?></strong>).
                </p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                <span style="background:#dbeafe; color:#1e40af; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    🔵 Sedang Ujian: <?= $cbtStats['ongoing'] ?>
                </span>
                <span style="background:#dcfce7; color:#15803d; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    ✅ Selesai: <?= $cbtStats['finished'] ?>
                </span>
                <span style="background:#f1f5f9; color:#475569; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:700;">
                    ⚪ Belum Mulai: <?= $cbtStats['not_started'] ?>
                </span>
            </div>
        </div>
        <div class="card-body">
            <div style="margin-bottom:14px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                <input type="text" id="cbtTutorialSearchInput" class="form-control" style="max-width:340px;" placeholder="🔍 Cari NIM atau Nama Mahasiswa..." oninput="filterCbtTutorialTable()">
                <a href="?id=<?= $class_id ?>&tab=cbt_tutorial" class="btn btn-sm btn-outline" style="padding:6px 14px;">🔄 Muat Ulang Data Live</a>
            </div>

            <div class="table-responsive dosen-table-wrap">
                <table class="dosen-stack-table dosen-cbt-table no-datatable" style="width:100%; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f8fafc; border-bottom:2px solid #e2e8f0; text-align:left;">
                            <th style="padding:11px 8px; width:44px; text-align:center;">No</th>
                            <th style="padding:11px 8px;">NIM &amp; Nama Mahasiswa</th>
                            <th style="padding:11px 8px; text-align:center;">Nilai Akhir</th>
                            <th style="padding:11px 8px; text-align:center;">Nilai Live</th>
                            <th style="padding:11px 8px;">Waktu Mulai</th>
                            <th style="padding:11px 8px;">Waktu Akhir</th>
                            <th style="padding:11px 8px; text-align:center;">Sisa Waktu</th>
                            <th style="padding:11px 8px; text-align:center;">Lama Mengerjakan</th>
                            <th style="padding:11px 8px; text-align:center;">Reset Ujian</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($cbtRows)): ?>
                            <tr>
                                <td colspan="9" style="text-align:center; padding:24px; color:#64748b;">Belum ada mahasiswa terdaftar di kelas ini.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($cbtRows as $idx => $cr): ?>
                                <tr class="cbt-tutorial-row"
                                    data-name="<?= htmlspecialchars(strtolower($cr['nama_lengkap']), ENT_QUOTES) ?>"
                                    data-nim="<?= htmlspecialchars(strtolower($cr['nim']), ENT_QUOTES) ?>"
                                    style="border-bottom:1px solid #e2e8f0;">
                                    <td data-label="No" class="dosen-td-center" style="color:#64748b; font-weight:600;"><?= $idx + 1 ?></td>
                                    <td data-label="Mahasiswa">
                                        <div>
                                            <?php if ($cr['has_attempt']): ?>
                                                <button type="button"
                                                        onclick="openCbtHistoryModal(<?= (int)$cr['user_id'] ?>)"
                                                        style="background:none; border:none; padding:0; text-align:left; cursor:pointer; font-weight:700; color:var(--primary); text-decoration:underline; font-size:13.5px;"
                                                        title="Klik untuk lihat riwayat percobaan CBT">
                                                    <?= sanitize($cr['nama_lengkap']) ?>
                                                </button>
                                                <?php if (($cr['attempt_count'] ?? 0) > 1): ?>
                                                    <span style="display:inline-block; margin-left:4px; padding:1px 6px; border-radius:999px; background:#e0e7ff; color:#3730a3; font-size:10.5px; font-weight:700;">
                                                        <?= (int)$cr['attempt_count'] ?>x
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div style="font-weight:700; color:#1e293b;"><?= sanitize($cr['nama_lengkap']) ?></div>
                                            <?php endif; ?>
                                            <div style="font-family:monospace; font-size:12px; color:#64748b;"><?= sanitize($cr['nim']) ?></div>
                                        </div>
                                    </td>
                                    <td data-label="Nilai Akhir" class="dosen-td-center">
                                        <div>
                                            <?php if ($cr['final_score'] !== null): ?>
                                                <?php $isPass = $cr['final_score'] >= $cbtPassingGrade; ?>
                                                <span style="display:inline-block; padding:4px 10px; border-radius:8px; font-weight:800; font-size:13px; background:<?= $isPass ? '#dcfce7' : '#fee2e2' ?>; color:<?= $isPass ? '#15803d' : '#b91c1c' ?>;">
                                                    <?= number_format($cr['final_score'], 1) ?>
                                                </span>
                                                <?php if (($cr['attempt_count'] ?? 0) > 1): ?>
                                                    <div style="font-size:10.5px; color:#64748b; margin-top:2px;">Tertinggi (<?= (int)$cr['attempt_count'] ?>x)</div>
                                                <?php endif; ?>
                                            <?php elseif ($cr['status'] === 'ongoing'): ?>
                                                <span style="font-size:12px; color:#1e40af; font-weight:600;">Berlangsung</span>
                                            <?php else: ?>
                                                <span style="color:#94a3b8;">-</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Nilai Live" class="dosen-td-center">
                                        <div>
                                            <?php if ($cr['has_attempt']): ?>
                                                <div style="font-weight:800; color:#0f172a;"><?= number_format((float)$cr['live_score'], 1) ?></div>
                                                <div style="font-size:11px; color:#64748b;">
                                                    <?= (int)$cr['live_correct'] ?> benar / <?= (int)$cr['answered_count'] ?> dari <?= (int)$cr['total_items'] ?> soal
                                                </div>
                                            <?php else: ?>
                                                <span style="color:#94a3b8;">-</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Waktu Mulai" class="dosen-td-nowrap" style="color:#334155;">
                                        <?= htmlspecialchars($cr['started_wib']) ?>
                                    </td>
                                    <td data-label="Waktu Akhir" class="dosen-td-nowrap" style="color:#334155;">
                                        <div>
                                            <?php if ($cr['ended_wib'] !== '-'): ?>
                                                <div><?= htmlspecialchars($cr['ended_wib']) ?></div>
                                                <?php if ($cr['ended_label'] !== ''): ?>
                                                    <div style="font-size:11px; color:#64748b;"><?= htmlspecialchars($cr['ended_label']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span style="color:#94a3b8;">-</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td data-label="Sisa Waktu" class="dosen-td-center dosen-td-nowrap">
                                        <?php if (!$cr['has_attempt']): ?>
                                            <span style="color:#94a3b8;">-</span>
                                        <?php elseif ($cr['status'] === 'ongoing'): ?>
                                            <span class="cbt-live-remaining" data-seconds="<?= (int)$cr['remaining_seconds'] ?>" style="display:inline-block; padding:3px 9px; border-radius:6px; background:#dbeafe; color:#1e40af; font-weight:700; font-family:monospace;">
                                                <?= htmlspecialchars(formatCbtDurationIndo((int)$cr['remaining_seconds'])) ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="font-size:12px; color:#64748b;"><?= $cr['status'] === 'submitted' ? 'Selesai' : 'Habis' ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Lama Mengerjakan" class="dosen-td-center dosen-td-nowrap">
                                        <?php if ($cr['has_attempt']): ?>
                                            <span class="<?= $cr['status'] === 'ongoing' ? 'cbt-live-elapsed' : '' ?>" data-seconds="<?= (int)$cr['duration_seconds'] ?>" style="font-weight:600; color:#1e293b; font-family:monospace;">
                                                <?= htmlspecialchars(formatCbtDurationIndo((int)$cr['duration_seconds'])) ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color:#94a3b8;">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Reset Ujian" class="dosen-td-center dosen-cell-actions">
                                        <?php if ($cr['has_attempt']): ?>
                                            <form method="POST" action="?id=<?= $class_id ?>&tab=cbt_tutorial" style="display:inline;"
                                                  onsubmit="return confirm('Reset ujian CBT Tutorial untuk <?= htmlspecialchars($cr['nama_lengkap'], ENT_QUOTES) ?> (NIM: <?= htmlspecialchars($cr['nim'], ENT_QUOTES) ?>)? Seluruh jawaban & nilai CBT percobaan sebelumnya akan dihapus agar mahasiswa bisa mengulang.');">
                                                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                                <input type="hidden" name="action" value="reset_cbt_attempt">
                                                <input type="hidden" name="student_user_id" value="<?= (int)$cr['user_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" style="padding:5px 12px; font-weight:700; border-radius:6px;">
                                                    🔄 Reset Ujian
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span style="font-size:12px; color:#94a3b8;">Belum Ujian</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Modal Riwayat Percobaan CBT -->
    <div id="cbtHistoryModal" onclick="if(event.target===this) closeCbtHistoryModal()" style="display:none; position:fixed; inset:0; background:rgba(15,23,42,0.75); z-index:9999; align-items:center; justify-content:center; padding:20px;">
        <div style="background:#ffffff; border-radius:14px; max-width:780px; width:100%; max-height:85vh; display:flex; flex-direction:column; box-shadow:0 20px 50px rgba(0,0,0,0.3); overflow:hidden;">
            <div style="padding:16px 20px; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; background:#f8fafc;">
                <div>
                    <h4 id="cbtHistoryTitle" style="margin:0; font-size:16px; color:#0f172a;">Riwayat Percobaan CBT</h4>
                    <div id="cbtHistorySubtitle" style="font-size:12.5px; color:#64748b; margin-top:2px;"></div>
                </div>
                <button type="button" onclick="closeCbtHistoryModal()" style="border:none; background:#e2e8f0; color:#334155; border-radius:6px; padding:5px 12px; cursor:pointer; font-weight:700;">✕</button>
            </div>
            <div style="padding:18px 20px; overflow-x:auto; overflow-y:auto; -webkit-overflow-scrolling:touch;">
                <table style="width:100%; min-width:580px; border-collapse:collapse; font-size:13px;">
                    <thead>
                        <tr style="background:#f8fafc; border-bottom:2px solid #e2e8f0; text-align:left;">
                            <th style="padding:10px 8px; text-align:center;">Percobaan</th>
                            <th style="padding:10px 8px;">Status</th>
                            <th style="padding:10px 8px; text-align:center;">Nilai</th>
                            <th style="padding:10px 8px; text-align:center;">Benar / Soal</th>
                            <th style="padding:10px 8px;">Waktu Mulai</th>
                            <th style="padding:10px 8px;">Waktu Akhir</th>
                            <th style="padding:10px 8px; text-align:center;">Lama</th>
                        </tr>
                    </thead>
                    <tbody id="cbtHistoryTbody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
    var cbtHistoryData = <?= json_encode($cbtHistoryMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    var cbtPassGradeVal = <?= json_encode($cbtPassingGrade) ?>;

    function openCbtHistoryModal(userId) {
        var info = cbtHistoryData[String(userId)] || cbtHistoryData[userId];
        if (!info) return;
        document.getElementById('cbtHistoryTitle').textContent = 'Riwayat CBT — ' + info.nama + ' (' + info.nim + ')';
        document.getElementById('cbtHistorySubtitle').innerHTML = info.best_score !== null
            ? 'Nilai Tertinggi: <strong style="color:#15803d;">' + Number(info.best_score).toFixed(1) + '</strong> · Total Percobaan: <strong>' + info.history.length + 'x</strong>'
            : 'Total Percobaan: <strong>' + info.history.length + 'x</strong>';

        var tbody = document.getElementById('cbtHistoryTbody');
        tbody.innerHTML = '';
        info.history.forEach(function(h) {
            var tr = document.createElement('tr');
            tr.style.borderBottom = '1px solid #e2e8f0';
            if (h.is_best) tr.style.background = '#f0fdf4';

            var scoreHtml = '-';
            if (h.score !== null) {
                var isPass = Number(h.score) >= Number(cbtPassGradeVal);
                scoreHtml = '<span style="font-weight:800; color:' + (isPass ? '#15803d' : '#b91c1c') + ';">' + Number(h.score).toFixed(1) + '</span>';
                if (h.is_best) {
                    scoreHtml += ' <span style="display:inline-block; margin-left:4px; padding:1px 6px; border-radius:999px; background:#dcfce7; color:#15803d; font-size:10.5px; font-weight:700;">⭐ Tertinggi</span>';
                }
            }

            tr.innerHTML =
                '<td style="padding:10px 8px; text-align:center; font-weight:700;">#' + h.attempt_no + '</td>' +
                '<td style="padding:10px 8px;">' + escapeHtmlCbt(h.status_label) + '</td>' +
                '<td style="padding:10px 8px; text-align:center;">' + scoreHtml + '</td>' +
                '<td style="padding:10px 8px; text-align:center;">' + h.correct_count + ' / ' + h.total_questions + '</td>' +
                '<td style="padding:10px 8px; white-space:nowrap;">' + escapeHtmlCbt(h.started_wib) + '</td>' +
                '<td style="padding:10px 8px; white-space:nowrap;">' + escapeHtmlCbt(h.ended_wib) + '</td>' +
                '<td style="padding:10px 8px; text-align:center; font-family:monospace;">' + escapeHtmlCbt(h.duration_text) + '</td>';
            tbody.appendChild(tr);
        });
        document.getElementById('cbtHistoryModal').style.display = 'flex';
    }
    function closeCbtHistoryModal() {
        document.getElementById('cbtHistoryModal').style.display = 'none';
    }
    function escapeHtmlCbt(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function filterCbtTutorialTable() {
        var input = document.getElementById('cbtTutorialSearchInput');
        if (!input) return;
        var filter = input.value.toLowerCase().trim();
        document.querySelectorAll('.cbt-tutorial-row').forEach(function(r) {
            var name = r.getAttribute('data-name') || '';
            var nim = r.getAttribute('data-nim') || '';
            r.style.display = (name.indexOf(filter) > -1 || nim.indexOf(filter) > -1) ? '' : 'none';
        });
    }
    function formatDurationJs(sec) {
        if (sec <= 0) return '0d';
        var h = Math.floor(sec / 3600);
        var m = Math.floor((sec % 3600) / 60);
        var s = sec % 60;
        var parts = [];
        if (h > 0) parts.push(h + 'j');
        if (m > 0 || h > 0) parts.push(m + 'm');
        parts.push(s + 'd');
        return parts.join(' ');
    }
    (function initLiveCbtTimers() {
        var remEls = document.querySelectorAll('.cbt-live-remaining');
        var elEls = document.querySelectorAll('.cbt-live-elapsed');
        if (!remEls.length && !elEls.length) return;
        setInterval(function() {
            remEls.forEach(function(el) {
                var s = parseInt(el.getAttribute('data-seconds') || '0', 10);
                if (s > 0) {
                    s -= 1;
                    el.setAttribute('data-seconds', String(s));
                    el.textContent = formatDurationJs(s);
                }
            });
            elEls.forEach(function(el) {
                var s = parseInt(el.getAttribute('data-seconds') || '0', 10);
                s += 1;
                el.setAttribute('data-seconds', String(s));
                el.textContent = formatDurationJs(s);
            });
        }, 1000);
    })();
    </script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
    var qrcodeObj = null;
    var fullscreenQrcodeObj = null;
    var currentToken = null;

    function generateQR(regenerate) {
        var btn = document.getElementById('btnGenerateQR');
        if (btn && !regenerate) btn.disabled = true;

        $.ajax({
            url: '<?= BASE_URL ?>/dosen/ajax-qr-generate.php',
            type: 'POST',
            data: {
                class_id: <?= $class_id ?>,
                pertemuan_ke: <?= $pertemuanSelected ?>,
                regenerate: regenerate ? 1 : 0
            },
            dataType: 'json',
            success: function(res) {
                if (btn && !regenerate) btn.style.display = 'none';

                if (res.status === 'success') {
                    currentToken = res.token;
                    document.getElementById('qrContainer').style.display = 'block';
                    document.getElementById('qrExpiry').textContent = res.expires_at;
                    var fsExp = document.getElementById('fullscreenQrExpiry');
                    if (fsExp) fsExp.textContent = res.expires_at;

                    var btnFullscreen = document.getElementById('btnOpenFullscreenQR');
                    if (btnFullscreen) btnFullscreen.style.display = 'inline-block';

                    var qrTarget = document.getElementById("qrcode");
                    qrTarget.innerHTML = '';
                    qrcodeObj = new QRCode(qrTarget, {
                        text: res.token,
                        width: 240,
                        height: 240,
                        colorDark : "#000000",
                        colorLight : "#ffffff",
                        correctLevel : QRCode.CorrectLevel.H
                    });

                    Swal.fire({
                        icon: 'success',
                        title: 'QR Code Siap!',
                        text: res.message,
                        confirmButtonColor: '#10b981'
                    });
                } else {
                    Swal.fire('Gagal', res.message, 'error');
                    if (btn && !regenerate) {
                        btn.style.display = 'inline-block';
                        btn.disabled = false;
                    }
                }
            },
            error: function() {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
                if (btn && !regenerate) {
                    btn.style.display = 'inline-block';
                    btn.disabled = false;
                }
            }
        });
    }

    function openFullscreenQR() {
        if (!currentToken) return;
        var modal = document.getElementById('qrFullscreenModal');
        var container = document.getElementById('fullscreenQrcode');
        container.innerHTML = '';

        var qrSize = Math.min(window.innerWidth - 60, window.innerHeight - 200, 320);
        if (qrSize < 200) qrSize = 200;

        fullscreenQrcodeObj = new QRCode(container, {
            text: currentToken,
            width: qrSize,
            height: qrSize,
            colorDark : "#000000",
            colorLight : "#ffffff",
            correctLevel : QRCode.CorrectLevel.H
        });

        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    function closeFullscreenQR() {
        var modal = document.getElementById('qrFullscreenModal');
        if (modal) modal.style.display = 'none';
        document.body.style.overflow = '';
    }

    // Close on ESC key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeFullscreenQR();
    });

    var attendanceSaveQueue = Promise.resolve();
    var attendanceSaveVersion = 0;

    function attendanceSaveFeedback(trigger) {
        var anchor = trigger.closest('.status-pill-btn') || trigger;
        var badge = anchor.parentElement.querySelector('.attendance-save-status');
        var version = String(++attendanceSaveVersion);
        badge.dataset.version = version;
        if (anchor.nextElementSibling !== badge) anchor.after(badge);
        return function(text, state) {
            if (badge.dataset.version !== version) return;
            badge.dataset.state = state;
            badge.textContent = text;
        };
    }

    function clearAttendanceSaveFeedback(badge) {
        delete badge.dataset.version;
        badge.textContent = '';
    }

    function sendAbsensiAutoSave(formData, setFeedback) {
        var url = window.location.href;
        formData.append('ajax', '1');
        setFeedback('⏳ Menyimpan…', 'saving');
        // Kirim sesuai urutan input, termasuk saat perubahan satu mahasiswa disusul aksi massal.
        attendanceSaveQueue = attendanceSaveQueue.then(async function() {
            try {
                var response = await fetch(url, { method: 'POST', body: formData, credentials: 'same-origin' });
                var data = await response.json();
                if (!response.ok || !data || !data.success) {
                    var message = data && data.message ? data.message : 'Gagal menyimpan absensi.';
                    setFeedback('⚠ ' + message, 'error');
                    return;
                }
                setFeedback('✓ Berhasil disimpan', 'saved');
            } catch (error) {
                setFeedback('⚠ Gagal terhubung ke server', 'error');
            }
        });
    }

    function autoSaveAbsensiSingle(userId, status, trigger) {
        var form = document.getElementById('formAttendance');
        var tanggalEl = document.getElementById('inputTanggalAbsensi');
        if (!form || !tanggalEl) return;
        var setFeedback = attendanceSaveFeedback(trigger);
        if (!tanggalEl.value) {
            setFeedback('⚠ Tanggal pertemuan wajib diisi', 'error');
            return;
        }
        var formData = new FormData();
        formData.append('csrf_token', form.querySelector('input[name="csrf_token"]').value);
        formData.append('action', 'save_absensi');
        formData.append('pertemuan_ke', form.querySelector('input[name="pertemuan_ke"]').value);
        formData.append('tanggal', tanggalEl.value);
        formData.append('status_hadir[' + userId + ']', status);
        sendAbsensiAutoSave(formData, setFeedback);
    }

    function autoSaveAbsensiBatch(trigger) {
        var form = document.getElementById('formAttendance');
        var tanggalEl = document.getElementById('inputTanggalAbsensi');
        if (!form || !tanggalEl) return;
        var setFeedback = attendanceSaveFeedback(trigger);
        if (!tanggalEl.value) {
            setFeedback('⚠ Tanggal pertemuan wajib diisi', 'error');
            return;
        }
        form.querySelectorAll('.status-pill-group .attendance-save-status').forEach(clearAttendanceSaveFeedback);
        sendAbsensiAutoSave(new FormData(form), setFeedback);
    }

    function setTodayAbsensi(trigger) {
        var tanggalEl = document.getElementById('inputTanggalAbsensi');
        if (!tanggalEl) return;
        tanggalEl.value = '<?= date('Y-m-d') ?>';
        autoSaveAbsensiBatch(trigger);
    }

    // Attendance Sync & Live Counters
    function syncAttendanceStatus(userId, status, trigger) {
        // 1. Sync Radio Input in Desktop Form
        var radio = document.querySelector('input[name="status_hadir[' + userId + ']"][value="' + status + '"]');
        if (radio) {
            radio.checked = true;
        }

        // 2. Sync Desktop Label Styling
        var row = document.querySelector('tr[data-student-row="' + userId + '"]');
        if (row) {
            var labels = row.querySelectorAll('.status-pill-btn');
            labels.forEach(function(lbl) {
                lbl.classList.remove('active-belum', 'active-hadir', 'active-absen', 'active-izin', 'active-sakit');
            });
            var targetInput = row.querySelector('input[value="' + status + '"]');
            if (targetInput) {
                var targetLabel = targetInput.closest('.status-pill-btn');
                if (targetLabel) targetLabel.classList.add('active-' + status);
            }
        }

        // 3. Sync Mobile Card Button Styling
        var mobCard = document.getElementById('student-card-' + userId);
        if (mobCard) {
            var btns = mobCard.querySelectorAll('.status-pill-btn');
            btns.forEach(function(b) {
                b.classList.remove('active-belum', 'active-hadir', 'active-absen', 'active-izin', 'active-sakit');
            });
            var targetBtn = mobCard.querySelector('.btn-mob-' + status);
            if (targetBtn) {
                targetBtn.classList.add('active-' + status);
            }
        }

        // 4. Update Live Counters
        updateLiveCounters();

        // 5. Auto-save single student change
        if (trigger) {
            [row, mobCard].forEach(function(container) {
                if (container && !container.contains(trigger)) {
                    clearAttendanceSaveFeedback(container.querySelector('.attendance-save-status'));
                }
            });
            autoSaveAbsensiSingle(userId, status, trigger);
        }
    }

    function markAllHadir(trigger) {
        var radios = document.querySelectorAll('input[type="radio"][value="hadir"]');
        radios.forEach(function(r) {
            var match = r.name.match(/status_hadir\[(\d+)\]/);
            if (match && match[1]) {
                syncAttendanceStatus(match[1], 'hadir');
            }
        });
        autoSaveAbsensiBatch(trigger);
    }

    function resetAllBelum(trigger) {
        var radios = document.querySelectorAll('input[type="radio"][value="belum"]');
        radios.forEach(function(r) {
            var match = r.name.match(/status_hadir\[(\d+)\]/);
            if (match && match[1]) {
                syncAttendanceStatus(match[1], 'belum');
            }
        });
        autoSaveAbsensiBatch(trigger);
    }

    function updateLiveCounters() {
        var counts = { belum: 0, hadir: 0, absen: 0, izin: 0, sakit: 0 };
        var checkedRadios = document.querySelectorAll('input[name^="status_hadir["]:checked');
        checkedRadios.forEach(function(r) {
            var val = r.value;
            if (counts[val] !== undefined) counts[val]++;
        });

        var elHadir = document.getElementById('countHadir');
        if (elHadir) elHadir.textContent = counts.hadir;
        var elIzin = document.getElementById('countIzin');
        if (elIzin) elIzin.textContent = counts.izin;
        var elSakit = document.getElementById('countSakit');
        if (elSakit) elSakit.textContent = counts.sakit;
        var elAbsen = document.getElementById('countAbsen');
        if (elAbsen) elAbsen.textContent = counts.absen;
        var elBelum = document.getElementById('countBelum');
        if (elBelum) elBelum.textContent = counts.belum;

        var elFloat = document.getElementById('floatingHadirCount');
        if (elFloat) elFloat.textContent = counts.hadir;
    }

    function initAttendanceAutoSaveForm() {
        updateLiveCounters();
        var form = document.getElementById('formAttendance');
        if (form && !form.dataset.autoSaveBound) {
            form.dataset.autoSaveBound = '1';
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                autoSaveAbsensiBatch(e.submitter || document.getElementById('inputTanggalAbsensi'));
            });
        }
    }

    // Initialize counters on page load
    document.addEventListener('DOMContentLoaded', initAttendanceAutoSaveForm);
    if (document.readyState === 'interactive' || document.readyState === 'complete') {
        initAttendanceAutoSaveForm();
    }
    </script>
