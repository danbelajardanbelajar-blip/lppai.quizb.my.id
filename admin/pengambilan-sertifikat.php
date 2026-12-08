<?php
/**
 * LPPAI Corner - Pencatatan Pengambilan Sertifikat
 */
define('PAGE_TITLE', 'Pencatatan Pengambilan Sertifikat');
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

$pdo = getDBConnection();
try { $pdo->exec("SET time_zone = '+07:00'"); } catch (Exception $e) {}
$currentUser = getCurrentUser();

// 1. Auto-migration skema database jika belum ada
try {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS pengambilan_sertifikat (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tutorial_registration_id INT NULL,
        nim VARCHAR(50) NOT NULL,
        nama_mahasiswa VARCHAR(150) NOT NULL,
        program_studi VARCHAR(100) NULL,
        nomor_sertifikat VARCHAR(100) NOT NULL,
        tahun_ajaran VARCHAR(50) NULL,
        status_pengambilan ENUM('Sudah Diambil', 'Belum Diambil') NOT NULL DEFAULT 'Sudah Diambil',
        tanggal_pengambilan DATETIME NOT NULL,
        metode_pengambilan ENUM('Scan QR', 'Manual Admin', 'Barcode/Scanner') NOT NULL DEFAULT 'Scan QR',
        nama_penerima VARCHAR(150) NULL,
        hubungan_penerima VARCHAR(50) NULL DEFAULT 'Sendiri',
        foto_bukti VARCHAR(255) NULL,
        tanda_tangan_digital MEDIUMTEXT NULL,
        catatan TEXT NULL,
        petugas_id INT NULL,
        petugas_nama VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_nim (nim),
        INDEX idx_nomor_sertifikat (nomor_sertifikat),
        INDEX idx_tanggal_pengambilan (tanggal_pengambilan),
        INDEX idx_status (status_pengambilan)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    try {
        $pdo->exec("ALTER TABLE tutorial_registrations ADD COLUMN is_sertifikat_diambil TINYINT(1) DEFAULT 0 AFTER nomor_sertifikat");
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE tutorial_registrations ADD COLUMN tgl_sertifikat_diambil DATETIME NULL AFTER is_sertifikat_diambil");
    } catch (Exception $e) {}

    try {
        $pdo->exec("ALTER TABLE pengambilan_sertifikat MODIFY COLUMN metode_pengambilan VARCHAR(50) NOT NULL DEFAULT 'Scan QR'");
    } catch (Exception $e) {}

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS lppai_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
} catch (Exception $e) {
    // Ignore if table/columns exist
}

// Pastikan token QR Loket TU tersedia
$loketQrToken = '';
try {
    $stmtTok = $pdo->prepare("SELECT setting_value FROM lppai_settings WHERE setting_key = 'loket_tu_qr_token' LIMIT 1");
    $stmtTok->execute();
    $loketQrToken = (string)($stmtTok->fetchColumn() ?: '');
    if (empty($loketQrToken)) {
        $loketQrToken = bin2hex(random_bytes(12));
        $pdo->prepare("INSERT INTO lppai_settings (setting_key, setting_value) VALUES ('loket_tu_qr_token', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
            ->execute([$loketQrToken]);
    }
} catch (Exception $e) {
    $loketQrToken = bin2hex(random_bytes(12));
}

// 2. Handle AJAX Actions
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json; charset=utf-8');

    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    // ── AJAX 1: SCAN / LOOKUP SERTIFIKAT ──
    if ($action === 'lookup') {
        $rawCode = trim($_POST['code'] ?? $_GET['code'] ?? '');
        if (empty($rawCode)) {
            echo json_encode(['success' => false, 'message' => 'Kode atau nomor sertifikat kosong.']);
            exit;
        }

        // Ekstraksi jika kode berbentuk URL (misal scan URL dari QR Code)
        $cleanCode = $rawCode;
        if (filter_var($rawCode, FILTER_VALIDATE_URL)) {
            $parsedUrl = parse_url($rawCode);
            if (isset($parsedUrl['query'])) {
                parse_str($parsedUrl['query'], $queryParams);
                if (!empty($queryParams['code'])) {
                    $cleanCode = $queryParams['code'];
                } elseif (!empty($queryParams['no'])) {
                    $cleanCode = $queryParams['no'];
                } elseif (!empty($queryParams['nim'])) {
                    $cleanCode = $queryParams['nim'];
                }
            }
        } elseif (substr($rawCode, 0, 1) === '{' && substr($rawCode, -1) === '}') {
            // Jika format JSON
            $jsonObj = json_decode($rawCode, true);
            if ($jsonObj) {
                $cleanCode = $jsonObj['no'] ?? $jsonObj['nomor_sertifikat'] ?? $jsonObj['nim'] ?? $rawCode;
            }
        }

        // Cari di database (cocokkan nomor_sertifikat atau nim)
        $sqlLookup = "
            SELECT tr.id as reg_id, tr.nomor_sertifikat, tr.tahun_ajaran, 
                   tr.nilai_thaharah, tr.nilai_shalat, tr.nilai_surat_pendek, 
                   tr.nilai_amaliyah, tr.nilai_jenazah, tr.nilai_ujian_tulis,
                   tr.is_sertifikat_diambil, tr.tgl_sertifikat_diambil,
                   u.id as user_id, u.nim, u.nama_lengkap, u.program_studi, u.jenis_program, u.no_hp,
                   u.tempat_lahir, u.tanggal_lahir
            FROM tutorial_registrations tr
            JOIN users u ON tr.user_id = u.id
            WHERE (tr.nomor_sertifikat = ? OR u.nim = ?)
              AND tr.nomor_sertifikat IS NOT NULL AND tr.nomor_sertifikat != ''
            ORDER BY tr.id DESC
            LIMIT 1
        ";
        $stmtLookup = $pdo->prepare($sqlLookup);
        $stmtLookup->execute([$cleanCode, $cleanCode]);
        $cert = $stmtLookup->fetch();

        if (!$cert) {
            echo json_encode([
                'success' => false,
                'message' => 'Data sertifikat tidak ditemukan untuk kode: ' . htmlspecialchars($cleanCode) . '. Pastikan nomor sertifikat sudah di-lock atau terbit.'
            ]);
            exit;
        }

        // Cek status pengambilan di tabel pengambilan_sertifikat
        $stmtLog = $pdo->prepare("
            SELECT * FROM pengambilan_sertifikat 
            WHERE nomor_sertifikat = ? AND status_pengambilan = 'Sudah Diambil'
            ORDER BY id DESC LIMIT 1
        ");
        $stmtLog->execute([$cert['nomor_sertifikat']]);
        $logAmbil = $stmtLog->fetch();

        $alreadyTaken = !empty($logAmbil) || ($cert['is_sertifikat_diambil'] == 1);

        echo json_encode([
            'success'       => true,
            'already_taken' => $alreadyTaken,
            'certificate'   => [
                'reg_id'           => $cert['reg_id'],
                'nomor_sertifikat' => $cert['nomor_sertifikat'],
                'nim'              => $cert['nim'],
                'nama_lengkap'     => $cert['nama_lengkap'],
                'program_studi'    => $cert['program_studi'] ?: 'Belum Diatur',
                'jenis_program'    => normalizeJenisProgram($cert['jenis_program'] ?? 'Reguler'),
                'tahun_ajaran'     => $cert['tahun_ajaran'],
                'no_hp'            => $cert['no_hp'] ?: '-',
                'ttl'              => ($cert['tempat_lahir'] ? $cert['tempat_lahir'] . ', ' : '') . ($cert['tanggal_lahir'] ? date('d/m/Y', strtotime($cert['tanggal_lahir'])) : '-')
            ],
            'pickup_info'   => $logAmbil ? [
                'id'                 => $logAmbil['id'],
                'tanggal_pengambilan'=> date('d M Y, H:i', strtotime($logAmbil['tanggal_pengambilan'])) . ' WIB',
                'nama_penerima'      => $logAmbil['nama_penerima'],
                'hubungan_penerima'  => $logAmbil['hubungan_penerima'],
                'metode_pengambilan' => $logAmbil['metode_pengambilan'],
                'petugas_nama'       => $logAmbil['petugas_nama'] ?: 'Admin',
                'catatan'            => $logAmbil['catatan'] ?: '-'
            ] : null
        ]);
        exit;
    }

    // ── AJAX 2: CATAT PENYERAHAN / PENGAMBILAN SERTIFIKAT ──
    if ($action === 'catat_ambil') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verifyCsrf($token)) {
            echo json_encode(['success' => false, 'message' => 'Sesi tidak valid. Silakan refresh halaman.']);
            exit;
        }

        $nomorSertifikat = trim($_POST['nomor_sertifikat'] ?? '');
        $nim             = trim($_POST['nim'] ?? '');
        $namaMhs         = trim($_POST['nama_mahasiswa'] ?? '');
        $prodi           = trim($_POST['program_studi'] ?? '');
        $tahunAjaran     = trim($_POST['tahun_ajaran'] ?? '');
        $regId           = (int)($_POST['reg_id'] ?? 0);
        $hubungan        = trim($_POST['hubungan_penerima'] ?? 'Sendiri');
        $namaPenerima    = trim($_POST['nama_penerima'] ?? '');
        $catatan         = trim($_POST['catatan'] ?? '');
        $metode          = trim($_POST['metode_pengambilan'] ?? 'Scan QR');

        if (empty($nomorSertifikat) || empty($nim)) {
            echo json_encode(['success' => false, 'message' => 'Nomor sertifikat dan NIM wajib ada.']);
            exit;
        }

        if (empty($namaPenerima)) {
            $namaPenerima = ($hubungan === 'Sendiri') ? $namaMhs : 'Perwakilan Mahasiswa';
        }

        // Cek apakah sudah pernah diambil sebelumnya
        $check = $pdo->prepare("SELECT id FROM pengambilan_sertifikat WHERE nomor_sertifikat = ? AND status_pengambilan = 'Sudah Diambil'");
        $check->execute([$nomorSertifikat]);
        if ($check->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Sertifikat ini sudah tercatat telah diambil sebelumnya.']);
            exit;
        }

        $now = date('Y-m-d H:i:s');
        $petugasId = $currentUser['id'] ?? null;
        $petugasNama = $currentUser['nama_lengkap'] ?? 'Admin';

        // Insert ke pengambilan_sertifikat
        $stmtInsert = $pdo->prepare("
            INSERT INTO pengambilan_sertifikat 
            (tutorial_registration_id, nim, nama_mahasiswa, program_studi, nomor_sertifikat, 
             tahun_ajaran, status_pengambilan, tanggal_pengambilan, metode_pengambilan, 
             nama_penerima, hubungan_penerima, catatan, petugas_id, petugas_nama)
            VALUES (?, ?, ?, ?, ?, ?, 'Sudah Diambil', ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtInsert->execute([
            $regId ?: null, $nim, $namaMhs, $prodi, $nomorSertifikat,
            $tahunAjaran, $now, $metode,
            $namaPenerima, $hubungan, $catatan ?: null, $petugasId, $petugasNama
        ]);
        $pengambilanId = $pdo->lastInsertId();

        // Update status di tutorial_registrations
        if ($regId > 0) {
            $pdo->prepare("UPDATE tutorial_registrations SET is_sertifikat_diambil = 1, tgl_sertifikat_diambil = ? WHERE id = ?")
                ->execute([$now, $regId]);
        } else {
            $pdo->prepare("UPDATE tutorial_registrations SET is_sertifikat_diambil = 1, tgl_sertifikat_diambil = ? WHERE nomor_sertifikat = ?")
                ->execute([$now, $nomorSertifikat]);
        }

        echo json_encode([
            'success'          => true,
            'message'          => 'Pengambilan sertifikat berhasil dicatat!',
            'pengambilan_id'   => $pengambilanId,
            'waktu_pengambilan'=> date('d M Y, H:i', strtotime($now)) . ' WIB',
            'nama_penerima'    => $namaPenerima
        ]);
        exit;
    }

    // ── AJAX 3: BATALKAN / RESET PENGAMBILAN SERTIFIKAT ──
    if ($action === 'batal_ambil') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verifyCsrf($token)) {
            echo json_encode(['success' => false, 'message' => 'Sesi tidak valid.']);
            exit;
        }

        $nomorSertifikat = trim($_POST['nomor_sertifikat'] ?? '');
        if (empty($nomorSertifikat)) {
            echo json_encode(['success' => false, 'message' => 'Nomor sertifikat tidak valid.']);
            exit;
        }

        // Hapus catatan pengambilan
        $pdo->prepare("DELETE FROM pengambilan_sertifikat WHERE nomor_sertifikat = ?")->execute([$nomorSertifikat]);

        // Revert status di tutorial_registrations
        $pdo->prepare("UPDATE tutorial_registrations SET is_sertifikat_diambil = 0, tgl_sertifikat_diambil = NULL WHERE nomor_sertifikat = ?")
            ->execute([$nomorSertifikat]);

        echo json_encode(['success' => true, 'message' => 'Status pengambilan sertifikat berhasil di-reset menjadi Belum Diambil.']);
        exit;
    }

    // ── AJAX 4: REGENERATE TOKEN QR LOKET TU (SERTIFIKAT LAMA) ──
    if ($action === 'regenerate_loket_qr') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verifyCsrf($token)) {
            echo json_encode(['success' => false, 'message' => 'Sesi tidak valid. Silakan refresh halaman.']);
            exit;
        }
        try {
            $newToken = bin2hex(random_bytes(12));
            $pdo->prepare("INSERT INTO lppai_settings (setting_key, setting_value) VALUES ('loket_tu_qr_token', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
                ->execute([$newToken]);
            $qrUrl = BASE_URL . '/ambil-sertifikat.php?loket_token=' . urlencode($newToken);
            echo json_encode([
                'success' => true,
                'message' => 'QR Code Loket TU berhasil diperbarui.',
                'token'   => $newToken,
                'qr_url'  => $qrUrl
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui token QR: ' . $e->getMessage()]);
        }
        exit;
    }

    // ── AJAX 5: IMPORT MASSAL NOMOR SERTIFIKAT LAMA DARI ARSIP EXCEL (JSON) ──
    if ($action === 'import_sertifikat_lama') {
        $token = $_POST['csrf_token'] ?? '';
        if (!verifyCsrf($token)) {
            echo json_encode(['success' => false, 'message' => 'Sesi tidak valid. Silakan refresh halaman.']);
            exit;
        }

        $jsonPath = __DIR__ . '/data/nomor_sertifikat_lama.json';
        if (!file_exists($jsonPath)) {
            echo json_encode(['success' => false, 'message' => 'File arsip nomor_sertifikat_lama.json tidak ditemukan di server.']);
            exit;
        }

        $mapping = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($mapping) || empty($mapping)) {
            echo json_encode(['success' => false, 'message' => 'Format data arsip nomor sertifikat lama tidak valid atau kosong.']);
            exit;
        }

        @set_time_limit(180);

        // Ambil seluruh registrasi terbaru per NIM/username yang sudah ada di web
        $stmtAll = $pdo->query("
            SELECT tr.id AS reg_id, tr.nomor_sertifikat, u.nim, u.username
            FROM tutorial_registrations tr
            JOIN users u ON tr.user_id = u.id
            ORDER BY tr.id ASC
        ");
        $webMap = [];
        while ($row = $stmtAll->fetch(PDO::FETCH_ASSOC)) {
            $kNim = trim((string)($row['nim'] ?? ''));
            $kUsr = trim((string)($row['username'] ?? ''));
            $entry = [
                'reg_id' => (int)$row['reg_id'],
                'nomor'  => trim((string)($row['nomor_sertifikat'] ?? ''))
            ];
            if ($kNim !== '') $webMap[$kNim] = $entry;
            if ($kUsr !== '') $webMap[$kUsr] = $entry;
        }

        $stmtUpReg = $pdo->prepare("UPDATE tutorial_registrations SET nomor_sertifikat = ? WHERE id = ?");
        $stmtUpLog = $pdo->prepare("UPDATE pengambilan_sertifikat SET nomor_sertifikat = ? WHERE tutorial_registration_id = ?");

        $totalFile = count($mapping);
        $matched = 0;
        $insertedNew = 0;
        $overwritten = 0;
        $unchanged = 0;
        $skippedNotInWeb = 0;

        $pdo->beginTransaction();
        try {
            foreach ($mapping as $nimKey => $fileNomor) {
                $nimKey = trim((string)$nimKey);
                $fileNomor = trim((string)$fileNomor);
                if ($nimKey === '' || $fileNomor === '') continue;

                // Aturan 1: Hanya import jika NIM ada di web
                if (!isset($webMap[$nimKey])) {
                    $skippedNotInWeb++;
                    continue;
                }

                $matched++;
                $target = $webMap[$nimKey];
                $currentNomor = $target['nomor'];

                if ($currentNomor === $fileNomor) {
                    $unchanged++;
                    continue;
                }

                // Aturan 2: Jika nomor sudah ada di web & file, menangkan versi file
                if ($currentNomor === '') {
                    $insertedNew++;
                } else {
                    $overwritten++;
                }

                $stmtUpReg->execute([$fileNomor, $target['reg_id']]);
                $stmtUpLog->execute([$fileNomor, $target['reg_id']]);
            }
            $pdo->commit();

            echo json_encode([
                'success'            => true,
                'message'            => "Sinkronisasi selesai! Terdaftar baru: $insertedNew, Diperbarui (menang versi file): $overwritten, Sudah sama: $unchanged, NIM tidak ada di web (dilewati): $skippedNotInWeb.",
                'total_file'         => $totalFile,
                'matched'            => $matched,
                'inserted_new'       => $insertedNew,
                'overwritten'        => $overwritten,
                'unchanged'          => $unchanged,
                'skipped_not_in_web' => $skippedNotInWeb
            ]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Gagal sinkronisasi: ' . $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
    exit;
}

// 3. Ekspor CSV
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $sqlExport = "
        SELECT tr.nomor_sertifikat, tr.tahun_ajaran, u.nim, u.nama_lengkap, u.program_studi, u.jenis_program,
               CASE WHEN ps.id IS NOT NULL THEN 'Sudah Diambil' ELSE 'Belum Diambil' END as status_ambil,
               ps.tanggal_pengambilan, ps.nama_penerima, ps.hubungan_penerima, ps.metode_pengambilan, ps.petugas_nama, ps.catatan
        FROM tutorial_registrations tr
        JOIN users u ON tr.user_id = u.id
        LEFT JOIN pengambilan_sertifikat ps ON ps.nomor_sertifikat = tr.nomor_sertifikat AND ps.status_pengambilan = 'Sudah Diambil'
        WHERE tr.nomor_sertifikat IS NOT NULL AND tr.nomor_sertifikat != ''
        ORDER BY (ps.id IS NOT NULL) DESC, ps.tanggal_pengambilan DESC, u.nama_lengkap ASC
    ";
    $rows = $pdo->query($sqlExport)->fetchAll();

    $filename = "Rekap_Pengambilan_Sertifikat_LPPAI_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM

    fputcsv($output, [
        'No', 'Nomor Sertifikat', 'NIM', 'Nama Mahasiswa', 'Program Studi / Jurusan', 'Jenis Program',
        'Tahun Ajaran', 'Status Pengambilan', 'Waktu Pengambilan', 'Nama Penerima', 
        'Hubungan Penerima', 'Metode Scan', 'Petugas LPPAI', 'Catatan'
    ]);

    $no = 1;
    foreach ($rows as $r) {
        fputcsv($output, [
            $no++,
            $r['nomor_sertifikat'],
            $r['nim'],
            $r['nama_lengkap'],
            $r['program_studi'] ?: '-',
            normalizeJenisProgram($r['jenis_program'] ?? 'Reguler'),
            $r['tahun_ajaran'] ?: '-',
            $r['status_ambil'],
            $r['tanggal_pengambilan'] ? date('d/m/Y H:i', strtotime($r['tanggal_pengambilan'])) : '-',
            $r['nama_penerima'] ?: '-',
            $r['hubungan_penerima'] ?: '-',
            $r['metode_pengambilan'] ?: '-',
            $r['petugas_nama'] ?: '-',
            $r['catatan'] ?: '-'
        ]);
    }
    fclose($output);
    exit;
}

// 4. Statistik Keseluruhan
$statTotalSertifikat = (int)$pdo->query("SELECT COUNT(*) FROM tutorial_registrations WHERE nomor_sertifikat IS NOT NULL AND nomor_sertifikat != ''")->fetchColumn();
$statSudahDiambil    = (int)$pdo->query("SELECT COUNT(DISTINCT nomor_sertifikat) FROM pengambilan_sertifikat WHERE status_pengambilan = 'Sudah Diambil'")->fetchColumn();
$statBelumDiambil    = max(0, $statTotalSertifikat - $statSudahDiambil);
$statHariIni         = (int)$pdo->query("SELECT COUNT(*) FROM pengambilan_sertifikat WHERE DATE(tanggal_pengambilan) = CURDATE() AND status_pengambilan = 'Sudah Diambil'")->fetchColumn();

// 5. Query Data untuk Tab Tabel
$filterStatus = $_GET['status'] ?? '';
$filterProdi  = $_GET['prodi'] ?? '';
$search       = trim($_GET['q'] ?? '');

$where = ["tr.nomor_sertifikat IS NOT NULL AND tr.nomor_sertifikat != ''"];
$params = [];

if ($filterStatus === 'sudah') {
    $where[] = "ps.id IS NOT NULL";
} elseif ($filterStatus === 'belum') {
    $where[] = "ps.id IS NULL";
}

if ($filterProdi !== '') {
    $where[] = "u.program_studi = ?";
    $params[] = $filterProdi;
}

if ($search !== '') {
    $where[] = "(u.nim LIKE ? OR u.nama_lengkap LIKE ? OR tr.nomor_sertifikat LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
}

$whereClause = implode(" AND ", $where);

$stmtList = $pdo->prepare("
    SELECT tr.id as reg_id, tr.nomor_sertifikat, tr.tahun_ajaran,
           u.id as user_id, u.nim, u.nama_lengkap, u.program_studi, u.jenis_program, u.no_hp,
           ps.id as pengambilan_id, ps.tanggal_pengambilan, ps.metode_pengambilan,
           ps.nama_penerima, ps.hubungan_penerima, ps.petugas_nama, ps.catatan
    FROM tutorial_registrations tr
    JOIN users u ON tr.user_id = u.id
    LEFT JOIN pengambilan_sertifikat ps ON ps.nomor_sertifikat = tr.nomor_sertifikat AND ps.status_pengambilan = 'Sudah Diambil'
    WHERE $whereClause
    ORDER BY (ps.id IS NOT NULL) ASC, tr.id DESC
");
$stmtList->execute($params);
$certificates = $stmtList->fetchAll();

// Daftar prodi untuk filter
$prodiList = $pdo->query("SELECT DISTINCT program_studi FROM users WHERE program_studi IS NOT NULL AND program_studi != '' ORDER BY program_studi ASC")->fetchAll(PDO::FETCH_COLUMN);

// 6. Recent Logs (10 Terakhir)
$recentLogs = $pdo->query("
    SELECT ps.*, u.id AS profile_user_id, u.program_studi as jurusan_asli, u.jenis_program
    FROM pengambilan_sertifikat ps
    LEFT JOIN users u ON ps.nim = u.nim
    WHERE ps.status_pengambilan = 'Sudah Diambil'
    ORDER BY ps.tanggal_pengambilan DESC LIMIT 10
")->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<style>
    .sertifikat-stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }
    .sertifikat-stat-card {
        background: #fff;
        border-radius: 14px;
        padding: 18px 20px;
        box-shadow: 0 4px 16px rgba(0,0,0,0.06);
        display: flex;
        align-items: center;
        gap: 16px;
        border: 1px solid rgba(0,0,0,0.04);
        transition: transform 0.2s, box-shadow 0.2s;
    }
    .sertifikat-stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(0,0,0,0.1);
    }
    .sertifikat-stat-icon {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        flex-shrink: 0;
    }
    .sertifikat-stat-icon.blue   { background: #eff6ff; color: #1d4ed8; }
    .sertifikat-stat-icon.green  { background: #f0fdf4; color: #15803d; }
    .sertifikat-stat-icon.orange { background: #fff7ed; color: #c2410c; }
    .sertifikat-stat-icon.purple { background: #faf5ff; color: #7e22ce; }

    /* Nav Tabs */
    .nav-tabs-sertifikat {
        display: flex;
        gap: 8px;
        border-bottom: 2px solid #e2e8f0;
        margin-bottom: 22px;
    }
    .nav-tab-item {
        padding: 11px 20px;
        font-weight: 600;
        font-size: 14px;
        color: #64748b;
        text-decoration: none;
        border-bottom: 3px solid transparent;
        margin-bottom: -2px;
        transition: all 0.2s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
    }
    .nav-tab-item:hover { color: #1a5632; }
    .nav-tab-item.active {
        color: #1a5632;
        border-bottom-color: #1a5632;
        background: #f0fdf4;
        border-top-left-radius: 8px;
        border-top-right-radius: 8px;
    }

    /* Scanner View Grid */
    .scanner-view-grid {
        display: grid;
        grid-template-columns: 1fr 1.15fr;
        gap: 24px;
        align-items: start;
    }
    @media (max-width: 900px) {
        .scanner-view-grid { grid-template-columns: 1fr; }
    }

    .scanner-camera-box {
        background: #fff;
        border-radius: 16px;
        padding: 20px;
        box-shadow: 0 4px 16px rgba(0,0,0,0.06);
        border: 1px solid #e2e8f0;
    }

    #reader {
        width: 100%;
        border-radius: 12px;
        overflow: hidden;
        border: 2px dashed #cbd5e1;
    }
    #reader video { border-radius: 10px; }

    /* Result Card */
    .result-display-card {
        background: #fff;
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 4px 16px rgba(0,0,0,0.06);
        border: 1px solid #e2e8f0;
        min-height: 380px;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    .badge-status-taken {
        background: #dcfce7;
        color: #15803d;
        font-weight: 700;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 12px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .badge-status-waiting {
        background: #fef3c7;
        color: #92400e;
        font-weight: 700;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 12px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .manual-scan-input {
        width: 100%;
        padding: 12px 16px;
        font-size: 15px;
        border: 2px solid #cbd5e1;
        border-radius: 10px;
        outline: none;
        transition: border-color 0.2s, box-shadow 0.2s;
    }
    .manual-scan-input:focus {
        border-color: #1a5632;
        box-shadow: 0 0 0 3px rgba(26,86,50,0.15);
    }

    .toggle-auto-checkin {
        display: flex;
        align-items: center;
        gap: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 10px 14px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
    }

    /* Style Khusus Import Excel/CSV */
    .import-dropzone {
        border: 2px dashed #94a3b8;
        border-radius: 14px;
        background: #f8fafc;
        padding: 36px 20px;
        text-align: center;
        cursor: pointer;
        transition: all 0.25s ease;
        position: relative;
    }
    .import-dropzone:hover, .import-dropzone.dragover {
        border-color: #1a5632;
        background: #f0fdf4;
    }
    .import-stat-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 14px;
        margin-bottom: 20px;
    }
    .import-stat-box {
        background: #ffffff;
        border-radius: 12px;
        padding: 16px;
        border: 1px solid #e2e8f0;
        text-align: center;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
</style>

<!-- Header Judul -->
<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; margin-bottom:20px;">
    <div>
        <h2 style="font-size:22px; font-weight:800; color:#1a5632; margin-bottom:4px;">🎓 Pencatatan Pengambilan Sertifikat</h2>
        <p style="font-size:13.5px; color:#64748b; margin:0;">Pindai QR Code pada sertifikat fisik atau input NIM untuk mencatat penyerahan sertifikat secara instan.</p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <button type="button" onclick="switchTab('import')" class="btn btn-primary" style="width:auto; display:inline-flex; align-items:center; gap:6px;">
            📥 Import Excel / CSV
        </button>
        <a href="cetak-tanda-terima-sertifikat.php?mode=rekap" target="_blank" class="btn btn-secondary" style="width:auto;">
            🖨️ Cetak Berita Acara Rekap
        </a>
        <a href="pengambilan-sertifikat.php?action=export_csv" class="btn btn-secondary" style="width:auto;">
            📥 Ekspor Data CSV
        </a>
    </div>
</div>

<!-- ── Statistik Ringkas ────────────────────────────────────── -->
<div class="sertifikat-stat-grid">
    <div class="sertifikat-stat-card">
        <div class="sertifikat-stat-icon blue">🎓</div>
        <div>
            <div style="font-size:26px; font-weight:800; color:#1e293b;"><?= number_format($statTotalSertifikat) ?></div>
            <div style="font-size:12.5px; color:#64748b; font-weight:500;">Total Sertifikat Terbit</div>
        </div>
    </div>
    <div class="sertifikat-stat-card">
        <div class="sertifikat-stat-icon green">✅</div>
        <div>
            <div style="font-size:26px; font-weight:800; color:#15803d;"><?= number_format($statSudahDiambil) ?></div>
            <div style="font-size:12.5px; color:#64748b; font-weight:500;">Sudah Diambil</div>
        </div>
    </div>
    <div class="sertifikat-stat-card">
        <div class="sertifikat-stat-icon orange">⏳</div>
        <div>
            <div style="font-size:26px; font-weight:800; color:#c2410c;"><?= number_format($statBelumDiambil) ?></div>
            <div style="font-size:12.5px; color:#64748b; font-weight:500;">Belum Diambil</div>
        </div>
    </div>
    <div class="sertifikat-stat-card">
        <div class="sertifikat-stat-icon purple">📅</div>
        <div>
            <div style="font-size:26px; font-weight:800; color:#7e22ce;"><?= number_format($statHariIni) ?></div>
            <div style="font-size:12.5px; color:#64748b; font-weight:500;">Diambil Hari Ini</div>
        </div>
    </div>
</div>

<!-- Banner Info: Scanner Kamera dipindahkan ke Mahasiswa -->
<div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px; padding: 14px 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 14px;">
    <span style="font-size: 26px;">ℹ️</span>
    <div style="font-size: 13.5px; color: #1e40af; line-height: 1.5;">
        <strong>Fitur Scanner Kamera Aktif di Sisi Mahasiswa:</strong><br>
        Pemindaian kamera utama dilakukan langsung oleh <strong>Mahasiswa</strong> melalui menu <em>"Scan Pengambilan Sertifikat"</em> pada akun mahasiswa mereka saat menerima sertifikat fisik. Halaman Admin ini difokuskan untuk <strong>Monitoring Data, Rekapitulasi, Ekspor Laporan, Cetak Tanda Terima, dan Pelayanan Manual Loket</strong>.
    </div>
</div>

<!-- ── Navigasi Tab ─────────────────────────────────────────── -->
<div class="nav-tabs-sertifikat">
    <div class="nav-tab-item active" id="tab_btn_data" onclick="switchTab('data')">
        <span>📋</span> Data Seluruh Sertifikat (<?= $statTotalSertifikat ?>)
    </div>
    <div class="nav-tab-item" id="tab_btn_logs" onclick="switchTab('logs')">
        <span>📜</span> Riwayat Penyerahan Terakhir
    </div>
    <div class="nav-tab-item" id="tab_btn_scanner" onclick="switchTab('scanner')">
        <span>⌨️</span> Pencatatan Manual / Bantuan Loket TU
    </div>
    <div class="nav-tab-item" id="tab_btn_import" onclick="switchTab('import')">
        <span>📥</span> Import Data Excel / CSV
    </div>
    <div class="nav-tab-item" id="tab_btn_qr_loket" onclick="switchTab('qr_loket')">
        <span>📱</span> QR Loket TU (Sertifikat Lama)
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     TAB 5: QR LOKET TU & IMPORT SERTIFIKAT LAMA
     ══════════════════════════════════════════════════════════════ -->
<div id="tab_content_qr_loket" style="display:none;">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap:20px;">
        <!-- Kartu Kiri: QR Code Loket TU -->
        <div class="card" style="border: 1px solid #cbd5e1; border-radius: 14px; overflow: hidden;">
            <div class="card-header" style="background:#f0fdf4; border-bottom:1px solid #bbf7d0; padding:18px 22px;">
                <h3 style="margin:0 0 4px; font-size:17px; font-weight:800; color:#15803d;">
                    📱 QR Code Pengambilan Sertifikat Lama (Loket TU)
                </h3>
                <p style="margin:0; font-size:13px; color:#166534;">
                    Tunjukkan QR Code ini kepada mahasiswa pemilik sertifikat lama (yang belum memiliki QR tercetak di sertifikatnya). Mahasiswa memindai QR ini melalui menu <em>Scan Pengambilan Sertifikat</em> di akun mereka dan status langsung tercatat <strong>Sudah Diambil</strong>.
                </p>
            </div>
            <div class="card-body" style="padding:24px; text-align:center;">
                <div id="loketQrPrintable" style="display:inline-block; background:#ffffff; border:2px solid #15803d; border-radius:14px; padding:20px 24px; box-shadow:0 4px 12px rgba(0,0,0,0.06);">
                    <div style="font-size:14px; font-weight:800; color:#1a5632; margin-bottom:4px;">LPPAI UNISDA LAMONGAN</div>
                    <div style="font-size:12px; color:#475569; margin-bottom:14px;">Scan QR ini di Aplikasi LPPAI untuk Konfirmasi Pengambilan Sertifikat</div>
                    <div id="loketQrCanvas" style="display:inline-block; padding:10px; background:#fff; border:1px solid #e2e8f0; border-radius:8px;"></div>
                    <div style="margin-top:10px; font-family:monospace; font-size:11.5px; color:#64748b;" id="loketQrTokenLabel">
                        Token: <?= htmlspecialchars($loketQrToken) ?>
                    </div>
                </div>

                <div style="margin-top:18px; display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                    <button type="button" class="btn btn-primary" onclick="printLoketQr()" style="padding:9px 18px; font-size:13.5px; font-weight:700;">
                        🖨️ Cetak QR Loket TU
                    </button>
                    <button type="button" class="btn btn-secondary" id="btnRegenLoketQr" onclick="regenerateLoketQr()" style="padding:9px 18px; font-size:13.5px; font-weight:600;">
                        🔄 Generate Ulang QR Token
                    </button>
                </div>
                <p style="margin:12px 0 0; font-size:12px; color:#64748b;">
                    Jika QR disalahgunakan dari luar loket, klik <strong>Generate Ulang QR Token</strong> agar QR lama otomatis tidak berlaku.
                </p>
            </div>
        </div>

        <!-- Kartu Kanan: Import Sekali Klik Arsip Excel Sertifikat Lama -->
        <div class="card" style="border: 1px solid #cbd5e1; border-radius: 14px; overflow: hidden;">
            <div class="card-header" style="background:#eff6ff; border-bottom:1px solid #bfdbfe; padding:18px 22px;">
                <h3 style="margin:0 0 4px; font-size:17px; font-weight:800; color:#1e40af;">
                    🗂️ Sinkronisasi Nomor Sertifikat Lama (Arsip Excel)
                </h3>
                <p style="margin:0; font-size:13px; color:#1e3a8a;">
                    Mengimpor nomor sertifikat lama dari file <code>NILAI PRAKTIKUM---.xlsx</code> (5.606 NIM unik) ke database web dengan aturan:
                </p>
            </div>
            <div class="card-body" style="padding:22px;">
                <ul style="margin:0 0 18px; padding-left:20px; font-size:13px; color:#334155; line-height:1.7;">
                    <li>Hanya mengimpor mahasiswa yang <strong>NIM-nya sudah ada di web</strong> (NIM yang tidak ada di web otomatis dilewati).</li>
                    <li>Jika NIM ada dan nomor sertifikat sudah ada di web maupun di file, <strong>versi file dimenangkan</strong> (otomatis memperbarui nomor di web).</li>
                    <li>Status pengambilan tetap <strong>Belum Diambil</strong> agar siap di-scan saat mahasiswa datang ke loket.</li>
                </ul>

                <button type="button" id="btnSyncSertifikatLama" class="btn btn-success" onclick="runSyncSertifikatLama()" style="width:100%; padding:12px 18px; font-size:14.5px; font-weight:700; border-radius:10px;">
                    🚀 Import &amp; Sinkronkan Nomor Sertifikat Lama Sekarang
                </button>

                <div id="syncLamaResultBox" style="display:none; margin-top:16px; padding:14px 16px; border-radius:10px; background:#f8fafc; border:1px solid #cbd5e1; font-size:13px;">
                    <div id="syncLamaSummary" style="font-weight:700; color:#15803d; margin-bottom:8px;"></div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; font-size:12.5px; color:#334155;">
                        <div>Total Data File: <strong id="syncTotalFile">0</strong></div>
                        <div>Cocok NIM di Web: <strong id="syncMatched">0</strong></div>
                        <div>Terdaftar Baru: <strong id="syncInserted" style="color:#15803d;">0</strong></div>
                        <div>Diperbarui (Versi File): <strong id="syncOverwritten" style="color:#0369a1;">0</strong></div>
                        <div>Sudah Sama: <strong id="syncUnchanged">0</strong></div>
                        <div>NIM Tidak Ada di Web: <strong id="syncSkipped" style="color:#64748b;">0</strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     TAB 3: PENCATATAN MANUAL / BANTUAN LOKET TU (TANPA KAMERA)
     ══════════════════════════════════════════════════════════════ -->
<div id="tab_content_scanner" style="display:none;">
    <div class="scanner-view-grid">
        <!-- Kolom Kiri: Input Manual / Barcode Scanner Gun -->
        <div class="scanner-camera-box">
            <h4 style="margin:0 0 12px; font-size:15px; color:#1e293b; display:flex; align-items:center; gap:8px;">
                <span>⌨️</span> Input / Cari Data Sertifikat
            </h4>
            <p style="font-size:13px; color:#64748b; line-height:1.5; margin-bottom:16px;">
                Gunakan kolom ini untuk membantu mahasiswa yang tidak membawa smartphone, atau jika Anda menggunakan alat pemindai fisik (USB Barcode Scanner Gun).
            </p>

            <div style="margin-bottom:16px;">
                <label style="font-weight:700; font-size:13px; color:#334155; display:block; margin-bottom:6px;">
                    Nomor Sertifikat atau NIM Mahasiswa :
                </label>
                <div style="display:flex; gap:8px;">
                    <input type="text" id="manualInput" class="manual-scan-input" 
                           placeholder="Ketik / Tembak Barcode Nomor Sertifikat atau NIM..." 
                           autocomplete="off">
                    <button type="button" class="btn btn-primary" onclick="lookupManualCode()" style="padding:0 22px; font-weight:700;">
                        Cari
                    </button>
                </div>
                <small style="color:#64748b; font-size:12px; margin-top:6px; display:block;">
                    💡 Tekan <strong>Enter</strong> untuk langsung mencari.
                </small>
            </div>

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
                <label class="toggle-auto-checkin" style="margin:0; background:none; border:none; padding:0;">
                    <input type="checkbox" id="autoCheckinToggle" style="width:18px; height:18px; cursor:pointer;">
                    <span>⚡ Mode Rekam Otomatis Saat Ditemukan</span>
                </label>
            </div>
        </div>

        <!-- Kolom Kanan: Kartu Hasil & Konfirmasi Penyerahan -->
        <div class="result-display-card" id="resultCard">
            <div id="stateEmpty" style="text-align:center; padding:40px 20px; color:#94a3b8;">
                <div style="font-size:52px; margin-bottom:12px;">🔍</div>
                <h3 style="font-size:17px; color:#334155; margin-bottom:6px;">Siap Memproses Sertifikat</h3>
                <p style="font-size:13.5px; max-width:360px; margin:0 auto; line-height:1.5;">
                    Ketik NIM atau Nomor Sertifikat pada kolom pencarian di sebelah kiri untuk menampilkan rincian dan mencatat penyerahan fisik.
            </div>

            <div id="stateLoading" style="display:none; text-align:center; padding:40px 20px;">
                <div style="font-size:36px; animation: spin 1s infinite linear; display:inline-block; margin-bottom:12px;">⏳</div>
                <div style="font-size:15px; font-weight:600; color:#1a5632;">Mencari data sertifikat & mahasiswa...</div>
            </div>

            <!-- Tampilan Data Sertifikat Ditemukan -->
            <div id="stateFound" style="display:none;">
                <div id="bannerStatus" style="padding:12px 16px; border-radius:10px; margin-bottom:16px; font-weight:600; font-size:14px; display:flex; align-items:center; justify-content:space-between;">
                    <span id="bannerText"></span>
                    <span id="bannerBadge"></span>
                </div>

                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:18px; margin-bottom:16px;">
                    <div style="font-size:12px; color:#64748b; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px;">
                        DATA MAHASISWA & SERTIFIKAT
                    </div>
                    <h3 id="resNama" style="font-size:18px; color:#0f172a; margin:0 0 6px 0;"></h3>
                    
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px 16px; font-size:13.5px; margin-top:10px;">
                        <div>
                            <span style="color:#64748b;">NIM :</span> <strong id="resNim" style="color:#1e293b;"></strong>
                        </div>
                        <div>
                            <span style="color:#64748b;">Program Studi :</span> <strong id="resProdi" style="color:#1e293b;"></strong>
                        </div>
                        <div style="grid-column: span 2;">
                            <span style="color:#64748b;">Nomor Sertifikat :</span> <strong id="resNoSertifikat" style="color:#1a5632; font-size:14.5px;"></strong>
                        </div>
                        <div>
                            <span style="color:#64748b;">Tahun Ajaran :</span> <span id="resTahun"></span>
                        </div>
                        <div>
                            <span style="color:#64748b;">TTL :</span> <span id="resTTL"></span>
                        </div>
                    </div>
                </div>

                <!-- Form Konfirmasi Penyerahan (Jika Belum Diambil) -->
                <div id="boxFormPenyerahan">
                    <form id="formPenyerahan" onsubmit="event.preventDefault(); submitPengambilan();">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" id="f_nomor_sertifikat">
                        <input type="hidden" id="f_nim">
                        <input type="hidden" id="f_nama_mahasiswa">
                        <input type="hidden" id="f_program_studi">
                        <input type="hidden" id="f_tahun_ajaran">
                        <input type="hidden" id="f_reg_id">
                        <input type="hidden" id="f_metode" value="Scan QR">

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
                            <div>
                                <label style="font-weight:600; font-size:12.5px; color:#334155; display:block; margin-bottom:5px;">
                                    Penerima Sertifikat :
                                </label>
                                <select id="f_hubungan" class="form-control" style="width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px;" onchange="togglePenerimaField(this.value)">
                                    <option value="Sendiri">Diambil Sendiri (Mahasiswa)</option>
                                    <option value="Keluarga">Diwakilkan: Keluarga / Saudara</option>
                                    <option value="Teman">Diwakilkan: Teman / Rekan</option>
                                    <option value="Lainnya">Diwakilkan: Lainnya</option>
                                </select>
                            </div>

                            <div>
                                <label style="font-weight:600; font-size:12.5px; color:#334155; display:block; margin-bottom:5px;">
                                    Nama Pengambil :
                                </label>
                                <input type="text" id="f_nama_penerima" style="width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px;" placeholder="Nama yang mengambil">
                            </div>
                        </div>

                        <div style="margin-bottom:16px;">
                            <label style="font-weight:600; font-size:12.5px; color:#334155; display:block; margin-bottom:5px;">
                                Catatan / Keterangan (Opsional) :
                            </label>
                            <input type="text" id="f_catatan" style="width:100%; padding:9px 12px; border:1px solid #cbd5e1; border-radius:8px;" placeholder="Misal: Nomor WA pengambil, keterangan jaminan, dll">
                        </div>

                        <button type="submit" id="btnSubmitPenyerahan" class="btn btn-success" style="width:100%; padding:12px; font-size:15px; font-weight:700;">
                            ✅ Konfirmasi & Simpan Pengambilan Sertifikat
                        </button>
                    </form>
                </div>

                <!-- Info Riwayat (Jika Sudah Diambil Sebelumnya) -->
                <div id="boxInfoSudahDiambil" style="display:none;">
                    <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:16px; margin-bottom:16px;">
                        <h4 style="margin:0 0 8px 0; color:#92400e; font-size:14px; font-weight:700;">
                            📋 Rincian Pengambilan Sebelumnya :
                        </h4>
                        <table style="width:100%; font-size:13px; line-height:1.6;">
                            <tr>
                                <td style="width:140px; color:#78350f;">Waktu Diambil :</td>
                                <td id="infoWaktuAmbil" style="font-weight:600; color:#1e293b;"></td>
                            </tr>
                            <tr>
                                <td style="color:#78350f;">Diterima Oleh :</td>
                                <td id="infoPenerima" style="font-weight:600; color:#1e293b;"></td>
                            </tr>
                            <tr>
                                <td style="color:#78350f;">Metode Pencatatan :</td>
                                <td id="infoMetode"></td>
                            </tr>
                            <tr>
                                <td style="color:#78350f;">Petugas LPPAI :</td>
                                <td id="infoPetugas"></td>
                            </tr>
                            <tr>
                                <td style="color:#78350f;">Catatan :</td>
                                <td id="infoCatatan"></td>
                            </tr>
                        </table>
                    </div>

                    <div style="display:flex; gap:10px;">
                        <a id="btnCetakBukti" href="#" target="_blank" class="btn btn-secondary" style="flex:1;">
                            🖨️ Cetak Tanda Terima
                        </a>
                        <button type="button" class="btn btn-danger" onclick="batalPengambilan()" style="flex:1;">
                            🔄 Reset (Batal Ambil)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     TAB 2: DATA SELURUH SERTIFIKAT & STATUS PENGAMBILAN
     ══════════════════════════════════════════════════════════════ -->
<div id="tab_content_data">
    <!-- Panel Filter -->
    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:16px; margin-bottom:20px;">
        <form method="GET" action="pengambilan-sertifikat.php">
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; align-items:end;">
                <div>
                    <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Cari Mahasiswa / Sertifikat</label>
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="NIM, Nama, No Sertifikat..." 
                           style="width:100%; padding:8px 12px; border:1.5px solid #cbd5e1; border-radius:8px; font-size:13px; outline:none;">
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Status Pengambilan</label>
                    <select name="status" style="width:100%; padding:8px 12px; border:1.5px solid #cbd5e1; border-radius:8px; font-size:13px; outline:none; background:#fff;">
                        <option value="">-- Semua Status --</option>
                        <option value="sudah" <?= $filterStatus === 'sudah' ? 'selected' : '' ?>>Sudah Diambil</option>
                        <option value="belum" <?= $filterStatus === 'belum' ? 'selected' : '' ?>>Belum Diambil</option>
                    </select>
                </div>
                <div>
                    <label style="font-size:12px; font-weight:600; color:#475569; display:block; margin-bottom:4px;">Program Studi</label>
                    <select name="prodi" style="width:100%; padding:8px 12px; border:1.5px solid #cbd5e1; border-radius:8px; font-size:13px; outline:none; background:#fff;">
                        <option value="">-- Semua Prodi --</option>
                        <?php foreach ($prodiList as $prd): ?>
                            <option value="<?= htmlspecialchars($prd) ?>" <?= $filterProdi === $prd ? 'selected' : '' ?>><?= htmlspecialchars($prd) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex; gap:8px;">
                    <button type="submit" class="btn btn-primary" style="padding:8px 14px; font-size:13px; flex:1;">
                        🔍 Filter
                    </button>
                    <a href="pengambilan-sertifikat.php" class="btn btn-secondary" style="padding:8px 12px; font-size:13px;" title="Reset Filter">
                        🔄
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Tabel Data -->
    <div class="card">
        <div class="card-header" style="background:#fff; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
            <span style="font-weight:700; color:#1e293b;">
                Daftar Mahasiswa & Sertifikat (<?= count($certificates) ?> Data)
            </span>
            <span style="font-size:12px; color:#64748b;">
                💡 Gunakan tombol <strong>✅ Catat</strong> untuk mencatat penyerahan secara langsung dari tabel.
            </span>
        </div>
        <div class="card-body" style="padding:16px;">
            <div class="table-responsive">
                <table class="table table-hover" id="tableSertifikat" style="width:100%; font-size:13px;">
                    <thead>
                        <tr>
                            <th style="width:35px;">No</th>
                            <th>Mahasiswa</th>
                            <th>Program Studi</th>
                            <th>Program</th>
                            <th>No. Sertifikat</th>
                            <th>Status</th>
                            <th>Waktu Pengambilan</th>
                            <th>Penerima</th>
                            <th style="width:120px; text-align:center;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($certificates)): ?>
                            <?php $no = 1; foreach ($certificates as $c): ?>
                            <tr>
                                <td style="text-align:center; color:#64748b;"><?= $no++ ?></td>
                                <td>
                                    <strong><?= adminUserProfileLink($c['nama_lengkap'], $c['user_id'] ?? null) ?></strong><br>
                                    <small class="text-muted">NIM: <?= sanitize($c['nim']) ?></small>
                                </td>
                                <td><?= sanitize($c['program_studi'] ?: '-') ?></td>
                                <td><?= renderJenisProgramBadge($c['jenis_program'] ?? 'Reguler', true) ?></td>
                                <td>
                                    <strong style="color:#1a5632;"><?= sanitize($c['nomor_sertifikat']) ?></strong><br>
                                    <small class="text-muted"><?= sanitize($c['tahun_ajaran'] ?: '-') ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($c['pengambilan_id'])): ?>
                                        <span class="badge-status-taken">✅ Sudah Diambil</span>
                                    <?php else: ?>
                                        <span class="badge-status-waiting">⏳ Belum Diambil</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($c['tanggal_pengambilan'])): ?>
                                        <?= date('d/m/Y H:i', strtotime($c['tanggal_pengambilan'])) ?>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($c['nama_penerima'])): ?>
                                        <strong><?= sanitize($c['nama_penerima']) ?></strong>
                                        <div style="font-size:11px; color:#64748b;">(<?= sanitize($c['hubungan_penerima'] ?: 'Sendiri') ?>)</div>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center; white-space:nowrap;">
                                    <?php if (empty($c['pengambilan_id'])): ?>
                                        <button type="button" class="btn btn-sm btn-success" 
                                                onclick="quickPickUp('<?= htmlspecialchars($c['nomor_sertifikat'], ENT_QUOTES) ?>')">
                                            ✅ Catat Ambil
                                        </button>
                                    <?php else: ?>
                                        <div style="display:inline-flex; gap:4px;">
                                            <a href="cetak-tanda-terima-sertifikat.php?id=<?= $c['pengambilan_id'] ?>" 
                                               target="_blank" class="btn btn-sm btn-info" title="Cetak Tanda Terima" style="padding:4px 8px;">
                                                🖨️
                                            </a>
                                            <button type="button" class="btn btn-sm btn-danger" 
                                                    onclick="batalPengambilanTable('<?= htmlspecialchars($c['nomor_sertifikat'], ENT_QUOTES) ?>')" 
                                                    title="Reset Status" style="padding:4px 8px;">
                                                🔄
                                            </button>
                                        </div>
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
</div>

<!-- ══════════════════════════════════════════════════════════════
     TAB 3: RIWAYAT PENYERAHAN TERAKHIR
     ══════════════════════════════════════════════════════════════ -->
<div id="tab_content_logs" style="display:none;">
    <div class="card">
        <div class="card-header" style="background:#fff; border-bottom:1px solid #e2e8f0;">
            <span style="font-weight:700; color:#1e293b;">📜 Riwayat Aktivitas Penyerahan Sertifikat Terbaru</span>
        </div>
        <div class="card-body" style="padding:16px;">
            <div class="table-responsive">
                <table class="table no-datatable table-striped" style="width:100%; font-size:13px;">
                    <thead>
                        <tr>
                            <th>Waktu Penyerahan</th>
                            <th>NIM & Nama Mahasiswa</th>
                            <th>Jurusan / Prodi</th>
                            <th>Program</th>
                            <th>No. Sertifikat</th>
                            <th>Penerima</th>
                            <th>Metode</th>
                            <th>Petugas Pencatat</th>
                            <th>Catatan</th>
                            <th>Tanda Terima</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentLogs)): ?>
                            <tr>
                                <td colspan="10" style="text-align:center; padding:30px; color:#94a3b8;">
                                    Belum ada catatan aktivitas penyerahan sertifikat.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentLogs as $log): ?>
                            <tr>
                                <td><strong><?= date('d/m/Y H:i', strtotime($log['tanggal_pengambilan'])) ?></strong></td>
                                <td>
                                    <strong><?= adminUserProfileLink($log['nama_mahasiswa'], $log['profile_user_id'] ?? null) ?></strong><br>
                                    <small class="text-muted"><?= sanitize($log['nim']) ?></small>
                                </td>
                                <td><?= sanitize($log['program_studi'] ?: ($log['jurusan_asli'] ?? '-')) ?></td>
                                <td><?= renderJenisProgramBadge($log['jenis_program'] ?? 'Reguler', true) ?></td>
                                <td><span style="color:#1a5632; font-weight:600;"><?= sanitize($log['nomor_sertifikat']) ?></span></td>
                                <td>
                                    <?= sanitize($log['nama_penerima']) ?>
                                    <small style="color:#64748b;">(<?= sanitize($log['hubungan_penerima']) ?>)</small>
                                </td>
                                <td><span class="badge" style="background:#e0f2fe; color:#0369a1;"><?= sanitize($log['metode_pengambilan']) ?></span></td>
                                <td><?= adminUserProfileLink($log['petugas_nama'] ?: 'Admin') ?></td>
                                <td><?= sanitize($log['catatan'] ?: '-') ?></td>
                                <td>
                                    <a href="cetak-tanda-terima-sertifikat.php?id=<?= $log['id'] ?>" target="_blank" class="btn btn-sm btn-secondary" style="padding:3px 8px; font-size:12px;">
                                        🖨️ Cetak
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ══════════════════════════════════════════════════════════════
     TAB 4: IMPORT DATA EXCEL / CSV PENGAMBILAN SERTIFIKAT
     ══════════════════════════════════════════════════════════════ -->
<div id="tab_content_import" style="display:none;">
    <div style="display:grid; grid-template-columns: 1fr; gap:24px;">
        
        <!-- Kartu Utama Upload -->
        <div class="card" style="box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -2px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-radius: 14px;">
            <div class="card-header" style="background:#ffffff; border-bottom:1px solid #f1f5f9; padding:20px 24px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <div>
                    <h3 style="margin:0 0 4px; font-size:17px; font-weight:800; color:#1a5632; display:flex; align-items:center; gap:8px;">
                        <span>📥</span> Unggah File Excel / CSV Pengambilan Sertifikat
                    </h3>
                    <p style="margin:0; font-size:13px; color:#64748b;">
                        Sinkronisasi massal data mahasiswa yang sudah menerima sertifikat fisik tanpa pemindaian manual satu per satu.
                    </p>
                </div>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="download-template-pengambilan.php?format=xlsx" class="btn btn-sm btn-secondary" style="font-weight:600; padding:6px 14px; font-size:12.5px; border-color:#cbd5e1;">
                        📗 Unduh Template Excel (.xlsx)
                    </a>
                    <a href="download-template-pengambilan.php?format=csv" class="btn btn-sm btn-secondary" style="font-weight:600; padding:6px 14px; font-size:12.5px; border-color:#cbd5e1;">
                        📄 Unduh Template CSV (.csv)
                    </a>
                </div>
            </div>

            <div class="card-body" style="padding:24px;">
                <!-- Petunjuk Format Singkat -->
                <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:16px 20px; margin-bottom:24px;">
                    <h5 style="margin:0 0 8px; font-size:13.5px; font-weight:700; color:#1e293b;">💡 Format Kolom File yang Didukung:</h5>
                    <ul style="margin:0; padding-left:20px; font-size:13px; color:#475569; line-height:1.6;">
                        <li><strong>NIM</strong> <em>(Wajib jika nomor sertifikat kosong)</em>: Nomor Induk Mahasiswa peserta tutorial.</li>
                        <li><strong>Nomor Sertifikat</strong> <em>(Sangat disarankan / Opsional jika ada NIM)</em>: Contoh <code>001/LPPAI/SERT/2026</code>.</li>
                        <li><strong>Tanggal Pengambilan</strong> <em>(Opsional)</em>: Format <code>YYYY-MM-DD</code> atau <code>DD/MM/YYYY</code>. Jika dikosongkan, sistem memakai tanggal default yang dipilih di bawah.</li>
                        <li><strong>Nama Penerima & Catatan</strong> <em>(Opsional)</em>: Keterangan tambahan penerima fisik sertifikat.</li>
                    </ul>
                </div>

                <!-- Form Upload -->
                <form id="formImportExcel" onsubmit="submitExcelImport(event)" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

                    <!-- Drag & Drop Area -->
                    <div class="import-dropzone" id="importDropzone" onclick="document.getElementById('excelFileInput').click()">
                        <input type="file" id="excelFileInput" name="excel_file" accept=".xlsx, .xls, .csv" style="display:none;" onchange="handleFileSelected(this)">
                        <div id="dropzoneContent">
                            <div style="font-size:48px; margin-bottom:10px;">📤</div>
                            <h4 style="margin:0 0 6px; font-size:16px; font-weight:700; color:#1e293b;">
                                Klik untuk memilih file, atau seret & jatuhkan file ke sini
                            </h4>
                            <p style="margin:0; font-size:13px; color:#64748b;">
                                Mendukung format <strong>.xlsx</strong>, <strong>.xls</strong>, atau <strong>.csv</strong> (Maksimal 10 MB)
                            </p>
                        </div>

                        <!-- Tampilan saat file sudah dipilih -->
                        <div id="selectedFileInfo" style="display:none; text-align:center;">
                            <div style="font-size:42px; margin-bottom:8px;">📊</div>
                            <div id="selectedFileName" style="font-size:15px; font-weight:700; color:#1a5632; margin-bottom:4px;"></div>
                            <div id="selectedFileSize" style="font-size:12.5px; color:#64748b; margin-bottom:12px;"></div>
                            <button type="button" class="btn btn-sm btn-secondary" onclick="event.stopPropagation(); resetSelectedFile();" style="font-size:12px; padding:4px 12px;">
                                ❌ Ganti File
                            </button>
                        </div>
                    </div>

                    <!-- Opsi Pengaturan Mode & Default Tanggal -->
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:16px; margin-top:20px; align-items:end;">
                        <div>
                            <label style="font-size:13px; font-weight:700; color:#334155; display:block; margin-bottom:6px;">
                                Mode Import :
                            </label>
                            <select name="import_mode" id="importModeSelect" class="form-control" style="border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13.5px; width:100%;">
                                <option value="pickup">Catat Pengambilan Fisik (Status: Sudah Diambil)</option>
                                <option value="register_numbers">Daftarkan Nomor Sertifikat Lama (Status tetap Belum Diambil, Menangkan Versi File)</option>
                            </select>
                            <small style="color:#64748b; font-size:11.5px; margin-top:4px; display:block;">
                                Pilih opsi kedua bila hanya ingin memasukkan nomor sertifikat lama ke database.
                            </small>
                        </div>

                        <div>
                            <label style="font-size:13px; font-weight:700; color:#334155; display:block; margin-bottom:6px;">
                                Tanggal Pengambilan Default (Jika di file kosong) :
                            </label>
                            <input type="date" name="default_date" id="importDefaultDate" value="<?= date('Y-m-d') ?>" class="form-control" style="border:1px solid #cbd5e1; border-radius:8px; padding:8px 12px; font-size:13.5px; width:100%;">
                            <small style="color:#64748b; font-size:11.5px; margin-top:4px; display:block;">
                                Digunakan bila mode "Catat Pengambilan Fisik" dipilih dan tanggal kosong.
                            </small>
                        </div>

                        <div style="text-align:right;">
                            <button type="submit" id="btnSubmitImport" class="btn btn-primary" style="padding:10px 28px; font-size:14.5px; font-weight:700; border-radius:10px; width:100%; max-width:320px; display:inline-flex; align-items:center; justify-content:center; gap:8px;">
                                <span>🚀</span> Proses & Simpan Data
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Loading State / Progress -->
                <div id="importLoadingState" style="display:none; margin-top:24px; text-align:center; padding:30px 20px; background:#f8fafc; border-radius:12px; border:1px solid #e2e8f0;">
                    <div style="font-size:38px; animation: spin 1s infinite linear; display:inline-block; margin-bottom:12px;">⏳</div>
                    <h4 style="margin:0 0 6px; font-size:16px; font-weight:700; color:#1a5632;">Sedang Memproses Data Excel...</h4>
                    <p style="margin:0; font-size:13px; color:#64748b; max-width:480px; margin:0 auto;">
                        Sistem sedang memvalidasi NIM, mencocokkan nomor sertifikat, dan mencatat status penyerahan fisik ke database. Harap tidak menutup halaman.
                    </p>
                    <div style="width:100%; max-width:450px; background:#e2e8f0; height:8px; border-radius:6px; margin:16px auto 0; overflow:hidden;">
                        <div style="width:100%; height:100%; background:#1a5632; animation: indeterminate 1.5s infinite linear;"></div>
                    </div>
                </div>

                <!-- Hasil / Laporan Sinkronisasi Import -->
                <div id="importResultBox" style="display:none; margin-top:28px;">
                    <hr style="border:none; border-top:1px dashed #cbd5e1; margin-bottom:24px;">

                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
                        <h4 style="margin:0; font-size:16px; font-weight:800; color:#1e293b; display:flex; align-items:center; gap:8px;">
                            <span>📊</span> Laporan Hasil Import Pengambilan
                        </h4>
                        <div style="display:flex; gap:8px;">
                            <button type="button" class="btn btn-sm btn-secondary" onclick="window.location.reload();">
                                🔄 Refresh Halaman & Rekap
                            </button>
                            <button type="button" class="btn btn-sm btn-primary" onclick="switchTab('data');">
                                📋 Lihat Tabel Monitoring
                            </button>
                        </div>
                    </div>

                    <!-- Statistik Ringkas Hasil -->
                    <div class="import-stat-grid">
                        <div class="import-stat-box" style="border-top:4px solid #3b82f6;">
                            <div style="font-size:24px; font-weight:800; color:#1e293b;" id="resTotalProcessed">0</div>
                            <div style="font-size:12px; color:#64748b; font-weight:600; text-transform:uppercase;">Total Baris Diproses</div>
                        </div>
                        <div class="import-stat-box" style="border-top:4px solid #16a34a;">
                            <div style="font-size:24px; font-weight:800; color:#16a34a;" id="resCountSuccess">0</div>
                            <div style="font-size:12px; color:#64748b; font-weight:600; text-transform:uppercase;">✅ Berhasil Dicatat</div>
                        </div>
                        <div class="import-stat-box" style="border-top:4px solid #ca8a04;">
                            <div style="font-size:24px; font-weight:800; color:#ca8a04;" id="resCountSkipped">0</div>
                            <div style="font-size:12px; color:#64748b; font-weight:600; text-transform:uppercase;">⚠️ Sudah Diambil (Dilewati)</div>
                        </div>
                        <div class="import-stat-box" style="border-top:4px solid #dc2626;">
                            <div style="font-size:24px; font-weight:800; color:#dc2626;" id="resCountNotFound">0</div>
                            <div style="font-size:12px; color:#64748b; font-weight:600; text-transform:uppercase;">❌ Tidak Ditemukan / Gagal</div>
                        </div>
                    </div>

                    <!-- Tabel Detail Hasil Import -->
                    <div style="border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;">
                        <div style="background:#f8fafc; padding:12px 18px; border-bottom:1px solid #e2e8f0; font-weight:700; font-size:13.5px; color:#334155;">
                            Rincian Baris Data Excel
                        </div>
                        <div style="max-height:400px; overflow-y:auto;">
                            <table class="table" style="margin:0; font-size:13px;">
                                <thead style="position:sticky; top:0; background:#f1f5f9; z-index:2;">
                                    <tr>
                                        <th style="width:60px; text-align:center;">Baris</th>
                                        <th>NIM</th>
                                        <th>Nama Mahasiswa</th>
                                        <th>Nomor Sertifikat</th>
                                        <th style="width:140px; text-align:center;">Status</th>
                                        <th>Keterangan / Alasan</th>
                                    </tr>
                                </thead>
                                <tbody id="importResultTableBody">
                                    <!-- Diisi via JavaScript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<script>
var csrfToken = '<?= csrfToken() ?>';
var audioCtx = null;

// Sound Effects via Web Audio API
function playBeep(type) {
    try {
        if (!audioCtx) {
            audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        }
        var osc = audioCtx.createOscillator();
        var gain = audioCtx.createGain();
        osc.connect(gain);
        gain.connect(audioCtx.destination);

        if (type === 'success') {
            osc.frequency.setValueAtTime(880, audioCtx.currentTime); // A5
            gain.gain.setValueAtTime(0.3, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.15);
        } else if (type === 'warning') {
            osc.frequency.setValueAtTime(440, audioCtx.currentTime);
            gain.gain.setValueAtTime(0.3, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.12);
            setTimeout(function() {
                var osc2 = audioCtx.createOscillator();
                var gain2 = audioCtx.createGain();
                osc2.connect(gain2);
                gain2.connect(audioCtx.destination);
                osc2.frequency.setValueAtTime(440, audioCtx.currentTime);
                gain2.gain.setValueAtTime(0.3, audioCtx.currentTime);
                osc2.start();
                osc2.stop(audioCtx.currentTime + 0.12);
            }, 150);
        } else if (type === 'error') {
            osc.frequency.setValueAtTime(220, audioCtx.currentTime);
            gain.gain.setValueAtTime(0.4, audioCtx.currentTime);
            osc.start();
            osc.stop(audioCtx.currentTime + 0.25);
        }
    } catch (e) {}
}

// Input manual atau Barcode Gun
document.getElementById('manualInput').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        lookupManualCode();
    }
});

function lookupManualCode() {
    var val = document.getElementById('manualInput').value.trim();
    if (!val) {
        showToast('Silakan masukkan nomor sertifikat atau NIM terlebih dahulu.', 'warning');
        return;
    }
    processLookup(val, 'Barcode/Scanner');
}

// Proses Query Lookup ke Backend
function processLookup(code, metode) {
    var stateEmpty   = document.getElementById('stateEmpty');
    var stateLoading = document.getElementById('stateLoading');
    var stateFound   = document.getElementById('stateFound');

    stateEmpty.style.display = 'none';
    stateLoading.style.display = 'block';
    stateFound.style.display = 'none';

    var fd = new FormData();
    fd.append('action', 'lookup');
    fd.append('code', code);

    fetch('pengambilan-sertifikat.php?ajax=1', {
        method: 'POST',
        body: fd
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        stateLoading.style.display = 'none';

        if (!res.success) {
            playBeep('error');
            stateEmpty.style.display = 'block';
            stateEmpty.innerHTML = `
                <div style="font-size:48px; margin-bottom:12px;">❌</div>
                <h3 style="font-size:16px; color:#b91c1c; margin-bottom:6px;">Tidak Ditemukan</h3>
                <p style="font-size:13.5px; color:#64748b; margin-bottom:14px;">${res.message}</p>
                <button type="button" class="btn btn-secondary btn-sm" onclick="resetCard()">🔄 Coba Lagi</button>
            `;
            return;
        }

        renderCertificateData(res, metode);
    })
    .catch(function(err) {
        stateLoading.style.display = 'none';
        stateEmpty.style.display = 'block';
        showToast('Terjadi kesalahan saat memeriksa data.', 'danger');
    });
}

// Render Data ke Tampilan
function renderCertificateData(res, metode) {
    var cert = res.certificate;
    var stateFound = document.getElementById('stateFound');
    stateFound.style.display = 'block';

    document.getElementById('resNama').innerText = cert.nama_lengkap;
    document.getElementById('resNim').innerText = cert.nim;
    document.getElementById('resProdi').innerText = (cert.program_studi || '-') + ' (' + (cert.jenis_program || 'Reguler') + ')';
    document.getElementById('resNoSertifikat').innerText = cert.nomor_sertifikat;
    document.getElementById('resTahun').innerText = cert.tahun_ajaran || '-';
    document.getElementById('resTTL').innerText = cert.ttl;

    // Set Hidden Form fields
    document.getElementById('f_nomor_sertifikat').value = cert.nomor_sertifikat;
    document.getElementById('f_nim').value = cert.nim;
    document.getElementById('f_nama_mahasiswa').value = cert.nama_lengkap;
    document.getElementById('f_program_studi').value = cert.program_studi;
    document.getElementById('f_tahun_ajaran').value = cert.tahun_ajaran || '';
    document.getElementById('f_reg_id').value = cert.reg_id || 0;
    document.getElementById('f_metode').value = metode;
    document.getElementById('f_nama_penerima').value = cert.nama_lengkap;

    var bannerStatus = document.getElementById('bannerStatus');
    var bannerText   = document.getElementById('bannerText');
    var bannerBadge  = document.getElementById('bannerBadge');
    var boxForm      = document.getElementById('boxFormPenyerahan');
    var boxInfo      = document.getElementById('boxInfoSudahDiambil');

    if (res.already_taken) {
        // SUDAH DIAMBIL
        playBeep('warning');
        bannerStatus.style.background = '#fef2f2';
        bannerStatus.style.border = '1px solid #fecaca';
        bannerStatus.style.color = '#991b1b';
        bannerText.innerHTML = '⚠️ PERINGATAN: Sertifikat Ini SUDAH PERNAH DIAMBIL!';
        bannerBadge.innerHTML = '<span class="badge-status-taken">Sudah Diambil</span>';

        boxForm.style.display = 'none';
        boxInfo.style.display = 'block';

        if (res.pickup_info) {
            document.getElementById('infoWaktuAmbil').innerText = res.pickup_info.tanggal_pengambilan;
            document.getElementById('infoPenerima').innerText = res.pickup_info.nama_penerima + ' (' + res.pickup_info.hubungan_penerima + ')';
            document.getElementById('infoMetode').innerText = res.pickup_info.metode_pengambilan;
            document.getElementById('infoPetugas').innerText = res.pickup_info.petugas_nama;
            document.getElementById('infoCatatan').innerText = res.pickup_info.catatan;
            document.getElementById('btnCetakBukti').href = 'cetak-tanda-terima-sertifikat.php?id=' + res.pickup_info.id;
        }
    } else {
        // BELUM DIAMBIL
        playBeep('success');
        bannerStatus.style.background = '#f0fdf4';
        bannerStatus.style.border = '1px solid #bbf7d0';
        bannerStatus.style.color = '#166534';
        bannerText.innerHTML = '🎉 Sertifikat Ditemukan (Siap Diserahkan)';
        bannerBadge.innerHTML = '<span class="badge-status-waiting">Belum Diambil</span>';

        boxForm.style.display = 'block';
        boxInfo.style.display = 'none';

        // Auto-Checkin jika fitur diaktifkan
        var autoCheckin = document.getElementById('autoCheckinToggle').checked;
        if (autoCheckin) {
            submitPengambilan();
        }
    }
}

function togglePenerimaField(val) {
    var fNama = document.getElementById('f_nama_penerima');
    var mhsName = document.getElementById('f_nama_mahasiswa').value;
    if (val === 'Sendiri') {
        fNama.value = mhsName;
    } else {
        fNama.value = '';
        fNama.focus();
    }
}

// Submit Catat Pengambilan
function submitPengambilan() {
    var btn = document.getElementById('btnSubmitPenyerahan');
    btn.disabled = true;
    btn.innerText = 'Menyimpan...';

    var fd = new FormData();
    fd.append('action', 'catat_ambil');
    fd.append('csrf_token', csrfToken);
    fd.append('nomor_sertifikat', document.getElementById('f_nomor_sertifikat').value);
    fd.append('nim', document.getElementById('f_nim').value);
    fd.append('nama_mahasiswa', document.getElementById('f_nama_mahasiswa').value);
    fd.append('program_studi', document.getElementById('f_program_studi').value);
    fd.append('tahun_ajaran', document.getElementById('f_tahun_ajaran').value);
    fd.append('reg_id', document.getElementById('f_reg_id').value);
    fd.append('metode_pengambilan', document.getElementById('f_metode').value);
    fd.append('hubungan_penerima', document.getElementById('f_hubungan').value);
    fd.append('nama_penerima', document.getElementById('f_nama_penerima').value);
    fd.append('catatan', document.getElementById('f_catatan').value);

    fetch('pengambilan-sertifikat.php?ajax=1', {
        method: 'POST',
        body: fd
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        btn.disabled = false;
        btn.innerText = '✅ Konfirmasi & Simpan Pengambilan Sertifikat';

        if (res.success) {
            playBeep('success');
            showToast('✅ Pengambilan sertifikat ' + document.getElementById('f_nama_mahasiswa').value + ' berhasil dicatat!', 'success', 5000);

            // Ubah banner menjadi sudah diambil
            var bannerStatus = document.getElementById('bannerStatus');
            bannerStatus.style.background = '#dcfce7';
            bannerStatus.style.border = '1px solid #86efac';
            bannerStatus.style.color = '#15803d';
            document.getElementById('bannerText').innerHTML = '✅ PENYERAHAN SERTIFIKAT BERHASIL DICATAT!';
            document.getElementById('bannerBadge').innerHTML = '<span class="badge-status-taken">Sudah Diambil</span>';

            document.getElementById('boxFormPenyerahan').style.display = 'none';
            document.getElementById('boxInfoSudahDiambil').style.display = 'block';

            document.getElementById('infoWaktuAmbil').innerText = res.waktu_pengambilan;
            document.getElementById('infoPenerima').innerText = res.nama_penerima;
            document.getElementById('infoMetode').innerText = document.getElementById('f_metode').value;
            document.getElementById('infoPetugas').innerText = '<?= addslashes($currentUser['nama_lengkap'] ?? 'Admin') ?>';
            document.getElementById('infoCatatan').innerText = document.getElementById('f_catatan').value || '-';
            document.getElementById('btnCetakBukti').href = 'cetak-tanda-terima-sertifikat.php?id=' + res.pengambilan_id;

            // Bersihkan input manual
            document.getElementById('manualInput').value = '';
        } else {
            playBeep('error');
            showToast(res.message, 'danger');
        }
    })
    .catch(function(err) {
        btn.disabled = false;
        btn.innerText = '✅ Konfirmasi & Simpan Pengambilan Sertifikat';
        showToast('Terjadi kesalahan koneksi server.', 'danger');
    });
}

// Batal Pengambilan
function batalPengambilan() {
    var noSertifikat = document.getElementById('f_nomor_sertifikat').value;
    if (!noSertifikat) return;

    if (!confirm('Apakah Anda yakin ingin membatalkan status pengambilan sertifikat ini? Status akan dikembalikan menjadi Belum Diambil.')) {
        return;
    }

    var fd = new FormData();
    fd.append('action', 'batal_ambil');
    fd.append('csrf_token', csrfToken);
    fd.append('nomor_sertifikat', noSertifikat);

    fetch('pengambilan-sertifikat.php?ajax=1', {
        method: 'POST',
        body: fd
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.success) {
            showToast('Status berhasil di-reset menjadi Belum Diambil.', 'info');
            resetCard();
        } else {
            showToast(res.message, 'danger');
        }
    });
}

function batalPengambilanTable(noSertifikat) {
    if (!confirm('Yakin ingin mereset status pengambilan sertifikat ' + noSertifikat + ' menjadi Belum Diambil?')) {
        return;
    }

    var fd = new FormData();
    fd.append('action', 'batal_ambil');
    fd.append('csrf_token', csrfToken);
    fd.append('nomor_sertifikat', noSertifikat);

    fetch('pengambilan-sertifikat.php?ajax=1', {
        method: 'POST',
        body: fd
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res.success) {
            showToast(res.message, 'success');
            setTimeout(function() { window.location.reload(); }, 600);
        } else {
            showToast(res.message, 'danger');
        }
    });
}

function quickPickUp(noSertifikat) {
    switchTab('scanner');
    document.getElementById('manualInput').value = noSertifikat;
    lookupManualCode();
}

function resetCard() {
    document.getElementById('stateEmpty').style.display = 'block';
    document.getElementById('stateEmpty').innerHTML = `
        <div style="font-size:52px; margin-bottom:12px;">📷</div>
        <h3 style="font-size:17px; color:#334155; margin-bottom:6px;">Siap Memindai Sertifikat</h3>
        <p style="font-size:13.5px; max-width:360px; margin:0 auto; line-height:1.5;">
            Arahkan kamera ke QR Code yang tercetak di sertifikat mahasiswa, atau ketik NIM/Nomor Sertifikat pada kolom pencarian.
        </p>
    `;
    document.getElementById('stateLoading').style.display = 'none';
    document.getElementById('stateFound').style.display = 'none';
    document.getElementById('manualInput').value = '';
}

// Navigasi Tab
function switchTab(tab) {
    document.getElementById('tab_btn_scanner').classList.remove('active');
    document.getElementById('tab_btn_data').classList.remove('active');
    document.getElementById('tab_btn_logs').classList.remove('active');
    var tabBtnImport = document.getElementById('tab_btn_import');
    if (tabBtnImport) tabBtnImport.classList.remove('active');
    var tabBtnQrLoket = document.getElementById('tab_btn_qr_loket');
    if (tabBtnQrLoket) tabBtnQrLoket.classList.remove('active');

    document.getElementById('tab_content_scanner').style.display = 'none';
    document.getElementById('tab_content_data').style.display = 'none';
    document.getElementById('tab_content_logs').style.display = 'none';
    var tabContentImport = document.getElementById('tab_content_import');
    if (tabContentImport) tabContentImport.style.display = 'none';
    var tabContentQrLoket = document.getElementById('tab_content_qr_loket');
    if (tabContentQrLoket) tabContentQrLoket.style.display = 'none';

    if (tab === 'scanner') {
        document.getElementById('tab_btn_scanner').classList.add('active');
        document.getElementById('tab_content_scanner').style.display = 'block';
        var mInput = document.getElementById('manualInput');
        if (mInput) mInput.focus();
    } else if (tab === 'data') {
        document.getElementById('tab_btn_data').classList.add('active');
        document.getElementById('tab_content_data').style.display = 'block';
    } else if (tab === 'logs') {
        document.getElementById('tab_btn_logs').classList.add('active');
        document.getElementById('tab_content_logs').style.display = 'block';
    } else if (tab === 'import') {
        if (tabBtnImport) tabBtnImport.classList.add('active');
        if (tabContentImport) tabContentImport.style.display = 'block';
    } else if (tab === 'qr_loket') {
        if (tabBtnQrLoket) tabBtnQrLoket.classList.add('active');
        if (tabContentQrLoket) tabContentQrLoket.style.display = 'block';
        renderLoketQrCode();
    }
}

// ── LOGIKA KHUSUS IMPORT EXCEL / CSV ──
function initImportDropzone() {
    var dropzone = document.getElementById('importDropzone');
    var fileInput = document.getElementById('excelFileInput');

    if (!dropzone || !fileInput) return;

    ['dragenter', 'dragover'].forEach(function(eventName) {
        dropzone.addEventListener(eventName, function(e) {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.add('dragover');
        }, false);
    });

    ['dragleave', 'drop'].forEach(function(eventName) {
        dropzone.addEventListener(eventName, function(e) {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('dragover');
        }, false);
    });

    dropzone.addEventListener('drop', function(e) {
        var dt = e.dataTransfer;
        var files = dt.files;
        if (files.length) {
            fileInput.files = files;
            handleFileSelected(fileInput);
        }
    }, false);
}

function handleFileSelected(input) {
    if (input.files && input.files[0]) {
        var file = input.files[0];
        document.getElementById('dropzoneContent').style.display = 'none';
        var info = document.getElementById('selectedFileInfo');
        info.style.display = 'block';
        document.getElementById('selectedFileName').textContent = file.name;
        var sizeMB = (file.size / (1024 * 1024)).toFixed(2);
        document.getElementById('selectedFileSize').textContent = sizeMB + ' MB (' + file.size.toLocaleString() + ' bytes)';
    }
}

function resetSelectedFile() {
    var fileInput = document.getElementById('excelFileInput');
    if (fileInput) fileInput.value = '';
    document.getElementById('selectedFileInfo').style.display = 'none';
    document.getElementById('dropzoneContent').style.display = 'block';
}

function submitExcelImport(e) {
    e.preventDefault();
    var fileInput = document.getElementById('excelFileInput');
    if (!fileInput || !fileInput.files || !fileInput.files[0]) {
        showToast('Pilih file Excel (.xlsx, .xls) atau CSV (.csv) terlebih dahulu.', 'warning', 3000);
        return;
    }

    var btn = document.getElementById('btnSubmitImport');
    var loading = document.getElementById('importLoadingState');
    var resultBox = document.getElementById('importResultBox');

    btn.disabled = true;
    btn.innerHTML = '<span>⏳</span> Memproses Data...';
    loading.style.display = 'block';
    resultBox.style.display = 'none';

    var formData = new FormData(document.getElementById('formImportExcel'));

    fetch('ajax-import-pengambilan.php', {
        method: 'POST',
        body: formData
    })
    .then(function(res) {
        return res.json();
    })
    .then(function(data) {
        loading.style.display = 'none';
        btn.disabled = false;
        btn.innerHTML = '<span>🚀</span> Proses & Simpan Data';

        if (!data.success) {
            playBeep('error');
            showToast(data.message || 'Gagal memproses file.', 'error', 5000);
            return;
        }

        playBeep('success');
        showToast(data.message, 'success', 5000);

        // Update Counter
        document.getElementById('resTotalProcessed').textContent = data.total_processed || 0;
        document.getElementById('resCountSuccess').textContent = data.count_success || 0;
        document.getElementById('resCountSkipped').textContent = data.count_skipped || 0;
        document.getElementById('resCountNotFound').textContent = data.count_not_found || 0;

        // Render Table Rows
        var tbody = document.getElementById('importResultTableBody');
        tbody.innerHTML = '';

        if (data.results && data.results.length) {
            data.results.forEach(function(item) {
                var tr = document.createElement('tr');
                var badgeStyle = 'background:#e2e8f0; color:#475569;';
                if (item.status_badge === 'success') {
                    badgeStyle = 'background:#dcfce7; color:#15803d; font-weight:700;';
                } else if (item.status_badge === 'warning') {
                    badgeStyle = 'background:#fef9c3; color:#a16207; font-weight:700;';
                } else if (item.status_badge === 'danger') {
                    badgeStyle = 'background:#fee2e2; color:#b91c1c; font-weight:700;';
                }

                tr.innerHTML = `
                    <td style="text-align:center; color:#64748b;">${item.row}</td>
                    <td style="font-weight:700; font-family:monospace;">${escapeHtml(item.nim)}</td>
                    <td>${escapeHtml(item.nama)}</td>
                    <td><span style="font-family:monospace; color:#1a5632;">${escapeHtml(item.nomor_sertifikat)}</span></td>
                    <td style="text-align:center;">
                        <span class="badge" style="padding:4px 10px; border-radius:6px; font-size:11.5px; ${badgeStyle}">
                            ${escapeHtml(item.status_text)}
                        </span>
                    </td>
                    <td style="font-size:12px; color:#475569;">${escapeHtml(item.message)}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        resultBox.style.display = 'block';
        resultBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function(err) {
        loading.style.display = 'none';
        btn.disabled = false;
        btn.innerHTML = '<span>🚀</span> Proses & Simpan Data';
        playBeep('error');
        showToast('Terjadi kesalahan jaringan atau server: ' + err.message, 'error', 5000);
    });
}

function checkUrlParamLookup() {
    try {
        var uParams = new URLSearchParams(window.location.search);
        var uCode = uParams.get('code') || uParams.get('no') || uParams.get('nim');
        if (uCode) {
            var inputEl = document.getElementById('manualInput');
            if (inputEl) {
                inputEl.value = uCode;
                switchTab('scanner');
                lookupManualCode();
            }
        }
    } catch(e) {}
}

// ── QR CODE LOKET TU & SINKRONISASI ARSIP SERTIFIKAT LAMA ──
var currentLoketQrUrl = <?= json_encode(BASE_URL . '/ambil-sertifikat.php?loket_token=' . urlencode($loketQrToken)) ?>;

function renderLoketQrCode() {
    var container = document.getElementById('loketQrCanvas');
    if (!container || typeof QRCode === 'undefined') return;
    container.innerHTML = '';
    new QRCode(container, {
        text: currentLoketQrUrl,
        width: 220,
        height: 220,
        correctLevel: QRCode.CorrectLevel.M
    });
}

function regenerateLoketQr() {
    if (!confirm('Generate ulang QR Code Loket TU? QR Code yang lama tidak akan berlaku lagi.')) return;
    var btn = document.getElementById('btnRegenLoketQr');
    btn.disabled = true;

    var formData = new FormData();
    formData.append('action', 'regenerate_loket_qr');
    formData.append('csrf_token', <?= json_encode(csrfToken()) ?>);

    fetch('pengambilan-sertifikat.php?ajax=1', { method: 'POST', body: formData })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        btn.disabled = false;
        if (!res.success) {
            showToast(res.message || 'Gagal memperbarui QR.', 'error', 4000);
            return;
        }
        currentLoketQrUrl = res.qr_url;
        document.getElementById('loketQrTokenLabel').textContent = 'Token: ' + res.token;
        renderLoketQrCode();
        showToast(res.message, 'success', 3500);
    })
    .catch(function(err) {
        btn.disabled = false;
        showToast('Kesalahan jaringan: ' + err.message, 'error', 4000);
    });
}

function printLoketQr() {
    var box = document.getElementById('loketQrPrintable');
    if (!box) return;
    var w = window.open('', '_blank', 'width=500,height=600');
    w.document.write('<html><head><title>Cetak QR Loket TU - LPPAI</title></head><body style="font-family:sans-serif;text-align:center;padding:40px;">');
    w.document.write(box.outerHTML);
    w.document.write('<script>window.onload=function(){window.print();}<\/script></body></html>');
    w.document.close();
}

function runSyncSertifikatLama() {
    if (!confirm('Jalankan import & sinkronisasi nomor sertifikat lama dari arsip Excel? NIM yang tidak ada di web akan dilewati, dan nomor yang sudah ada akan mengikuti versi file.')) return;
    var btn = document.getElementById('btnSyncSertifikatLama');
    btn.disabled = true;
    btn.innerHTML = '⏳ Sedang Memproses Sinkronisasi...';

    var formData = new FormData();
    formData.append('action', 'import_sertifikat_lama');
    formData.append('csrf_token', <?= json_encode(csrfToken()) ?>);

    fetch('pengambilan-sertifikat.php?ajax=1', { method: 'POST', body: formData })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        btn.disabled = false;
        btn.innerHTML = '🚀 Import &amp; Sinkronkan Nomor Sertifikat Lama Sekarang';
        if (!res.success) {
            showToast(res.message || 'Gagal sinkronisasi.', 'error', 5000);
            return;
        }
        showToast(res.message, 'success', 6000);
        document.getElementById('syncLamaSummary').textContent = res.message;
        document.getElementById('syncTotalFile').textContent = res.total_file || 0;
        document.getElementById('syncMatched').textContent = res.matched || 0;
        document.getElementById('syncInserted').textContent = res.inserted_new || 0;
        document.getElementById('syncOverwritten').textContent = res.overwritten || 0;
        document.getElementById('syncUnchanged').textContent = res.unchanged || 0;
        document.getElementById('syncSkipped').textContent = res.skipped_not_in_web || 0;
        document.getElementById('syncLamaResultBox').style.display = 'block';
    })
    .catch(function(err) {
        btn.disabled = false;
        btn.innerHTML = '🚀 Import &amp; Sinkronkan Nomor Sertifikat Lama Sekarang';
        showToast('Kesalahan jaringan: ' + err.message, 'error', 5000);
    });
}

// Inisialisasi saat halaman siap
document.addEventListener('DOMContentLoaded', function() {
    checkUrlParamLookup();
    initImportDropzone();
    renderLoketQrCode();
});
// Jalankan langsung juga untuk lingkungan SPA
if (document.readyState === 'complete' || document.readyState === 'interactive') {
    checkUrlParamLookup();
    initImportDropzone();
    renderLoketQrCode();
}
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
